<?php

declare(strict_types=1);

namespace Drupal\ai_context\Form;

use Drupal\ai_context\Entity\AiContextItemType;
use Drupal\Core\Entity\BundleEntityFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Form handler for AI Context Item Type edit form.
 *
 * This form provides publishing defaults and allows the Scheduler module to
 * automatically add its scheduling settings via hook_form_alter().
 */
class AiContextItemTypeForm extends BundleEntityFormBase {

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);

    /** @var \Drupal\ai_context\Entity\AiContextItemType $type */
    $type = $this->entity;

    // Hide the basic fields since we only have one type.
    // Scheduler will add its settings via form_alter.
    $form['label'] = [
      '#type' => 'value',
      '#value' => $type->label(),
    ];

    $form['id'] = [
      '#type' => 'value',
      '#value' => $type->id(),
    ];

    // Publishing defaults - stored on the bundle entity (like node types).
    $form['publishing'] = [
      '#type' => 'details',
      '#title' => $this->t('Publishing'),
      '#open' => FALSE,
      '#weight' => -10,
    ];

    $form['publishing']['default_status'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Published'),
      '#default_value' => $type->getDefaultStatus(),
      '#description' => $this->t('New AI Context Items of this type will be published by default.'),
    ];

    $form['publishing']['new_revision'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Create new revision'),
      '#default_value' => $type->shouldCreateNewRevision(),
      '#description' => $this->t('New revisions will be created by default when editing AI Context Items of this type.'),
    ];

    return $this->protectBundleIdElement($form);
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\ai_context\Entity\AiContextItemType $type */
    $type = $this->entity;

    // Set publishing defaults from form values.
    $type->setDefaultStatus((bool) $form_state->getValue('default_status'));
    $type->setNewRevision((bool) $form_state->getValue('new_revision'));

    $status = $type->save();

    $this->messenger()->addStatus($this->t('Publishing and scheduling settings have been saved.'));
    $form_state->setRedirect('entity.ai_context_item_type.edit_form', [
      'ai_context_item_type' => $type->id(),
    ]);

    return $status;
  }

}

