<?php

declare(strict_types=1);

namespace Drupal\ai_context\Service;

use Drupal\ai_context\AiContextScopeManager;
use Drupal\ai_context\Scope\AiContextScopeItemInterface;

/**
 * Evaluates a context item against all registered scope plugins.
 */
final class AiContextScopeMatcher
{
  /**
   * Constructs an AiContextScopeMatcher object.
   *
   * @param \Drupal\ai_context\AiContextScopeManager $scopeManager
   *   The scope plugin manager.
   */
    public function __construct(
        private readonly AiContextScopeManager $scopeManager,
    ) {
    }

  /**
   * Checks whether a context item matches all active scope plugins.
   *
   * @param \Drupal\ai_context\Scope\AiContextScopeItemInterface $contextItem
   *   The context item to evaluate.
   * @param array $context
   *   Runtime context passed to plugins.
   *
   * @return bool
   *   TRUE if all plugins report a match.
   */
    public function matches(AiContextScopeItemInterface $contextItem, array $context = []): bool
    {
        foreach (array_keys($this->scopeManager->getDefinitions()) as $pluginId) {
            $plugin = $this->scopeManager->createInstance($pluginId);
            if (!$plugin->applies($contextItem, $context)) {
                return false;
            }
        }

        return true;
    }
}
