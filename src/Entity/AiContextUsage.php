<?php

declare(strict_types=1);

namespace Drupal\ai_context\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;

/**
 * Defines the AI Context Usage entity.
 *
 * Tracks when AI context items are used for specific entities.
 *
 * @ContentEntityType(
 *   id = "ai_context_usage",
 *   label = @Translation("AI Context Usage"),
 *   label_collection = @Translation("AI Context Usage"),
 *   label_singular = @Translation("AI Context Usage record"),
 *   label_plural = @Translation("AI Context Usage records"),
 *   handlers = {
 *     "list_builder" = "Drupal\ai_context\AiContextUsageListBuilder",
 *     "view_builder" = "Drupal\Core\Entity\EntityViewBuilder",
 *     "access" = "Drupal\ai_context\Entity\AiContextUsageAccessControlHandler",
 *     "views_data" = "Drupal\ai_context\AiContextUsageViewsData",
 *   },
 *   base_table = "ai_context_usage",
 *   admin_permission = "administer ai context",
 *   entity_keys = {
 *     "id" = "id",
 *     "uuid" = "uuid",
 *   },
 * )
 */
final class AiContextUsage extends ContentEntityBase implements EntityChangedInterface {

  use EntityChangedTrait;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['context_item_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Context Item'))
      ->setDescription(t('The AI Context Item that was used.'))
      ->setSetting('target_type', 'ai_context_item')
      ->setRequired(TRUE);

    $fields['agent_id'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Agent ID'))
      ->setDescription(t('The machine name of the AI agent that used the context.'))
      ->setSetting('max_length', 255)
      ->setRequired(TRUE);

    $fields['target_entity_type'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Target Entity Type'))
      ->setDescription(t('The entity type that was created or modified (e.g., node, media).'))
      ->setSetting('max_length', 128)
      ->setRequired(FALSE);

    $fields['target_entity_id'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Target Entity ID'))
      ->setDescription(t('The ID of the entity that was created or modified.'))
      ->setRequired(FALSE);

    $fields['runner_id'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Runner ID'))
      ->setDescription(t('Unique identifier for the agent execution run.'))
      ->setSetting('max_length', 128)
      ->setRequired(TRUE);

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('The time that the usage was last recorded.'));

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'))
      ->setDescription(t('The time that the usage was first recorded.'));

    $fields['tools_used'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Tools Used'))
      ->setDescription(t('JSON array of tool plugin IDs used during the agent run.'))
      ->setRequired(FALSE);

    $fields['routes'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Routes'))
      ->setDescription(t('JSON array of routes where the context was used.'))
      ->setRequired(FALSE);

    return $fields;
  }

  /**
   * Gets the context item ID.
   *
   * @return int|null
   *   The context item ID or NULL.
   */
  public function getContextItemId(): ?int {
    $value = $this->get('context_item_id')->target_id;
    return $value !== NULL ? (int) $value : NULL;
  }

  /**
   * Sets the context item ID.
   *
   * @param int $context_item_id
   *   The context item ID.
   *
   * @return $this
   */
  public function setContextItemId(int $context_item_id): self {
    $this->set('context_item_id', $context_item_id);
    return $this;
  }

  /**
   * Gets the agent ID.
   *
   * @return string
   *   The agent machine name.
   */
  public function getAgentId(): string {
    return (string) $this->get('agent_id')->value;
  }

  /**
   * Sets the agent ID.
   *
   * @param string $agent_id
   *   The agent machine name.
   *
   * @return $this
   */
  public function setAgentId(string $agent_id): self {
    $this->set('agent_id', $agent_id);
    return $this;
  }

  /**
   * Gets the target entity type.
   *
   * @return string|null
   *   The target entity type or NULL.
   */
  public function getTargetEntityType(): ?string {
    $value = $this->get('target_entity_type')->value;
    return $value !== NULL && $value !== '' ? (string) $value : NULL;
  }

  /**
   * Sets the target entity type.
   *
   * @param string|null $entity_type
   *   The target entity type.
   *
   * @return $this
   */
  public function setTargetEntityType(?string $entity_type): self {
    $this->set('target_entity_type', $entity_type);
    return $this;
  }

  /**
   * Gets the target entity ID.
   *
   * @return int|null
   *   The target entity ID or NULL.
   */
  public function getTargetEntityId(): ?int {
    $value = $this->get('target_entity_id')->value;
    return $value !== NULL ? (int) $value : NULL;
  }

  /**
   * Sets the target entity ID.
   *
   * @param int|null $entity_id
   *   The target entity ID.
   *
   * @return $this
   */
  public function setTargetEntityId(?int $entity_id): self {
    $this->set('target_entity_id', $entity_id);
    return $this;
  }

  /**
   * Gets the runner ID.
   *
   * @return string
   *   The runner ID.
   */
  public function getRunnerId(): string {
    return (string) $this->get('runner_id')->value;
  }

  /**
   * Sets the runner ID.
   *
   * @param string $runner_id
   *   The runner ID.
   *
   * @return $this
   */
  public function setRunnerId(string $runner_id): self {
    $this->set('runner_id', $runner_id);
    return $this;
  }

  /**
   * Gets the tools used.
   *
   * @return array
   *   Array of tool plugin IDs.
   */
  public function getToolsUsed(): array {
    $value = $this->get('tools_used')->value;
    if (empty($value)) {
      return [];
    }
    $decoded = json_decode($value, TRUE);
    return is_array($decoded) ? $decoded : [];
  }

  /**
   * Sets the tools used.
   *
   * @param array $tools
   *   Array of tool plugin IDs.
   *
   * @return $this
   */
  public function setToolsUsed(array $tools): self {
    $this->set('tools_used', json_encode(array_values(array_unique($tools))));
    return $this;
  }

  /**
   * Adds a tool to the tools used list.
   *
   * @param string $tool_id
   *   The tool plugin ID.
   *
   * @return $this
   */
  public function addToolUsed(string $tool_id): self {
    $tools = $this->getToolsUsed();
    if (!in_array($tool_id, $tools, TRUE)) {
      $tools[] = $tool_id;
      $this->setToolsUsed($tools);
    }
    return $this;
  }

  /**
   * Gets the routes.
   *
   * @return array
   *   Array of route paths.
   */
  public function getRoutes(): array {
    $value = $this->get('routes')->value;
    if (empty($value)) {
      return [];
    }
    $decoded = json_decode($value, TRUE);
    return is_array($decoded) ? $decoded : [];
  }

  /**
   * Sets the routes.
   *
   * @param array $routes
   *   Array of route paths.
   *
   * @return $this
   */
  public function setRoutes(array $routes): self {
    $this->set('routes', json_encode(array_values(array_unique($routes))));
    return $this;
  }

  /**
   * Adds a route to the routes list.
   *
   * @param string $route
   *   The route path.
   *
   * @return $this
   */
  public function addRoute(string $route): self {
    $routes = $this->getRoutes();
    if (!in_array($route, $routes, TRUE)) {
      $routes[] = $route;
      $this->setRoutes($routes);
    }
    return $this;
  }

}
