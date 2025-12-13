<?php

declare(strict_types=1);

namespace Drupal\ai_context\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Controller for redirecting admin AI routes.
 */
final class AiContextRedirectController extends ControllerBase {

  /**
   * Redirects to /admin/ai/context/global.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   A redirect response.
   */
  public function redirectToGlobal(): RedirectResponse {
    return new RedirectResponse('/admin/ai/context/global', 302);
  }

}

