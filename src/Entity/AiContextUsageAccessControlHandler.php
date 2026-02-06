<?php

declare(strict_types=1);

namespace Drupal\ai_context\Entity;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Defines access control for the AI Context Usage entity.
 */
final class AiContextUsageAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account) {
    switch ($operation) {
      case 'view':
        return AccessResult::allowedIfHasPermission($account, 'view ai context usage');

      case 'delete':
        return AccessResult::allowedIfHasPermission($account, 'administer ai context');

      default:
        return AccessResult::neutral();
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL) {
    // Usage records are created programmatically, not through UI.
    return AccessResult::allowedIfHasPermission($account, 'administer ai context');
  }

}
