<?php

declare(strict_types=1);

namespace Drupal\ai_context\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Controller for redirecting admin AI routes.
 */
final class AiContextRedirectController extends ControllerBase {

  /**
   * Redirects to /admin/ai/context.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   A redirect response.
   */
  public function redirectToContext(): RedirectResponse {
    $url = Url::fromRoute('ai_context.context_redirect');
    return new RedirectResponse($url->toString(), 301);
  }

  /**
   * Redirects to the appropriate default page based on settings.
   *
   * If the overview page is enabled, redirects to the overview.
   * Otherwise, redirects to the Context Items collection.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   A redirect response.
   */
  public function redirectToDefault(): RedirectResponse {
    $config = $this->config('ai_context.settings');
    $show_overview = $config->get('show_overview_page') ?? TRUE;

    if ($show_overview) {
      $url = Url::fromRoute('ai_context.overview');
    }
    else {
      $url = Url::fromRoute('entity.ai_context_item.collection');
    }

    return new RedirectResponse($url->toString(), 302);
  }

  /**
   * Redirects to the AI Context Items collection page.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   A redirect response.
   */
  public function redirectToContextItems(): RedirectResponse {
    $url = Url::fromRoute('entity.ai_context_item.collection');
    return new RedirectResponse($url->toString(), 301);
  }

  /**
   * Redirects to the General Settings page.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   A redirect response.
   */
  public function redirectToGeneralSettings(): RedirectResponse {
    $url = Url::fromRoute('ai_context.settings.general');
    return new RedirectResponse($url->toString(), 301);
  }

}

