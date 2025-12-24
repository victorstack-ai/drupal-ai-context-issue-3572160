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
   * Selection priority order:
   * 1. Global context items (is_global=TRUE)
   * 2. Agent's always_include items
   * 3. Ranked items from agent's pool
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
    $settings = $this->configFactory->get('ai_context.settings');
    $maxGlobalItems = (int) ($settings->get('max_global_items') ?? 3);

    // Load all published context items and separate global from regular.
    $storage = $this->entityTypeManager->getStorage('ai_context_item');
    $query = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('status', 1);
    $allIds = $query->execute();
    $allItems = $storage->loadMultiple($allIds);

    // Separate global items (respect max_global_items limit).
    $globalIds = [];
    $regularItems = [];
    foreach ($allItems as $id => $item) {
      if ($item->isGlobal() && count($globalIds) < $maxGlobalItems) {
        $globalIds[] = (string) $id;
      }
      else {
        $regularItems[$id] = $item;
      }
    }

    // Check for always included context from agent config.
    $poolIds = [];
    $alwaysCfg = [];
    if ($agentId !== '') {
      $maps = (array) ($this->configFactory->get('ai_context.agent_pools')->get('agents') ?? []);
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

    // Filter out unpublished and already-global items from always include list.
    if (!empty($always)) {
      $alwaysEntities = $storage->loadMultiple($always);
      $always = array_keys(array_filter($alwaysEntities, function ($entity) use ($globalIds) {
        return $entity->isPublished() && !in_array((string) $entity->id(), $globalIds, TRUE);
      }));
    }

    // If nothing is defined at all, return none.
    if (empty($globalIds) && empty($poolIds) && empty($always)) {
      return ['ids' => [], 'text' => ''];
    }

    // Exclude always and global from pool to maximize variety.
    $excludeFromPool = array_merge($always, $globalIds);
    $poolForSelection = array_values(array_diff($poolIds, $excludeFromPool));
    $ranked = [];
    if (!empty($poolForSelection)) {
      $ranked = $this->router->getRelevantContexts($task, $poolForSelection);
    }

    $limit = $maxOverride !== NULL && $maxOverride >= 1
      ? $maxOverride
      : (int) ($settings->get('max_context_items') ?? 3);

    // Merge in priority order: global first, then always_include, then ranked.
    $final = array_slice(
      array_values(array_unique(array_merge($globalIds, $always, $ranked))),
      0,
      max(1, $limit)
    );

    // Render context text.
    $maxTokens = (int) ($settings->get('max_tokens') ?? 1200);
    $text = !empty($final) ? $this->renderer->render($final, $maxTokens) : '';

    return ['ids' => $final, 'text' => $text];
  }

}
