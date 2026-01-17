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
    // Check if any context items exist.
    $storage = $this->entityTypeManager()->getStorage('ai_context_item');
    $count = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 1)
      ->count()
      ->execute();
    $has_context_items = $count > 0;

    // Check if any agents have context configured or if any global items exist.
    $has_configured_agents = FALSE;

    // Check for published global context items.
    $global_count = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('is_global', TRUE)
      ->condition('status', 1)
      ->count()
      ->execute();
    if ($global_count > 0) {
      $has_configured_agents = TRUE;
    }
    else {
      // Check agent pool assignments.
      $config = $this->config('ai_context.agent_pools');
      $agents = (array) ($config->get('agents') ?? []);
      foreach ($agents as $agent) {
        $context_items = (array) ($agent['context_items'] ?? []);
        $always_include = (array) ($agent['always_include'] ?? []);
        if (!empty($context_items) || !empty($always_include)) {
          $has_configured_agents = TRUE;
          break;
        }
      }
    }

    $build = [
      '#theme' => 'ai_context_overview',
      '#has_context_items' => $has_context_items,
      '#has_configured_agents' => $has_configured_agents,
      '#attached' => [
        'library' => ['ai_context/ai_context_overview'],
      ],
    ];

    return $build;
  }

}
