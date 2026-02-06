<?php

declare(strict_types=1);

namespace Drupal\ai_context\Plugin\views\field;

use Drupal\Component\Utility\Html;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * Field handler to display JSON array data as a formatted list.
 *
 * @ViewsField("ai_context_json_array")
 */
class JsonArrayField extends FieldPluginBase {

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {
    $value = $this->getValue($values);

    if (empty($value)) {
      return '-';
    }

    // Decode JSON array.
    $decoded = json_decode($value, TRUE);

    if (is_array($decoded) && !empty($decoded)) {
      // Return as comma-separated list with space after comma for wrapping.
      return Html::escape(implode(', ', $decoded));
    }

    // Fallback: if JSON decode failed, try to clean up the raw string.
    // Remove brackets, quotes, and backslashes manually.
    $cleaned = $value;
    // Remove leading/trailing brackets.
    $cleaned = trim($cleaned, '[]');
    // Remove escaped backslashes (e.g., \/ becomes /).
    $cleaned = stripslashes($cleaned);
    // Remove double quotes around items.
    $cleaned = str_replace('"', '', $cleaned);
    // Add space after commas.
    $cleaned = str_replace(',', ', ', $cleaned);
    // Clean up any double spaces.
    $cleaned = preg_replace('/\s+/', ' ', $cleaned);

    if (empty(trim($cleaned))) {
      return '-';
    }

    return Html::escape(trim($cleaned));
  }

}
