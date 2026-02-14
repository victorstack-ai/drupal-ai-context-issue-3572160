<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_context\Unit;

use Drupal\ai_context\AiContextScopeManager;
use Drupal\ai_context\Scope\AiContextScopeItemInterface;
use Drupal\ai_context\Plugin\AiContextScope\AiContextScopeInterface;
use Drupal\ai_context\Service\AiContextScopeMatcher;
use PHPUnit\Framework\TestCase;

/**
 * Tests the AiContextScopeMatcher service.
 *
 * @group ai_context
 */
final class AiContextScopeMatcherTest extends TestCase
{
  /**
   * Tests all scope plugins are evaluated.
   */
    public function testMatchesEvaluatesAllPlugins(): void
    {
        $item = $this->createMock(AiContextScopeItemInterface::class);

        $pluginA = $this->createMock(AiContextScopeInterface::class);
        $pluginA->expects($this->once())
        ->method('applies')
        ->with($item, ['entity_type' => 'node', 'entity_id' => 5])
        ->willReturn(true);

        $pluginB = $this->createMock(AiContextScopeInterface::class);
        $pluginB->expects($this->once())
        ->method('applies')
        ->with($item, ['entity_type' => 'node', 'entity_id' => 5])
        ->willReturn(true);

        $manager = $this->createMock(AiContextScopeManager::class);
        $manager->expects($this->once())
        ->method('getDefinitions')
        ->willReturn([
        'scope_a' => [],
        'scope_b' => [],
        ]);
        $manager->expects($this->exactly(2))
        ->method('createInstance')
        ->willReturnMap([
        ['scope_a', [], $pluginA],
        ['scope_b', [], $pluginB],
        ]);

        $matcher = new AiContextScopeMatcher($manager);
        $this->assertTrue($matcher->matches($item, ['entity_type' => 'node', 'entity_id' => 5]));
    }

  /**
   * Tests matching stops when one plugin fails.
   */
    public function testMatchesReturnsFalseWhenPluginFails(): void
    {
        $item = $this->createMock(AiContextScopeItemInterface::class);

        $pluginA = $this->createMock(AiContextScopeInterface::class);
        $pluginA->expects($this->once())
        ->method('applies')
        ->willReturn(true);

        $pluginB = $this->createMock(AiContextScopeInterface::class);
        $pluginB->expects($this->once())
        ->method('applies')
        ->willReturn(false);

        $manager = $this->createMock(AiContextScopeManager::class);
        $manager->method('getDefinitions')
        ->willReturn([
        'scope_a' => [],
        'scope_b' => [],
        ]);
        $manager->method('createInstance')
        ->willReturnMap([
        ['scope_a', [], $pluginA],
        ['scope_b', [], $pluginB],
        ]);

        $matcher = new AiContextScopeMatcher($manager);
        $this->assertFalse($matcher->matches($item));
    }
}
