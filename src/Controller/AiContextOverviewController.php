<?php

declare(strict_types=1);

namespace Drupal\ai_context\Controller;

use Drupal\Core\Controller\ControllerBase;

/**
 * Controller for the AI Context overview page.
 */
final class AiContextOverviewController extends ControllerBase {

  /**
   * Builds the AI Context overview page.
   *
   * @return array
   *   A render array for the overview page.
   */
  public function overview(): array {
    $build = [
      '#theme' => 'ai_context_overview',
      '#attached' => [
        'library' => ['ai_context/ai_context_overview'],
      ],
    ];

    return $build;
  }

}
