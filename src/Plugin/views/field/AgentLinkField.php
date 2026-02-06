<?php

declare(strict_types=1);

namespace Drupal\ai_context\Plugin\views\field;

use Drupal\Component\Utility\Html;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * Views field handler to link the agent ID to its configuration.
 *
 * @ViewsField("ai_context_agent_link")
 */
final class AgentLinkField extends FieldPluginBase {

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {
    $agent_id = $this->getValue($values);

    if (empty($agent_id)) {
      return '-';
    }

    try {
      $url = Url::fromRoute('ai_context.context_agent_edit', [
        'ai_agent' => $agent_id,
      ]);
      return Link::fromTextAndUrl((string) $agent_id, $url)->toRenderable();
    }
    catch (\Exception) {
      return Html::escape((string) $agent_id);
    }
  }

}
