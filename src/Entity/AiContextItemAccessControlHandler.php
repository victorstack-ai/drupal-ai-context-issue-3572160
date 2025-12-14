<?php

declare(strict_types=1);

namespace Drupal\ai_context\Entity;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Access control handler for AI Context Item entities.
 */
final class AiContextItemAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResult {
    // Administer permission bypasses all checks.
    if ($account->hasPermission('administer ai context')) {
      return AccessResult::allowed()->cachePerPermissions();
    }

    // Get the uid field value, handling cases where it might not exist.
    $is_owner = FALSE;
    if ($entity->hasField('uid')) {
      $uid_field = $entity->get('uid');
      $uid = $uid_field && !$uid_field->isEmpty() ? $uid_field->target_id : NULL;
      $account_id = $account->id();
      $is_owner = $account_id && $uid && (int) $uid === (int) $account_id;
    }

    switch ($operation) {
      case 'view':
        // View access is handled by the collection route permission.
        return AccessResult::neutral();

      case 'update':
        if ($is_owner && $account->hasPermission('edit own ai context item')) {
          return AccessResult::allowed()->cachePerPermissions()->cachePerUser()->addCacheableDependency($entity);
        }
        if ($account->hasPermission('edit any ai context item')) {
          return AccessResult::allowed()->cachePerPermissions()->addCacheableDependency($entity);
        }
        return AccessResult::forbidden()->cachePerPermissions()->addCacheableDependency($entity);

      case 'delete':
        if ($is_owner && $account->hasPermission('delete own ai context item')) {
          return AccessResult::allowed()->cachePerPermissions()->cachePerUser()->addCacheableDependency($entity);
        }
        if ($account->hasPermission('delete any ai context item')) {
          return AccessResult::allowed()->cachePerPermissions()->addCacheableDependency($entity);
        }
        return AccessResult::forbidden()->cachePerPermissions()->addCacheableDependency($entity);

      default:
        return AccessResult::neutral();
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResult {
    // Administer permission bypasses all checks.
    if ($account->hasPermission('administer ai context')) {
      return AccessResult::allowed()->cachePerPermissions();
    }

    if ($account->hasPermission('create ai context item')) {
      return AccessResult::allowed()->cachePerPermissions();
    }

    return AccessResult::forbidden()->cachePerPermissions();
  }

}
