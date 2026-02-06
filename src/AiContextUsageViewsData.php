<?php

declare(strict_types=1);

namespace Drupal\ai_context;

use Drupal\views\EntityViewsData;

/**
 * Provides Views data for AI Context Usage entities.
 */
class AiContextUsageViewsData extends EntityViewsData {

  /**
   * {@inheritdoc}
   */
  public function getViewsData(): array {
    $data = parent::getViewsData();

    // Override the agent_id field to link to the agent configuration.
    if (isset($data['ai_context_usage']['agent_id'])) {
      $data['ai_context_usage']['agent_id']['field']['id'] = 'ai_context_agent_link';
    }

    // Override the tools_used field to use our custom JSON array formatter.
    if (isset($data['ai_context_usage']['tools_used'])) {
      $data['ai_context_usage']['tools_used']['field']['id'] = 'ai_context_json_array';
    }

    // Override the routes field to use our custom JSON array formatter.
    if (isset($data['ai_context_usage']['routes'])) {
      $data['ai_context_usage']['routes']['field']['id'] = 'ai_context_json_array';
    }

    // Computed field for linking to the target entity (when available).
    $data['ai_context_usage']['target_entity_link'] = [
      'title' => $this->t('Target entity'),
      'help' => $this->t('Link to the entity that was created or updated.'),
      'field' => [
        'id' => 'ai_context_target_entity_link',
      ],
    ];

    // Computed field for viewing a single usage record.
    $data['ai_context_usage']['usage_record_link'] = [
      'title' => $this->t('View'),
      'help' => $this->t('Link to view a single usage record.'),
      'field' => [
        'id' => 'ai_context_usage_record_link',
      ],
    ];

    return $data;
  }

}
