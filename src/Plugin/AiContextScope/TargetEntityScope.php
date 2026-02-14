<?php

declare(strict_types=1);

namespace Drupal\ai_context\Plugin\AiContextScope;

use Drupal\ai_context\Annotation\AiContextScope;
use Drupal\ai_context\Scope\AiContextScopeItemInterface;

/**
 * Applies entity target matching for context items.
 *
 * @AiContextScope(
 *   id = "target_entity",
 *   label = @Translation("Target entity")
 * )
 */
final class TargetEntityScope extends AiContextScopeBase
{
  /**
   * {@inheritdoc}
   */
    public function applies(AiContextScopeItemInterface $contextItem, array $context = []): bool
    {
      // Untargeted items always match.
        if (!$contextItem->hasTargetEntities()) {
            return true;
        }

        $entityType = $context['entity_type'] ?? null;
        $entityId = $context['entity_id'] ?? null;

      // Targeted items need a current entity to match.
        if (empty($entityType) || empty($entityId)) {
            return false;
        }

        foreach ($contextItem->get('target_entities') as $item) {
            if ($item->target_type === $entityType && (string) $item->target_id === (string) $entityId) {
                return true;
            }
        }

        return false;
    }
}
