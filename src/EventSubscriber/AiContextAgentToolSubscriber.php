<?php

declare(strict_types=1);

namespace Drupal\ai_context\EventSubscriber;

use Drupal\ai_agents\Event\AgentToolFinishedExecutionEvent;
use Drupal\ai_context\Service\AiContextUsageTracker;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber to track entity modifications by AI agent tools.
 */
final class AiContextAgentToolSubscriber implements EventSubscriberInterface {

  /**
   * Constructs an AiContextAgentToolSubscriber object.
   *
   * @param \Drupal\ai_context\Service\AiContextUsageTracker $usageTracker
   *   The AI context usage tracker service.
   */
  public function __construct(
    private readonly AiContextUsageTracker $usageTracker,
  ) {}

  /**
   * {@inheritdoc}
   *
   * @return array
   *   The subscribed events.
   */
  public static function getSubscribedEvents(): array {
    return [
      AgentToolFinishedExecutionEvent::EVENT_NAME => 'onToolFinished',
    ];
  }

  /**
   * Responds when a tool finishes execution.
   *
   * Records tool usage and extracts entity information from tools that
   * create or modify entities.
   *
   * @param \Drupal\ai_agents\Event\AgentToolFinishedExecutionEvent $event
   *   The agent tool finished execution event.
   */
  public function onToolFinished(AgentToolFinishedExecutionEvent $event): void {
    $tool = $event->getTool();
    $runnerId = $event->getAgentRunnerId();

    if (empty($runnerId)) {
      return;
    }

    // Record the tool that was used.
    $toolId = $tool->getPluginId();
    if (!empty($toolId)) {
      $this->usageTracker->recordToolUsed($runnerId, $toolId);
    }

    // Extract entity information based on the tool type.
    $entityInfo = $this->extractEntityInfo($tool);

    if ($entityInfo !== NULL) {
      $this->usageTracker->attachEntity(
        $runnerId,
        $entityInfo['entity_type'],
        $entityInfo['entity_id']
      );
    }
  }

  /**
   * Extracts entity type and ID from a tool that modifies entities.
   *
   * @param \Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface $tool
   *   The executed tool.
   *
   * @return array{entity_type: string, entity_id: int}|null
   *   Array with entity_type and entity_id, or NULL if not applicable.
   */
  private function extractEntityInfo($tool): ?array {
    $pluginId = $tool->getPluginId();

    // Handle ContentEntitySeeder (ai_agent:content_entity_seeder).
    if ($pluginId === 'ai_agent:content_entity_seeder') {
      return $this->extractFromContentEntitySeeder($tool);
    }

    // Handle other entity-modifying tools by checking readable output.
    // This is a fallback for tools that report "Entity of type X created/edited
    // with id: Y".
    $output = $tool->getReadableOutput();
    if (preg_match('/Entity of type (\w+) (?:created|edited) with id: (\d+)/i', $output, $matches)) {
      return [
        'entity_type' => $matches[1],
        'entity_id' => (int) $matches[2],
      ];
    }

    return NULL;
  }

  /**
   * Extracts entity info from ContentEntitySeeder tool.
   *
   * @param \Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface $tool
   *   The ContentEntitySeeder tool.
   *
   * @return array{entity_type: string, entity_id: int}|null
   *   Array with entity_type and entity_id, or NULL if not found.
   */
  private function extractFromContentEntitySeeder($tool): ?array {
    // First try to extract from the readable output.
    $output = $tool->getReadableOutput();

    // Pattern: "Entity of type node created with id: 123".
    // Or "Entity of type node edited with id: 123".
    if (preg_match('/Entity of type (\w+) (?:created|edited) with id: (\d+)/i', $output, $matches)) {
      return [
        'entity_type' => $matches[1],
        'entity_id' => (int) $matches[2],
      ];
    }

    // Fallback: try to get entity_type from context values.
    try {
      $entityType = $tool->getContextValue('entity_type');
      $entityId = $tool->getContextValue('entity_id');

      if ($entityType && $entityId) {
        return [
          'entity_type' => (string) $entityType,
          'entity_id' => (int) $entityId,
        ];
      }
    }
    catch (\Exception $e) {
      // Context values not available.
    }

    return NULL;
  }

}
