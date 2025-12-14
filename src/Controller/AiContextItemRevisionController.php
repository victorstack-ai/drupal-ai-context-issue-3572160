<?php

declare(strict_types=1);

namespace Drupal\ai_context\Controller;

use Drupal\ai_context\Entity\AiContextItem;
use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Returns responses for AI Context Item Revision routes.
 */
final class AiContextItemRevisionController extends ControllerBase {

  /**
   * Returns a form for revision overview page.
   *
   * @param \Drupal\ai_context\Entity\AiContextItem $ai_context_item
   *   The AI Context Item whose revisions are inspected.
   *
   * @return array
   *   Render array containing the revisions table for $ai_context_item.
   */
  public function revisionOverview(AiContextItem $ai_context_item): array {
    if (!$ai_context_item->access('view')) {
      throw new AccessDeniedHttpException();
    }
    return $this->formBuilder()->getForm('Drupal\ai_context\Form\AiContextItemRevisionOverviewForm', $ai_context_item);
  }


}

