<?php

declare(strict_types=1);

namespace Drupal\ai_context\Plugin\AiContextScope;

use Drupal\ai_context\Scope\AiContextScopeItemInterface;

/**
 * Interface for context scope plugins.
 */
interface AiContextScopeInterface
{
  /**
   * Checks whether the given context item is in scope.
   *
   * @param \Drupal\ai_context\Scope\AiContextScopeItemInterface $contextItem
   *   The context item being evaluated.
   * @param array $context
   *   Runtime matching context. Implementations may use keys they understand.
   *
   * @return bool
   *   TRUE when the context item is in scope for this plugin.
   */
    public function applies(AiContextScopeItemInterface $contextItem, array $context = []): bool;
}
