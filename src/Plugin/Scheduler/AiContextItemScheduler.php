<?php

declare(strict_types=1);

namespace Drupal\ai_context\Plugin\Scheduler;

use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\scheduler\SchedulerPluginBase;

/**
 * Plugin for AI Context Item entity type.
 *
 * @package Drupal\ai_context\Plugin\Scheduler
 *
 * @SchedulerPlugin(
 *  id = "ai_context_item_scheduler",
 *  label = @Translation("AI Context Item Scheduler Plugin"),
 *  description = @Translation("Provides support for scheduling AI Context Item entities"),
 *  entityType = "ai_context_item",
 *  dependency = "ai_context",
 *  schedulerEventClass = "\Drupal\ai_context\Event\SchedulerAiContextItemEvents",
 * )
 */
class AiContextItemScheduler extends SchedulerPluginBase implements ContainerFactoryPluginInterface {}

