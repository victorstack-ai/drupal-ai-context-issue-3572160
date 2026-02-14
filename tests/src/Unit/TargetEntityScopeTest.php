<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_context\Unit;

use Drupal\ai_context\Scope\AiContextScopeItemInterface;
use Drupal\ai_context\Plugin\AiContextScope\TargetEntityScope;
use PHPUnit\Framework\TestCase;

/**
 * Tests the target entity scope plugin.
 *
 * @group ai_context
 */
final class TargetEntityScopeTest extends TestCase
{
  /**
   * Tests untargeted context items always apply.
   */
    public function testAppliesForUntargetedItem(): void
    {
        $item = $this->createMock(AiContextScopeItemInterface::class);
        $item->method('hasTargetEntities')->willReturn(false);

        $plugin = new TargetEntityScope([], 'target_entity', []);
        $this->assertTrue($plugin->applies($item, []));
    }

  /**
   * Tests targeted items do not apply without entity context.
   */
    public function testAppliesReturnsFalseWithoutEntityContext(): void
    {
        $item = $this->createMock(AiContextScopeItemInterface::class);
        $item->method('hasTargetEntities')->willReturn(true);

        $plugin = new TargetEntityScope([], 'target_entity', []);
        $this->assertFalse($plugin->applies($item, []));
    }

  /**
   * Tests targeted items apply when the entity matches.
   */
    public function testAppliesWhenTargetMatches(): void
    {
        $item = $this->createMock(AiContextScopeItemInterface::class);
        $item->method('hasTargetEntities')->willReturn(true);
        $item->method('get')->with('target_entities')->willReturn([
        (object) [
        'target_type' => 'node',
        'target_id' => '42',
        ],
        ]);

        $plugin = new TargetEntityScope([], 'target_entity', []);
        $this->assertTrue($plugin->applies($item, ['entity_type' => 'node', 'entity_id' => 42]));
        $this->assertFalse($plugin->applies($item, ['entity_type' => 'node', 'entity_id' => 43]));
    }
}
