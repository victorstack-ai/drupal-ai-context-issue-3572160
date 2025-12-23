<?php

declare(strict_types=1);

namespace Drupal\ai_context\Entity;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Access control handler for AI Context Item entities.
 */
final class AiContextItemAccessControlHandler extends EntityAccessControlHandler {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Map of revision operations.
   *
   * Keys contain revision operations, where values are an array containing the
   * permission operation and entity operation.
   *
   * Permission operation is used to build the required permission, e.g.
   * 'permissionOperation all ai context item revisions'.
   *
   * Entity operation is used to determine access, e.g for 'delete revision'
   * operation, an account must also have access to 'delete' operation on an
   * entity.
   */
  protected const REVISION_OPERATION_MAP = [
    'view all revisions' => ['view', 'view'],
    'view revision' => ['view', 'view'],
    'revert revision' => ['revert', 'update'],
    'delete revision' => ['delete', 'delete'],
  ];

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, $entity_type) {
    $instance = parent::createInstance($container, $entity_type);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResult {
    // Administer permission bypasses all checks (except for revision operations).
    if ($account->hasPermission('administer ai context') && !isset(static::REVISION_OPERATION_MAP[$operation])) {
      return AccessResult::allowed()->cachePerPermissions();
    }

    $cacheability = new CacheableMetadata();
    $cacheability->addCacheableDependency($entity);

    [$revision_permission_operation, $entity_operation] = static::REVISION_OPERATION_MAP[$operation] ?? [
      NULL,
      NULL,
    ];

    // Revision operations.
    if ($revision_permission_operation) {
      $cacheability->addCacheContexts(['user.permissions']);

      // If user doesn't have the permission then quit.
      $permission = "$revision_permission_operation all ai context item revisions";
      if (!$account->hasPermission($permission) && !$account->hasPermission('administer ai context')) {
        return AccessResult::neutral()->addCacheableDependency($cacheability);
      }

      // If the user has the view all revisions permission and this is the view
      // all revisions operation then we can allow access.
      if ($operation === 'view all revisions') {
        return AccessResult::allowed()->addCacheableDependency($cacheability);
      }

      // If this is the default revision, return access denied for revert or
      // delete operations.
      $cacheability->addCacheableDependency($entity);
      if ($entity->isDefaultRevision() && ($operation === 'revert revision' || $operation === 'delete revision')) {
        return AccessResult::forbidden()->addCacheableDependency($cacheability);
      }
      elseif ($account->hasPermission('administer ai context')) {
        return AccessResult::allowed()->addCacheableDependency($cacheability);
      }

      // First check the access to the default revision and finally, if the
      // entity passed in is not the default revision then check access to
      // that, too.
      $entity_storage = $this->entityTypeManager->getStorage($entity->getEntityTypeId());
      $default_revision = $entity_storage->load($entity->id());
      $access = $this->access($default_revision, $entity_operation, $account, TRUE);
      if (!$entity->isDefaultRevision()) {
        $access = $access->andIf($this->access($entity, $entity_operation, $account, TRUE));
      }
      return $access->addCacheableDependency($cacheability);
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
        // Administer permission bypasses all checks.
        if ($account->hasPermission('administer ai context')) {
          return AccessResult::allowed()->cachePerPermissions()->addCacheableDependency($entity);
        }
        // Check if the entity is published.
        if ($entity->isPublished()) {
          // Published items can be viewed by anyone with 'view ai context items'.
          if ($account->hasPermission('view ai context items')) {
            return AccessResult::allowed()->cachePerPermissions()->addCacheableDependency($entity);
          }
        }
        else {
          // Unpublished items need special permission.
          if ($account->hasPermission('view any unpublished ai context item')) {
            return AccessResult::allowed()->cachePerPermissions()->addCacheableDependency($entity);
          }
          // Allow owners to view their own unpublished items.
          if ($is_owner && $account->hasPermission('view ai context items')) {
            return AccessResult::allowed()->cachePerPermissions()->cachePerUser()->addCacheableDependency($entity);
          }
        }
        return AccessResult::neutral()->cachePerPermissions()->addCacheableDependency($entity);

      case 'update':
        // Administer permission bypasses all checks.
        if ($account->hasPermission('administer ai context')) {
          return AccessResult::allowed()->cachePerPermissions()->addCacheableDependency($entity);
        }
        if ($is_owner && $account->hasPermission('edit own ai context item')) {
          return AccessResult::allowed()->cachePerPermissions()->cachePerUser()->addCacheableDependency($entity);
        }
        if ($account->hasPermission('edit any ai context item')) {
          return AccessResult::allowed()->cachePerPermissions()->addCacheableDependency($entity);
        }
        return AccessResult::forbidden()->cachePerPermissions()->addCacheableDependency($entity);

      case 'delete':
        // Administer permission bypasses all checks.
        if ($account->hasPermission('administer ai context')) {
          return AccessResult::allowed()->cachePerPermissions()->addCacheableDependency($entity);
        }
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
