<?php

declare(strict_types=1);

namespace Drupal\ai_context;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;

/**
 * Manages AI Context scope plugins.
 */
class AiContextScopeManager extends DefaultPluginManager
{
  /**
   * Constructs an AiContextScopeManager object.
   *
   * @param \Traversable $namespaces
   *   The traversable PSR-4 namespaces.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache_backend
   *   The cache backend.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler.
   */
    public function __construct(
        \Traversable $namespaces,
        CacheBackendInterface $cache_backend,
        ModuleHandlerInterface $module_handler
    ) {
        parent::__construct(
            'Plugin/AiContextScope',
            $namespaces,
            $module_handler,
            'Drupal\\ai_context\\Plugin\\AiContextScope\\AiContextScopeInterface',
            'Drupal\\ai_context\\Annotation\\AiContextScope',
        );

        $this->alterInfo('ai_context_scope_info');
        $this->setCacheBackend($cache_backend, 'ai_context_scope_plugins');
    }
}
