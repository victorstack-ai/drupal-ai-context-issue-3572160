<?php

declare(strict_types=1);

namespace Drupal\ai_context\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Alters routes for AI Context module.
 */
class AiContextRouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    // Add access check to the usage view route.
    if ($route = $collection->get('view.ai_context_usage.page_usage')) {
      $route->setRequirement('_ai_context_usage_access', 'TRUE');
    }
  }

}
