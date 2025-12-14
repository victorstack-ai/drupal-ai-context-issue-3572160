<?php

declare(strict_types=1);

namespace Drupal\ai_context\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * High-level selection that merges always_include with router results.
 */
final class AiContextSelector {

  /**
   * Constructs an AiContextSelector object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\ai_context\Service\AiContextRouter $router
   *   The AI context router.
   * @param \Drupal\ai_context\Service\AiContextRenderer $renderer
   *   The AI context renderer.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AiContextRouter $router,
    private readonly AiContextRenderer $renderer,
  ) {}

  /**
   * Selects context IDs and renders a compact block.
   *
   * - If neither a pool nor always_include is configured for the agent, returns
   * none.
   * - Always respects max_context_items; always_include entries are prepended.
   * - Global context is always included.
   *
   * @param string $task
   *   The task description / user prompt.
   * @param string $agentId
   *   The agent ID.
   * @param array $alwaysParam
   *   The always include parameters.
   * @param int|null $maxOverride
   *   The maximum override.
   *
   * @return array{ids: string[], text: string}
   *   The selected context IDs and text.
   */
  public function select(string $task, string $agentId = '', array $alwaysParam = [], ?int $maxOverride = NULL): array {

    // Check for global context and always include if configured.
    $globalText = $this->renderer->renderGlobal();
    $hasGlobalContext = !empty($globalText);

    // Check for always included context.
    $poolIds = [];
    $alwaysCfg = [];
    if ($agentId !== '') {
      $maps = (array) $this->configFactory->get('ai_context.agent_pools')->get('agents') ?? [];
      foreach ($maps as $map) {
        if (($map['id'] ?? '') === $agentId) {
          $poolIds = array_values(array_filter((array) ($map['context_items'] ?? [])));
          $alwaysCfg = array_values(array_filter((array) ($map['always_include'] ?? [])));
          break;
        }
      }
    }

    // Merge always_include from config and tool param.
    $always = array_values(array_unique(array_merge($alwaysCfg, $alwaysParam)));

    // Filter out unpublished items from always include list.
    if (!empty($always)) {
      $always_entities = $this->entityTypeManager->getStorage('ai_context_item')->loadMultiple($always);
      $always = array_keys(array_filter($always_entities, function ($entity) {
        return $entity->isPublished();
      }));
    }

    // If nothing is defined at all, return none.
    if (!$hasGlobalContext && empty($poolIds) && empty($always)) {
      return ['ids' => [], 'text' => ''];
    }

    // Exclude always from pool to maximize variety.
    $poolForSelection = array_values(array_diff($poolIds, $always));
    $ranked = [];
    if (!empty($poolForSelection)) {
      $ranked = $this->router->getRelevantContexts($task, $poolForSelection);
    }

    $limit = $maxOverride !== NULL && $maxOverride >= 1
      ? $maxOverride
      : (int) ($this->configFactory->get('ai_context.settings')->get('max_context_items') ?? 3);

    $final = array_slice(array_values(array_unique(array_merge($always, $ranked))), 0, max(1, $limit));

    // Render regular context text (empty if none).
    $maxTokens = $maxOverride ?? (int) ($this->configFactory->get('ai_context.settings')->get('max_tokens') ?? 1200);
    $text = !empty($final) ? $this->renderer->render($final, $maxTokens) : '';

    // Prepend global context if not empty.
    if ($hasGlobalContext) {
      $final[] = 'ai_context__global_context';
      $text = $globalText . ($text ? "\n" . $text : '');
    }
    return ['ids' => $final, 'text' => $text];
  }

}
