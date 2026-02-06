<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_context\Kernel;

use Drupal\ai_context\Entity\AiContextItem;
use Drupal\ai_context\Service\AiContextUsageTracker;
use Drupal\KernelTests\KernelTestBase;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the AI context usage tracking service.
 *
 * @group ai_context
 */
#[RunTestsInSeparateProcesses]
final class AiContextUsageTrackerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'datetime',
    'text',
    'filter',
    'options',
    'node',
    'taxonomy',
    'views',
    'content_moderation',
    'workflows',
    'key',
    'modeler_api',
    'ai',
    'ai_agents',
    'dynamic_entity_reference',
    'eca',
    'eca_content',
    'eca_misc',
    'eca_render',
    'scheduler',
    'scheduler_content_moderation_integration',
    'ai_context',
  ];

  /**
   * The usage tracker service.
   *
   * @var \Drupal\ai_context\Service\AiContextUsageTracker
   */
  private AiContextUsageTracker $usageTracker;

  /**
   * A test agent ID.
   *
   * @var string
   */
  private string $agentId = 'test_agent';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('taxonomy_vocabulary');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('ai_context_item');
    $this->installEntitySchema('ai_context_usage');

    $this->installConfig(['filter']);
    $this->installConfig(['ai_context']);

    $this->usageTracker = $this->container->get('ai_context.usage_tracker');
  }

  /**
   * Tests that usage records are created and merged across runs.
   */
  public function testRecordUsageAndAttachEntity(): void {
    $user = User::create([
      'name' => 'test',
      'status' => 1,
    ]);
    $user->save();

    // Ensure a vocabulary exists for the taxonomy term used as a target entity.
    $vocabulary = Vocabulary::load('ai_context_tags');
    if (!$vocabulary) {
      $vocabulary = Vocabulary::create([
        'vid' => 'ai_context_tags',
        'name' => 'AI Context Tags',
      ]);
      $vocabulary->save();
    }

    $term = Term::create([
      'vid' => $vocabulary->id(),
      'name' => 'Tag 1',
    ]);
    $term->save();

    $context_item_1 = AiContextItem::create([
      'type' => 'default',
      'uid' => $user->id(),
      'label' => 'Context 1',
      'content' => [
        [
          'value' => 'Context 1 content',
          'format' => 'plain_text',
        ],
      ],
    ]);
    $context_item_1->save();

    $context_item_2 = AiContextItem::create([
      'type' => 'default',
      'uid' => $user->id(),
      'label' => 'Context 2',
      'content' => [
        [
          'value' => 'Context 2 content',
          'format' => 'plain_text',
        ],
      ],
    ]);
    $context_item_2->save();

    // First run: records created without an entity attached.
    $this->usageTracker->recordUsage(
      [$context_item_1->id(), $context_item_2->id()],
      $this->agentId,
      'runner-1',
      '/admin/foo'
    );
    $this->usageTracker->recordToolUsed('runner-1', 'ai_agent:content_entity_seeder');
    $this->usageTracker->attachEntity('runner-1', 'taxonomy_term', (int) $term->id(), '/taxonomy/term/' . $term->id());

    $storage = $this->container->get('entity_type.manager')->getStorage('ai_context_usage');
    $ids = $storage->getQuery()->accessCheck(FALSE)->execute();
    $this->assertCount(2, $ids, 'Creates one record per context item.');

    $records = $storage->loadMultiple($ids);
    foreach ($records as $record) {
      /** @var \Drupal\ai_context\Entity\AiContextUsage $record */
      $this->assertSame('runner-1', $record->getRunnerId());
      $this->assertSame($this->agentId, $record->getAgentId());
      $this->assertSame('taxonomy_term', $record->getTargetEntityType());
      $this->assertSame((int) $term->id(), $record->getTargetEntityId());
      $this->assertContains('ai_agent:content_entity_seeder', $record->getToolsUsed());
      $this->assertContains('/admin/foo', $record->getRoutes());
    }

    // Second run: records are created again before the entity is known, and
    // then merged onto the existing context+agent+entity records.
    $this->usageTracker->recordUsage(
      [$context_item_1->id(), $context_item_2->id()],
      $this->agentId,
      'runner-2',
      '/admin/bar'
    );
    $this->usageTracker->recordToolUsed('runner-2', 'ai_agent:another_tool');
    $this->usageTracker->attachEntity('runner-2', 'taxonomy_term', (int) $term->id(), '/taxonomy/term/' . $term->id());

    $ids_after = $storage->getQuery()->accessCheck(FALSE)->execute();
    $this->assertCount(2, $ids_after, 'Records are merged rather than duplicated.');

    $records_after = $storage->loadMultiple($ids_after);
    foreach ($records_after as $record) {
      /** @var \Drupal\ai_context\Entity\AiContextUsage $record */
      $this->assertSame('runner-2', $record->getRunnerId());
      $this->assertContains('ai_agent:another_tool', $record->getToolsUsed());
      $this->assertContains('/admin/bar', $record->getRoutes());
      $this->assertContains('/admin/foo', $record->getRoutes(), 'Routes are preserved when merging records.');
    }
  }

  /**
   * Tests that disabling tracking prevents record creation.
   */
  public function testTrackingDisabled(): void {
    $config = $this->config('ai_context.settings');
    $this->assertTrue((bool) $config->get('usage_tracking_enabled'));

    $this->container->get('config.factory')
      ->getEditable('ai_context.settings')
      ->set('usage_tracking_enabled', FALSE)
      ->save();

    $this->usageTracker->recordUsage([1], $this->agentId, 'runner-3', '/admin/baz');

    $storage = $this->container->get('entity_type.manager')->getStorage('ai_context_usage');
    $ids = $storage->getQuery()->accessCheck(FALSE)->execute();
    $this->assertCount(0, $ids, 'No records are created when tracking is disabled.');
  }

}
