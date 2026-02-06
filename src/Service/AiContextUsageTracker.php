<?php

declare(strict_types=1);

namespace Drupal\ai_context\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Service for tracking AI context usage with entities.
 */
final class AiContextUsageTracker {

  /**
   * Constructs an AiContextUsageTracker object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Checks if usage tracking is enabled.
   *
   * @return bool
   *   TRUE if tracking is enabled, FALSE otherwise.
   */
  public function isTrackingEnabled(): bool {
    return (bool) $this->configFactory->get('ai_context.settings')->get('usage_tracking_enabled');
  }

  /**
   * Records usage of context items for an agent run.
   *
   * Creates or updates usage records. For records without a target entity,
   * upserts based on (context_item_id, agent_id). The runner_id is updated
   * to allow correlation with tools during the current run.
   *
   * @param array $contextIds
   *   Array of AI context item IDs that were used.
   * @param string $agentId
   *   The machine name of the agent.
   * @param string $runnerId
   *   The unique runner ID for this agent execution.
   * @param string|null $route
   *   The route path where context was used.
   */
  public function recordUsage(array $contextIds, string $agentId, string $runnerId, ?string $route = NULL): void {
    if (!$this->isTrackingEnabled()) {
      return;
    }

    if (empty($contextIds) || empty($agentId) || empty($runnerId)) {
      return;
    }

    $storage = $this->entityTypeManager->getStorage('ai_context_usage');

    foreach ($contextIds as $contextId) {
      // Skip special IDs like 'ai_context__global_context'.
      if (!is_numeric($contextId)) {
        continue;
      }

      // Check if a record already exists for this context+agent without an
      // entity attached. We'll update it rather than create a duplicate.
      $existing = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('context_item_id', $contextId)
        ->condition('agent_id', $agentId)
        ->notExists('target_entity_id')
        ->execute();

      if (!empty($existing)) {
        // Update the existing record's timestamp and runner_id.
        $usage = $storage->load(reset($existing));
        $usage->setRunnerId($runnerId);
        // Clear tools for the new run - they'll be re-added as tools execute.
        $usage->setToolsUsed([]);
        // Add route to accumulated routes.
        if ($route) {
          $usage->addRoute($route);
        }
        $usage->save();
      }
      else {
        // Create a new usage record.
        $usage = $storage->create([
          'context_item_id' => $contextId,
          'agent_id' => $agentId,
          'runner_id' => $runnerId,
        ]);
        if ($route) {
          $usage->addRoute($route);
        }
        $usage->save();
      }
    }
  }

  /**
   * Attaches entity information to usage records for a runner.
   *
   * Called when an entity is created or modified during an agent run.
   * Creates or updates records based on (context_item_id, agent_id,
   * target_entity_type, target_entity_id) to avoid duplicates.
   *
   * @param string $runnerId
   *   The unique runner ID for this agent execution.
   * @param string $entityType
   *   The entity type that was modified (e.g., 'node').
   * @param int $entityId
   *   The ID of the entity that was modified.
   * @param string|null $route
   *   The route path where entity was modified.
   */
  public function attachEntity(string $runnerId, string $entityType, int $entityId, ?string $route = NULL): void {
    if (!$this->isTrackingEnabled()) {
      return;
    }

    if (empty($runnerId) || empty($entityType) || empty($entityId)) {
      return;
    }

    $storage = $this->entityTypeManager->getStorage('ai_context_usage');

    // Find all usage records for this runner (these have the current context).
    $usages = $storage->loadByProperties([
      'runner_id' => $runnerId,
    ]);

    foreach ($usages as $usage) {
      /** @var \Drupal\ai_context\Entity\AiContextUsage $usage */
      $contextItemId = $usage->getContextItemId();
      $agentId = $usage->getAgentId();

      // Check if a record already exists for this context+agent+entity combo.
      $existingIds = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('context_item_id', $contextItemId)
        ->condition('agent_id', $agentId)
        ->condition('target_entity_type', $entityType)
        ->condition('target_entity_id', $entityId)
        ->execute();

      if ($usage->getTargetEntityId() === NULL) {
        // This record doesn't have entity info yet - add it.
        $usage->setTargetEntityType($entityType);
        $usage->setTargetEntityId($entityId);
        if ($route) {
          $usage->addRoute($route);
        }
        $usage->save();

        // Delete any old duplicate records with the same entity info,
        // but first merge their routes.
        if (!empty($existingIds)) {
          foreach ($existingIds as $existingId) {
            if ($existingId !== $usage->id()) {
              $oldRecord = $storage->load($existingId);
              if ($oldRecord) {
                // Merge routes from old record.
                foreach ($oldRecord->getRoutes() as $oldRoute) {
                  $usage->addRoute($oldRoute);
                }
                $oldRecord->delete();
              }
            }
          }
          $usage->save();
        }
      }
      elseif (!empty($existingIds)) {
        // Current record already has different entity info.
        // Update the existing record with matching entity.
        $existingUsage = $storage->load(reset($existingIds));
        $existingUsage->setRunnerId($runnerId);
        $existingUsage->setToolsUsed($usage->getToolsUsed());
        // Merge routes.
        foreach ($usage->getRoutes() as $usageRoute) {
          $existingUsage->addRoute($usageRoute);
        }
        if ($route) {
          $existingUsage->addRoute($route);
        }
        $existingUsage->save();
      }
      else {
        // This record has different entity info and no existing match.
        // Create a new record.
        $newUsage = $storage->create([
          'context_item_id' => $contextItemId,
          'agent_id' => $agentId,
          'runner_id' => $runnerId,
          'target_entity_type' => $entityType,
          'target_entity_id' => $entityId,
          'tools_used' => json_encode($usage->getToolsUsed()),
          'routes' => json_encode($route ? [$route] : []),
        ]);
        $newUsage->save();
      }
    }
  }

  /**
   * Records a tool used during an agent run.
   *
   * Adds the tool to all usage records for this runner.
   *
   * @param string $runnerId
   *   The unique runner ID for this agent execution.
   * @param string $toolId
   *   The tool plugin ID that was used.
   */
  public function recordToolUsed(string $runnerId, string $toolId): void {
    if (!$this->isTrackingEnabled()) {
      return;
    }

    if (empty($runnerId) || empty($toolId)) {
      return;
    }

    $storage = $this->entityTypeManager->getStorage('ai_context_usage');

    // Find all usage records for this runner.
    $usages = $storage->loadByProperties([
      'runner_id' => $runnerId,
    ]);

    foreach ($usages as $usage) {
      /** @var \Drupal\ai_context\Entity\AiContextUsage $usage */
      $usage->addToolUsed($toolId);
      $usage->save();
    }
  }

  /**
   * Gets all usage records for a specific context item.
   *
   * @param int $contextItemId
   *   The AI context item ID.
   *
   * @return \Drupal\ai_context\Entity\AiContextUsage[]
   *   Array of usage entities.
   */
  public function getUsageForContextItem(int $contextItemId): array {
    $storage = $this->entityTypeManager->getStorage('ai_context_usage');
    return $storage->loadByProperties([
      'context_item_id' => $contextItemId,
    ]);
  }

  /**
   * Gets all context items used for a specific entity.
   *
   * This is useful when updating entities based on context changes.
   *
   * @param string $entityType
   *   The entity type.
   * @param int $entityId
   *   The entity ID.
   *
   * @return \Drupal\ai_context\Entity\AiContextUsage[]
   *   Array of usage entities linking to context items used for this entity.
   */
  public function getContextForEntity(string $entityType, int $entityId): array {
    $storage = $this->entityTypeManager->getStorage('ai_context_usage');
    return $storage->loadByProperties([
      'target_entity_type' => $entityType,
      'target_entity_id' => $entityId,
    ]);
  }

  /**
   * Gets context item IDs used for a specific entity.
   *
   * Convenience method that returns just the IDs.
   *
   * @param string $entityType
   *   The entity type.
   * @param int $entityId
   *   The entity ID.
   *
   * @return int[]
   *   Array of AI context item IDs.
   */
  public function getContextItemIdsForEntity(string $entityType, int $entityId): array {
    $usages = $this->getContextForEntity($entityType, $entityId);
    $contextItemIds = [];

    foreach ($usages as $usage) {
      $contextItemId = $usage->getContextItemId();
      if ($contextItemId !== NULL) {
        $contextItemIds[$contextItemId] = $contextItemId;
      }
    }

    return array_values($contextItemIds);
  }

}
