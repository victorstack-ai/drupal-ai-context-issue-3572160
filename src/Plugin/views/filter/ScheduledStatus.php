<?php

declare(strict_types=1);

namespace Drupal\ai_context\Plugin\views\filter;

use Drupal\views\Plugin\views\filter\FilterPluginBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Filter for AI Context Item scheduled status.
 *
 * Checks if an entity has either publish_on or unpublish_on date set.
 *
 * @ViewsFilter("ai_context_scheduled_status")
 */
class ScheduledStatus extends FilterPluginBase {

  /**
   * {@inheritdoc}
   */
  protected function defineOptions(): array {
    $options = parent::defineOptions();
    $options['value'] = ['default' => 'all'];
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function adminSummary(): string {
    if ($this->isExposed()) {
      return $this->t('exposed')->render();
    }
    return match ($this->value) {
      'scheduled' => $this->t('Scheduled')->render(),
      'not_scheduled' => $this->t('Not scheduled')->render(),
      default => $this->t('Any')->render(),
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function valueForm(&$form, FormStateInterface $form_state): void {
    $options = [
      'scheduled' => $this->t('Scheduled'),
      'not_scheduled' => $this->t('Not scheduled'),
    ];

    // Add "- Any -" option for exposed filters.
    if ($this->isExposed()) {
      $options = ['All' => $this->t('- Any -')] + $options;
    }

    $form['value'] = [
      '#type' => 'select',
      '#title' => $this->t('Scheduled'),
      '#options' => $options,
      '#default_value' => $this->value,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    $this->ensureMyTable();

    // Skip if "all" or empty is selected.
    if (empty($this->value) || $this->value === 'all' || $this->value === 'All') {
      return;
    }

    $table = $this->tableAlias;

    if ($this->value === 'scheduled') {
      // Entity is scheduled if either publish_on OR unpublish_on has a value.
      $condition = $this->query->getConnection()->condition('OR');
      $condition->isNotNull("$table.publish_on");
      $condition->isNotNull("$table.unpublish_on");
      $this->query->addWhere($this->options['group'], $condition);
    }
    elseif ($this->value === 'not_scheduled') {
      // Entity is not scheduled if both publish_on AND unpublish_on are NULL.
      $this->query->addWhere($this->options['group'], "$table.publish_on", NULL, 'IS NULL');
      $this->query->addWhere($this->options['group'], "$table.unpublish_on", NULL, 'IS NULL');
    }
  }

  /**
   * {@inheritdoc}
   */
  public function acceptExposedInput($input): bool {
    $value = $input[$this->options['expose']['identifier']] ?? '';
    if ($value === '' || $value === 'all' || $value === 'All') {
      $this->value = 'all';
      return FALSE;
    }
    $this->value = $value;
    return TRUE;
  }

}
