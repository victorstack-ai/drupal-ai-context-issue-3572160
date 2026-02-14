<?php

declare(strict_types=1);

namespace Drupal\ai_context\Scope;

use Drupal\Core\Entity\FieldableEntityInterface;

/**
 * Common contract for context items evaluated by scope plugins.
 */
interface AiContextScopeItemInterface extends FieldableEntityInterface
{
    /**
     * Whether the context item has explicit entity targets.
     */
    public function hasTargetEntities(): bool;
}
