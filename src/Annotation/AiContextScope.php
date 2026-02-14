<?php

declare(strict_types=1);

namespace Drupal\ai_context\Annotation;

use Drupal\Component\Annotation\Plugin;

/**
 * Defines an AI Context scope plugin annotation object.
 *
 * @Annotation
 */
final class AiContextScope extends Plugin
{
  /**
   * The plugin ID.
   *
   * @var string
   */
    public string $id;

  /**
   * The human-readable plugin label.
   *
   * @var \Drupal\Core\Annotation\Translation
   */
    public $label;
}
