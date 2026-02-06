<?php

declare(strict_types=1);

namespace Drupal\ai_context\Plugin\views\field;

use Drupal\ai_context\Entity\AiContextUsage;
use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Link;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Views field handler to link to the target entity for a usage record.
 *
 * @ViewsField("ai_context_target_entity_link")
 */
final class TargetEntityLinkField extends FieldPluginBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs a TargetEntityLinkField object.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin_id for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    // This is a computed field; the values come from the row entity.
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {
    $usage = $values->_entity ?? NULL;
    if (!$usage instanceof AiContextUsage) {
      return '-';
    }

    $target_entity_type = $usage->getTargetEntityType();
    $target_entity_id = $usage->getTargetEntityId();
    if ($target_entity_type === NULL || $target_entity_id === NULL) {
      return '-';
    }

    $fallback_label = "{$target_entity_type}:{$target_entity_id}";

    try {
      $storage = $this->entityTypeManager->getStorage($target_entity_type);
      $entity = $storage->load($target_entity_id);
    }
    catch (\Exception) {
      return Html::escape($fallback_label);
    }

    if (!$entity) {
      return Html::escape($fallback_label);
    }

    if (!$entity->access('view')) {
      return Html::escape($fallback_label);
    }

    $label = $entity->label();
    $link_label = $label ? "{$label} ({$fallback_label})" : $fallback_label;

    try {
      $url = $entity->toUrl();
      return Link::fromTextAndUrl($link_label, $url)->toRenderable();
    }
    catch (\Exception) {
      return Html::escape($fallback_label);
    }
  }

}
