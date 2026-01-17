<?php

declare(strict_types=1);

namespace Drupal\ai_context\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\dynamic_entity_reference\Plugin\Field\FieldType\DynamicEntityReferenceItem;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Service to resolve and manage entity for target matching.
 *
 * This service provides methods to:
 * - Detect the current entity from routes or request attributes
 * - Set entity programmatically
 * - Get configured allowed entity types for targeting
 */
class AiContextEntityTargetResolver {

  /**
   * Request attribute key for entity type.
   */
  const ATTR_ENTITY_TYPE = 'ai_context_entity_type';

  /**
   * Request attribute key for entity ID.
   */
  const ATTR_ENTITY_ID = 'ai_context_entity_id';

  /**
   * Constructs an AiContextEntityTargetResolver object.
   *
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The route match service.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    protected readonly RouteMatchInterface $routeMatch,
    protected readonly RequestStack $requestStack,
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Gets the current entity from various sources.
   *
   * Sources checked in order:
   * 1. Request attributes (set by Canvas AI or other modules)
   * 2. Route parameters (any entity)
   *
   * This returns the current entity without any filtering. Other code
   * (like AiContextSelector::matchesTargetEntity()) handles whether
   * context items actually apply to the current entity.
   *
   * @return array{entity_type: string, entity_id: int|string}|null
   *   The current entity with 'entity_type' and 'entity_id' keys,
   *   or NULL if not in an entity.
   */
  public function getCurrentEntity(): ?array {
    $request = $this->requestStack->getCurrentRequest();

    // 1. Check request attributes first (allows programmatic override).
    if ($request) {
      $entityType = $request->attributes->get(self::ATTR_ENTITY_TYPE);
      $entityId = $request->attributes->get(self::ATTR_ENTITY_ID);
      if ($entityType && $entityId) {
        return [
          'entity_type' => $entityType,
          'entity_id' => $entityId,
        ];
      }
    }

    // 2. Check route parameters for any entity.
    foreach ($this->routeMatch->getParameters()->all() as $value) {
      if ($value instanceof EntityInterface) {
        return [
          'entity_type' => $value->getEntityTypeId(),
          'entity_id' => $value->id(),
        ];
      }
    }

    // 3. Check request body for entity context (e.g., Canvas AI AJAX requests).
    if ($request) {
      $entityType = NULL;
      $entityId = NULL;

      // Check POST data first.
      if ($request->request->has('entity_type') && $request->request->has('entity_id')) {
        $entityType = $request->request->get('entity_type');
        $entityId = $request->request->get('entity_id');
      }

      // Check JSON body if not found in POST data.
      if (!$entityType || !$entityId) {
        $content = $request->getContent();
        if ($content) {
          $data = json_decode($content, TRUE);
          if (is_array($data) && !empty($data['entity_type']) && !empty($data['entity_id'])) {
            $entityType = $data['entity_type'];
            $entityId = $data['entity_id'];
          }
        }
      }

      if ($entityType && $entityId) {
        return [
          'entity_type' => $entityType,
          'entity_id' => $entityId,
        ];
      }
    }

    return NULL;
  }

  /**
   * Sets the current entity for target matching.
   *
   * This allows modules like Canvas AI to explicitly set the entity
   * when the data cannot be determined from the route.
   *
   * @param string $entityType
   *   The entity type ID (e.g., 'node', 'canvas_page').
   * @param int|string $entityId
   *   The entity ID.
   */
  public function setCurrentEntity(string $entityType, int|string $entityId): void {
    $request = $this->requestStack->getCurrentRequest();
    if ($request) {
      $request->attributes->set(self::ATTR_ENTITY_TYPE, $entityType);
      $request->attributes->set(self::ATTR_ENTITY_ID, $entityId);
    }
  }

  /**
   * Clears the current entity.
   */
  public function clearCurrentEntity(): void {
    $request = $this->requestStack->getCurrentRequest();
    if ($request) {
      $request->attributes->remove(self::ATTR_ENTITY_TYPE);
      $request->attributes->remove(self::ATTR_ENTITY_ID);
    }
  }

  /**
   * Gets the allowed entity types for targeting.
   *
   * @return string[]
   *   Array of entity type IDs that can be used for targeting.
   */
  public function getAllowedEntityTypes(): array {
    $config = $this->configFactory->get('ai_context.settings');
    $types = $config->get('target_entity_types');

    return array_values(array_filter($types));
  }

  /**
   * Gets the allowed entity types as options for form select.
   *
   * @return array
   *   Array of entity type ID => label pairs.
   */
  public function getAllowedEntityTypeOptions(): array {
    $options = [];
    foreach ($this->getAllowedEntityTypes() as $entityTypeId) {
      $definition = $this->entityTypeManager->getDefinition($entityTypeId, FALSE);
      if ($definition) {
        $options[$entityTypeId] = $definition->getLabel();
      }
    }
    return $options;
  }

  /**
   * Gets all content entity types as options for configuration.
   *
   * Uses DER's getTargetTypes() to ensure consistency with what DER can
   * actually reference (content entity types with integer IDs).
   *
   * @return array
   *   Array of entity type ID => label pairs for all content entity types.
   */
  public function getAvailableEntityTypeOptions(): array {
    // Use DER's method with default settings to get all referenceable types.
    $derTypes = DynamicEntityReferenceItem::getTargetTypes(
      DynamicEntityReferenceItem::defaultStorageSettings()
    );

    $options = [];
    foreach ($derTypes as $entityTypeId) {
      // Exclude ai_context_item - we don't want to target context items.
      if ($entityTypeId === 'ai_context_item') {
        continue;
      }
      $definition = $this->entityTypeManager->getDefinition($entityTypeId, FALSE);
      if ($definition) {
        $options[$entityTypeId] = $definition->getLabel();
      }
    }
    asort($options);
    return $options;
  }

}
