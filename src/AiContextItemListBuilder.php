<?php

declare(strict_types=1);

namespace Drupal\ai_context;

use Drupal\Component\Utility\Unicode;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;

/**
 * List builder for AI Context Item content entities.
 */
final class AiContextItemListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    $header['label'] = $this->t('Label');
    $header['description'] = $this->t('Description');
    $header['tags'] = $this->t('Tags');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\ai_context\Entity\AiContextItem $entity */
    $row['label'] = $entity->label();
    $description = $entity->getDescription();
    // Strip HTML tags from description before truncating.
    $description = strip_tags($description);
    $row['description'] = Unicode::truncate($description, 400);

    // Load tag labels instead of showing IDs.
    $tag_ids = $entity->getTagIds();
    $tag_labels = [];
    if (!empty($tag_ids)) {
      $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadMultiple($tag_ids);
      foreach ($terms as $term) {
        $tag_labels[] = $term->label();
      }
    }
    $row['tags'] = implode(', ', $tag_labels);

    // Explicitly build operations to ensure they're included.
    $row['operations']['data'] = $this->buildOperations($entity);

    return $row;
  }

  /**
   * {@inheritdoc}
   */
  public function getDefaultOperations(EntityInterface $entity): array {
    $operations = [];

    // Add edit operation if user has access.
    if ($entity->hasLinkTemplate('edit-form') && $entity->access('update')) {
      $edit_url = $this->ensureDestination($entity->toUrl('edit-form'));
      $operations['edit'] = [
        'title' => $this->t('Edit'),
        'weight' => 10,
        'url' => $edit_url,
      ];
    }

    // Add delete operation if user has access.
    if ($entity->hasLinkTemplate('delete-form') && $entity->access('delete')) {
      $delete_url = $this->ensureDestination($entity->toUrl('delete-form'));
      $operations['delete'] = [
        'title' => $this->t('Delete'),
        'weight' => 100,
        'url' => $delete_url,
      ];
    }

    return $operations;
  }

  /**
   * {@inheritdoc}
   */
  public function render(): array {
    $build = parent::render();
    $build['#empty'] = $this->t('There are no AI Context Items yet. <a href=":url">Add one</a>.', [
      ':url' => $this->entityType->getLinkTemplate('add-form'),
    ]);
    return $build;
  }

}

