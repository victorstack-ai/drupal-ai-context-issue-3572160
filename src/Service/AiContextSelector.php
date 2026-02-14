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
   * @param \Drupal\ai_context\Service\AiContextEntityTargetResolver $entityTargetResolver
   *   The entity target resolver.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AiContextRouter $router,
    private readonly AiContextRenderer $renderer,
    private readonly AiContextEntityTargetResolver $entityTargetResolver,
    private readonly AiContextScopeMatcher $scopeMatcher,
  ) {}

  /**
   * Selects context IDs and renders a compact block.
   *
   * Selection priority order:
   * 1. Filter by entity target (hard constraint)
   * 2. Global context items (is_global=TRUE)
   * 3. Agent's always_include items
   * 4. Ranked items from agent's pool
   *
   * @param string $task
   *   The task description / user prompt.
   * @param string $agentId
   *   The agent ID.
   * @param array $alwaysParam
   *   The always include parameters.
   * @param int|null $maxOverride
   *   The maximum override.
   * @param array|null $currentEntity
   *   Optional entity for target matching. If not provided,
   *   will be auto-detected from route/request.
   *   Format: ['entity_type' => 'node', 'entity_id' => 123]
   *
   * @return array{ids: string[], text: string}
   *   The selected context IDs and text.
   */
  public function select(string $task, string $agentId = '', array $alwaysParam = [], ?int $maxOverride = NULL, ?array $currentEntity = NULL): array {
    $settings = $this->configFactory->get('ai_context.settings');
    $maxGlobalItems = (int) ($settings->get('max_global_items') ?? 3);

    // Resolve current entity for target matching.
    $currentEntity = $currentEntity ?? $this->entityTargetResolver->getCurrentEntity();
    $currentEntityType = $currentEntity['entity_type'] ?? NULL;
    $currentEntityId = $currentEntity['entity_id'] ?? NULL;

    // Load all published context items and separate global from regular.
    $storage = $this->entityTypeManager->getStorage('ai_context_item');
    $query = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('status', 1);
    $allIds = $query->execute();
    $allItems = $storage->loadMultiple($allIds);

    // Filter by entity target FIRST (hard constraint).
    // Items that don't match the current entity target are excluded.
    $targetMatchedItems = [];
    foreach ($allItems as $id => $item) {
      if ($this->scopeMatcher->matches($item, [
        'entity_type' => $currentEntityType,
        'entity_id' => $currentEntityId,
      ])) {
        $targetMatchedItems[$id] = $item;
      }
    }

    // Separate into categories:
    // 1. Global items (is_global=TRUE) - auto-included up to max_global_items
    // 2. Entity-targeted items (has targets matching current entity) - auto-included
    // 3. Regular items - need to be in agent pool to be selected
    $globalIds = [];
    $entityTargetedIds = [];
    $regularItems = [];
    foreach ($targetMatchedItems as $id => $item) {
      if ($item->isGlobal() && count($globalIds) < $maxGlobalItems) {
        $globalIds[] = (string) $id;
      }
      elseif ($item->hasTargetEntities()) {
        // Item has targets and matched current entity - auto-include
        $entityTargetedIds[] = (string) $id;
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

    // Filter always_include: must be published, match entity target, and not already global.
    if (!empty($always)) {
      $alwaysEntities = $storage->loadMultiple($always);
      $always = array_keys(array_filter($alwaysEntities, function ($entity) use ($globalIds, $currentEntityType, $currentEntityId) {
        return $entity->isPublished()
          && !in_array((string) $entity->id(), $globalIds, TRUE)
          && $this->scopeMatcher->matches($entity, [
            'entity_type' => $currentEntityType,
            'entity_id' => $currentEntityId,
          ]);
      }));
    }

    // If nothing is defined at all, return none.
    if (empty($globalIds) && empty($entityTargetedIds) && empty($poolIds) && empty($always)) {
      return ['ids' => [], 'text' => ''];
    }

    // Exclude always, global, and entity-targeted from pool to maximize variety.
    $excludeFromPool = array_merge($always, $globalIds, $entityTargetedIds);
    $poolForSelection = array_values(array_diff($poolIds, $excludeFromPool));
    $ranked = [];
    if (!empty($poolForSelection)) {
      $ranked = $this->router->getRelevantContexts($task, $poolForSelection);
    }

    $limit = $maxOverride !== NULL && $maxOverride >= 1
      ? $maxOverride
      : (int) ($settings->get('max_context_items') ?? 3);

    // Merge in priority order: global first, then entity-targeted, then always_include, then ranked.
    $final = array_slice(
      array_values(array_unique(array_merge($globalIds, $entityTargetedIds, $always, $ranked))),
      0,
      max(1, $limit)
    );

    // Render context text.
    $maxTokens = (int) ($settings->get('max_tokens') ?? 1200);
    $text = !empty($final) ? $this->renderer->render($final, $maxTokens) : '';

    return ['ids' => $final, 'text' => $text];
  }

}
