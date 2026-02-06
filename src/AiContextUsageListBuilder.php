<?php

declare(strict_types=1);

namespace Drupal\ai_context;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * List builder for AI Context Usage entities.
 */
final class AiContextUsageListBuilder extends EntityListBuilder {

  /**
   * The date formatter service.
   *
   * @var \Drupal\Core\Datetime\DateFormatterInterface
   */
  protected DateFormatterInterface $dateFormatter;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type) {
    return new static(
      $entity_type,
      $container->get('entity_type.manager')->getStorage($entity_type->id()),
      $container->get('date.formatter'),
      $container->get('entity_type.manager'),
    );
  }

  /**
   * Constructs a new AiContextUsageListBuilder object.
   *
   * @param \Drupal\Core\Entity\EntityTypeInterface $entity_type
   *   The entity type definition.
   * @param \Drupal\Core\Entity\EntityStorageInterface $storage
   *   The entity storage.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $date_formatter
   *   The date formatter service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   */
  public function __construct(
    EntityTypeInterface $entity_type,
    EntityStorageInterface $storage,
    DateFormatterInterface $date_formatter,
    EntityTypeManagerInterface $entity_type_manager,
  ) {
    parent::__construct($entity_type, $storage);
    $this->dateFormatter = $date_formatter;
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    $header['context_item'] = $this->t('Context Item');
    $header['agent_id'] = $this->t('Agent');
    $header['target_entity_type'] = $this->t('Entity Type');
    $header['target_entity_id'] = $this->t('Entity ID');
    $header['tools_used'] = $this->t('Tools Used');
    $header['routes'] = $this->t('Routes');
    $header['changed'] = $this->t('Last Used');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\ai_context\Entity\AiContextUsage $entity */

    // Load context item label.
    $context_item_id = $entity->getContextItemId();
    $context_item_label = $context_item_id;
    if ($context_item_id) {
      $context_item = $this->entityTypeManager->getStorage('ai_context_item')->load($context_item_id);
      if ($context_item) {
        $context_item_label = $context_item->label();
      }
    }

    $row['context_item'] = $context_item_label;
    $row['agent_id'] = $entity->getAgentId();
    $row['target_entity_type'] = $entity->getTargetEntityType() ?? '-';
    $row['target_entity_id'] = $entity->getTargetEntityId() ?? '-';

    // Format tools used.
    $tools = $entity->getToolsUsed();
    if (empty($tools)) {
      $row['tools_used'] = '-';
    }
    else {
      $row['tools_used'] = implode(', ', $tools);
    }

    // Format routes.
    $routes = $entity->getRoutes();
    if (empty($routes)) {
      $row['routes'] = '-';
    }
    else {
      $row['routes'] = implode(', ', $routes);
    }

    $row['changed'] = $this->dateFormatter->format($entity->getChangedTime(), 'short');

    return $row + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   */
  public function getDefaultOperations(EntityInterface $entity): array {
    $operations = parent::getDefaultOperations($entity);

    // Remove edit operation since usage records are managed programmatically.
    unset($operations['edit']);

    return $operations;
  }

  /**
   * {@inheritdoc}
   */
  public function render(): array {
    $build = parent::render();
    $build['#empty'] = $this->t('No AI Context usage has been recorded yet.');
    return $build;
  }

}
