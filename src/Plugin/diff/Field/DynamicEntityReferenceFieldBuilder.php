<?php

namespace Drupal\ai_context\Plugin\diff\Field;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\diff\FieldDiffBuilderBase;

/**
 * Plugin to diff dynamic entity reference fields.
 *
 * @FieldDiffBuilder(
 *   id = "dynamic_entity_reference_field_diff_builder",
 *   label = @Translation("Dynamic Entity Reference Field Diff"),
 *   field_types = {
 *     "dynamic_entity_reference"
 *   },
 * )
 */
class DynamicEntityReferenceFieldBuilder extends FieldDiffBuilderBase {

  /**
   * {@inheritdoc}
   */
  public function build(FieldItemListInterface $field_items) {
    $result = [];

    foreach ($field_items as $field_key => $field_item) {
      if (!$field_item->isEmpty()) {
        $values = $field_item->getValue();
        $entity = $field_item->entity;

        if ($entity) {
          if ($this->configuration['compare_entity_reference'] == 'label') {
            $result[$field_key][] = $entity->getEntityTypeId() . ': ' . $entity->label();
          }
          else {
            $result[$field_key][] = $this->t('@type ID: @id', [
              '@type' => $values['target_type'],
              '@id' => $values['target_id'],
            ]);
          }
        }
      }
    }

    return $result;
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form['compare_entity_reference'] = [
      '#type' => 'select',
      '#title' => $this->t('Compare'),
      '#options' => [
        'id' => $this->t('Entity type and ID'),
        'label' => $this->t('Entity type and label'),
      ],
      '#default_value' => $this->configuration['compare_entity_reference'],
    ];

    return parent::buildConfigurationForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    $this->configuration['compare_entity_reference'] = $form_state->getValue('compare_entity_reference');
    parent::submitConfigurationForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [
      'compare_entity_reference' => 'label',
    ] + parent::defaultConfiguration();
  }

}
