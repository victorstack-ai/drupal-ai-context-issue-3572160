<?php

declare(strict_types=1);

namespace Drupal\ai_context\Plugin\views\filter;

use Drupal\ai_context\Service\AiContextEntityTargetResolver;
use Drupal\Core\Form\FormStateInterface;
use Drupal\views\Plugin\views\filter\FilterPluginBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Filter for AI Context Item targets (global or by entity type).
 *
 * @ViewsFilter("ai_context_target_filter")
 */
class TargetFilter extends FilterPluginBase {

  /**
   * The entity target resolver.
   *
   * @var \Drupal\ai_context\Service\AiContextEntityTargetResolver
   */
  protected AiContextEntityTargetResolver $entityTargetResolver;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->entityTargetResolver = $container->get('ai_context.entity_target_resolver');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function defineOptions() {
    $options = parent::defineOptions();
    $options['value'] = ['default' => ''];
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function buildOptionsForm(&$form, FormStateInterface $form_state) {
    parent::buildOptionsForm($form, $form_state);
    $form['value'] = [
      '#type' => 'select',
      '#title' => $this->t('Default value'),
      '#options' => $this->getValueOptions(),
      '#default_value' => $this->value,
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function valueForm(&$form, FormStateInterface $form_state) {
    $form['value'] = [
      '#type' => 'select',
      '#title' => $this->t('Target'),
      '#options' => $this->getValueOptions(),
      '#default_value' => $this->value,
    ];
  }

  /**
   * Gets the filter value options.
   *
   * @return array
   *   Array of option values.
   */
  protected function getValueOptions(): array {
    $options = [
      'global' => $this->t('Global only'),
      'non_global' => $this->t('Non-global only'),
    ];

    // Add allowed entity types.
    $allowed_types = $this->entityTargetResolver->getAllowedEntityTypeOptions();
    foreach ($allowed_types as $type_id => $label) {
      $options['type:' . $type_id] = $label;
    }

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function query() {
    $this->ensureMyTable();

    $value = $this->value;
    if (is_array($value)) {
      $value = reset($value);
    }

    if (empty($value) || $value === 'All') {
      return;
    }

    if ($value === 'global') {
      // Filter to global items only.
      $this->query->addWhere($this->options['group'], "$this->tableAlias.is_global", 1, '=');
    }
    elseif ($value === 'non_global') {
      // Filter to non-global items only.
      $this->query->addWhere($this->options['group'], "$this->tableAlias.is_global", 0, '=');
    }
    elseif (str_starts_with($value, 'type:')) {
      // Filter by target entity type.
      $entity_type = substr($value, 5);
      
      // Join to the target_entities field table.
      $field_table = 'ai_context_item__target_entities';
      $join_definition = [
        'table' => $field_table,
        'field' => 'entity_id',
        'left_table' => $this->tableAlias,
        'left_field' => 'id',
        'type' => 'INNER',
      ];
      
      $join = \Drupal::service('plugin.manager.views.join')->createInstance('standard', $join_definition);
      $alias = $this->query->addRelationship($field_table, $join, $this->tableAlias);
      
      $this->query->addWhere($this->options['group'], "$alias.target_entities_target_type", $entity_type, '=');
    }
  }

  /**
   * {@inheritdoc}
   */
  public function adminSummary() {
    if ($this->isAGroup()) {
      return $this->t('grouped');
    }
    $options = $this->getValueOptions();
    $value = $this->value;
    if (is_array($value)) {
      $value = reset($value);
    }
    return $options[$value] ?? $this->t('Unknown');
  }

}
