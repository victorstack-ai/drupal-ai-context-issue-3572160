<?php

declare(strict_types=1);

namespace Drupal\ai_context\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Routing\Access\AccessInterface;

/**
 * Access check for the AI Context overview page.
 */
class AiContextOverviewAccessCheck implements AccessInterface {

  /**
   * Constructs an AiContextOverviewAccessCheck object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory service.
   */
  public function __construct(
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Checks access to the overview page based on settings.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   The access result.
   */
  public function access(): AccessResultInterface {
    $config = $this->configFactory->get('ai_context.settings');
    $show_overview = $config->get('show_overview_page') ?? TRUE;

    return AccessResult::allowedIf((bool) $show_overview)
      ->addCacheableDependency($config);
  }

}
