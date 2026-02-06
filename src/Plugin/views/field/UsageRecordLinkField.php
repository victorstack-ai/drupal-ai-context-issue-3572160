<?php

declare(strict_types=1);

namespace Drupal\ai_context\Plugin\views\field;

use Drupal\ai_context\Entity\AiContextUsage;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * Views field handler to link to the single usage record view.
 *
 * @ViewsField("ai_context_usage_record_link")
 */
final class UsageRecordLinkField extends FieldPluginBase {

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    // This is a computed field; the values come from the row entity.
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {
    $usage = $values->_entity ?? NULL;
    if (!$usage instanceof AiContextUsage) {
      return '';
    }

    $url = Url::fromRoute('ai_context.usage_record', [
      'ai_context_usage' => $usage->id(),
    ]);

    return Link::fromTextAndUrl($this->t('View'), $url)->toRenderable();
  }

}
