<?php

declare(strict_types=1);

namespace Drupal\ai_context\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a confirmation form for clearing all usage records.
 */
final class AiContextUsageClearForm extends ConfirmFormBase {

  /**
   * Constructs an AiContextUsageClearForm object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ai_context_usage_clear_confirm';
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion() {
    return $this->t('Are you sure you want to delete all usage records?');
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription() {
    $count = $this->entityTypeManager
      ->getStorage('ai_context_usage')
      ->getQuery()
      ->accessCheck(FALSE)
      ->count()
      ->execute();

    return $this->formatPlural(
      $count,
      'This will permanently delete 1 usage record. This action cannot be undone.',
      'This will permanently delete @count usage records. This action cannot be undone.'
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText() {
    return $this->t('Delete all');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl() {
    return new Url('ai_context.settings.usage');
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $storage = $this->entityTypeManager->getStorage('ai_context_usage');

    // Delete all usage records in batches to avoid memory issues.
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->execute();

    if (!empty($ids)) {
      $entities = $storage->loadMultiple($ids);
      $storage->delete($entities);

      $this->messenger()->addStatus($this->formatPlural(
        count($ids),
        'Deleted 1 usage record.',
        'Deleted @count usage records.'
      ));
    }
    else {
      $this->messenger()->addStatus($this->t('No usage records to delete.'));
    }

    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
