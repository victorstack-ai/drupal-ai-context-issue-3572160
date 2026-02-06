<?php

declare(strict_types=1);

namespace Drupal\ai_context\EventSubscriber;

use Drupal\ai_agents\Event\AgentStartedExecutionEvent;
use Drupal\ai_agents\Event\BuildSystemPromptEvent;
use Drupal\ai_context\Service\AiContextSelector;
use Drupal\ai_context\Service\AiContextUsageTracker;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Event subscriber to append relevant context to AI agent system prompts.
 */
final class SystemPromptSubscriber implements EventSubscriberInterface {

  /**
   * Temporary storage for runner IDs keyed by agent ID.
   *
   * @var array<string, string>
   */
  private array $runnerIds = [];

  /**
   * Constructs a SystemPromptSubscriber object.
   *
   * @param \Drupal\ai_context\Service\AiContextSelector $selector
   *   The AI context selector service.
   * @param \Drupal\ai_context\Service\AiContextUsageTracker $usageTracker
   *   The AI context usage tracker service.
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack.
   */
  public function __construct(
    private readonly AiContextSelector $selector,
    private readonly AiContextUsageTracker $usageTracker,
    private readonly RouteMatchInterface $routeMatch,
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * {@inheritdoc}
   *
   * @return array
   *   The subscribed events.
   */
  public static function getSubscribedEvents(): array {
    return [
      AgentStartedExecutionEvent::EVENT_NAME => ['onAgentStarted', 100],
      BuildSystemPromptEvent::EVENT_NAME => 'onPreSystemPrompt',
    ];
  }

  /**
   * Captures the runner ID when an agent starts execution.
   *
   * @param \Drupal\ai_agents\Event\AgentStartedExecutionEvent $event
   *   The agent started execution event.
   */
  public function onAgentStarted(AgentStartedExecutionEvent $event): void {
    $agentId = $event->getAgentId();
    $runnerId = $event->getAgentRunnerId();
    if ($agentId && $runnerId) {
      $this->runnerIds[$agentId] = $runnerId;
    }
  }

  /**
   * Responds to the pre-system prompt event.
   *
   * Selects and appends relevant AI context to the system prompt based on
   * the agent ID and existing prompt content.
   *
   * @param \Drupal\ai_agents\Event\BuildSystemPromptEvent $event
   *   The build system prompt event.
   */
  public function onPreSystemPrompt(BuildSystemPromptEvent $event): void {
    $agentId = $event->getAgentId();
    $prompt = $event->getSystemPrompt();
    $tokens = $event->getTokens();

    if ($agentId && $prompt) {
      $result = $this->selector->select($prompt, $agentId);
      if (!empty($result['text'])) {
        $contextPrompt = (string) $result['text'];

        // Record usage if we have a runner ID for this agent.
        if (!empty($result['ids']) && isset($this->runnerIds[$agentId])) {
          $runnerId = $this->runnerIds[$agentId];

          // Get route from tokens or current request.
          $route = $this->getRouteFromTokens($tokens) ?? $this->getCurrentRoute();

          $this->usageTracker->recordUsage(
            $result['ids'],
            $agentId,
            $runnerId,
            $route
          );

          // Try to attach entity from route context or event tokens.
          $entityInfo = $this->getEntityFromRoute();
          if ($entityInfo === NULL) {
            $entityInfo = $this->getEntityFromTokens($tokens);
          }
          if ($entityInfo !== NULL) {
            $this->usageTracker->attachEntity(
              $runnerId,
              $entityInfo['entity_type'],
              $entityInfo['entity_id'],
              $route
            );
          }
        }
      }
    }
    if (!isset($contextPrompt)) {
      return;
    }
    $append = "\n\nThe following site-specific context applies to this task. Use it strictly when relevant; do not override user intent.\n";
    $append .= "-----------------------------------------------\n";
    $append .= $contextPrompt;
    $append .= "-----------------------------------------------\n";
    $event->setSystemPrompt($prompt . $append);
  }

  /**
   * Gets the current route path.
   *
   * @return string|null
   *   The current route path or NULL.
   */
  private function getCurrentRoute(): ?string {
    $request = $this->requestStack->getCurrentRequest();
    if ($request) {
      // Get path without query parameters.
      return $request->getPathInfo();
    }
    return NULL;
  }

  /**
   * Extracts route from event tokens.
   *
   * @param array $tokens
   *   The tokens from the event.
   *
   * @return string|null
   *   The route path or NULL.
   */
  private function getRouteFromTokens(array $tokens): ?string {
    // Check for route passed in tokens (e.g., by Canvas AI).
    if (!empty($tokens['route']) && is_string($tokens['route'])) {
      return $tokens['route'];
    }
    if (!empty($tokens['path']) && is_string($tokens['path'])) {
      return $tokens['path'];
    }
    return NULL;
  }

  /**
   * Extracts entity information from the current route.
   *
   * @return array{entity_type: string, entity_id: int}|null
   *   Array with entity_type and entity_id, or NULL if no entity in route.
   */
  private function getEntityFromRoute(): ?array {
    // Check route parameters for entities.
    $parameters = $this->routeMatch->getParameters()->all();

    foreach ($parameters as $value) {
      if ($value instanceof EntityInterface) {
        return [
          'entity_type' => $value->getEntityTypeId(),
          'entity_id' => (int) $value->id(),
        ];
      }
    }

    return NULL;
  }

  /**
   * Extracts entity information from event tokens.
   *
   * @param array $tokens
   *   The tokens from the event.
   *
   * @return array{entity_type: string, entity_id: int}|null
   *   Array with entity_type and entity_id, or NULL if no entity in tokens.
   */
  private function getEntityFromTokens(array $tokens): ?array {
    // Check for explicit entity_type and entity_id string values.
    // Canvas AI and other modules pass these as strings.
    if (!empty($tokens['entity_type']) && !empty($tokens['entity_id'])) {
      $entityType = $tokens['entity_type'];
      $entityId = $tokens['entity_id'];
      if (is_string($entityType) && (is_numeric($entityId))) {
        return [
          'entity_type' => $entityType,
          'entity_id' => (int) $entityId,
        ];
      }
    }

    // Check tokens for entity objects (common token types).
    $entityTokenTypes = [
      'node', 'media', 'user', 'taxonomy_term', 'paragraph',
      'canvas_page', 'canvas_template', 'canvas_component',
    ];

    foreach ($entityTokenTypes as $tokenType) {
      if (isset($tokens[$tokenType]) && $tokens[$tokenType] instanceof EntityInterface) {
        return [
          'entity_type' => $tokens[$tokenType]->getEntityTypeId(),
          'entity_id' => (int) $tokens[$tokenType]->id(),
        ];
      }
    }

    // Also check for any EntityInterface in tokens.
    foreach ($tokens as $value) {
      if ($value instanceof EntityInterface) {
        return [
          'entity_type' => $value->getEntityTypeId(),
          'entity_id' => (int) $value->id(),
        ];
      }
    }

    return NULL;
  }

}
