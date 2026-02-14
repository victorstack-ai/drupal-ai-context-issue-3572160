<?php

declare(strict_types=1);

namespace Drupal\ai_context\Entity;

use Drupal\Component\Utility\Unicode;
use Drupal\Core\Entity\EditorialContentEntityBase;
use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\ai_context\Scope\AiContextScopeItemInterface;
use Drupal\user\EntityOwnerInterface;
use Drupal\user\EntityOwnerTrait;

/**
 * Defines the AI Context Item content entity.
 *
 * @ContentEntityType(
 *   id = "ai_context_item",
 *   label = @Translation("AI Context Item"),
 *   label_collection = @Translation("AI Context Items"),
 *   label_singular = @Translation("AI Context Item"),
 *   label_plural = @Translation("AI Context Items"),
 *   handlers = {
 *     "list_builder" = "Drupal\ai_context\AiContextItemListBuilder",
 *     "view_builder" = "Drupal\Core\Entity\EntityViewBuilder",
 *     "views_data" = "Drupal\views\EntityViewsData",
 *     "form" = {
 *       "add" = "Drupal\ai_context\Form\AiContextItemForm",
 *       "edit" = "Drupal\ai_context\Form\AiContextItemForm",
 *       "delete" = "Drupal\Core\Entity\ContentEntityDeleteForm"
 *     },
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\AdminHtmlRouteProvider",
 *       "revision" = "Drupal\diff\Routing\DiffRouteProvider",
 *     },
 *     "access" = "Drupal\ai_context\Entity\AiContextItemAccessControlHandler",
 *   },
 *   base_table = "ai_context_item",
 *   revision_table = "ai_context_item_revision",
 *   admin_permission = "administer ai context",
 *   entity_keys = {
 *     "id" = "id",
 *     "revision" = "revision_id",
 *     "langcode" = "langcode",
 *     "label" = "label",
 *     "uuid" = "uuid",
 *     "uid" = "uid",
 *     "owner" = "uid",
 *     "status" = "status",
 *     "published" = "status",
 *     "bundle" = "type",
 *   },
 *   revision_metadata_keys = {
 *     "revision_user" = "revision_uid",
 *     "revision_created" = "revision_timestamp",
 *     "revision_log_message" = "revision_log",
 *   },
 *   links = {
 *     "collection" = "/admin/ai/context/items",
 *     "add-form" = "/admin/ai/context/items/add",
 *     "canonical" = "/admin/ai/context/items/{ai_context_item}",
 *     "edit-form" = "/admin/ai/context/items/{ai_context_item}/edit",
 *     "delete-form" = "/admin/ai/context/items/{ai_context_item}/delete",
 *     "version-history" = "/admin/ai/context/items/{ai_context_item}/revisions",
 *     "revision" = "/admin/ai/context/items/{ai_context_item}/revisions/{ai_context_item_revision}/view",
 *     "revisions-diff" = "/admin/ai/context/items/{ai_context_item}/revisions/view/{left_revision}/{right_revision}/{filter}",
 *   },
 *   bundle_entity_type = "ai_context_item_type",
 *   bundle_label = @Translation("AI Context Item Type"),
 *   show_revision_ui = TRUE,
 * )
 */
final class AiContextItem extends EditorialContentEntityBase implements EntityOwnerInterface, AiContextScopeItemInterface {
  use EntityOwnerTrait;
  use StringTranslationTrait;

  /**
   * {@inheritdoc}
   */
  public function preSave(EntityStorageInterface $storage) {
    parent::preSave($storage);

    // If no revision author has been set explicitly, make the entity owner the
    // revision author.
    if (!$this->getRevisionUser()) {
      $this->setRevisionUserId($this->getOwnerId());
    }
  }

  /**
   * {@inheritdoc}
   */
  public function preSaveRevision(EntityStorageInterface $storage, \stdClass $record) {
    parent::preSaveRevision($storage, $record);

    if (!$this->isNewRevision() && $this->getOriginal() && (!isset($record->revision_log) || $record->revision_log === '')) {
      // If we are updating an existing entity without adding a new revision, we
      // need to make sure $entity->revision_log is reset whenever it is empty.
      // Therefore, this code allows us to avoid clobbering an existing log
      // entry with an empty one.
      $record->revision_log = $this->getOriginal()->revision_log->value;
    }
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::ownerBaseFieldDefinitions($entity_type);

    // Customize the uid field to match Node's behavior.
    $fields['uid']
      ->setLabel(t('Authored by'))
      ->setDescription(t('The username of the author.'))
      ->setRevisionable(TRUE)
      ->setDisplayOptions('view', [
        'label' => 'hidden',
        'type' => 'author',
        'weight' => 0,
      ])
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => 5,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'size' => '60',
          'placeholder' => '',
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    // Create the label field (ContentEntityBase doesn't automatically create
    // it just because it's in entity_keys).
    $fields['label'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Label'))
      ->setDescription(t('Short label for the context item for admin reference.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255)
      ->setRevisionable(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 0,
      ])
      ->setDisplayOptions('view', [
        'type' => 'string',
        'weight' => 0,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['description'] = BaseFieldDefinition::create('text_long')
      ->setLabel(t('Description'))
      ->setDescription(t("Brief description of the context item for internal admin reference."))
      ->setRequired(TRUE)
      ->setRevisionable(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'text_textarea',
        'weight' => 1,
        'settings' => [
          'rows' => 3,
          'placeholder' => '',
          'allowed_formats' => ['plain_text'],
        ],
      ])
      ->setDisplayOptions('view', [
        'type' => 'text_default',
        'weight' => 1,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE)
      ->setDefaultValue([
        [
          'value' => '',
          'format' => 'plain_text',
        ],
      ]);

    $fields['purpose'] = BaseFieldDefinition::create('text_long')
      ->setLabel(t('Purpose'))
      ->setDescription(t("Explain what the context item is good for, so AI will know when to use it."))
      ->setRequired(TRUE)
      ->setRevisionable(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'text_textarea',
        'weight' => 1,
        'settings' => [
          'rows' => 3,
          'placeholder' => '',
          'allowed_formats' => ['plain_text'],
        ],
      ])
      ->setDisplayOptions('view', [
        'type' => 'text_default',
        'weight' => 1,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE)
      ->setDefaultValue([
        [
          'value' => '',
          'format' => 'plain_text',
        ],
      ]);

    $fields['content'] = BaseFieldDefinition::create('text_long')
      ->setLabel(t('Content'))
      ->setDescription(t('Reusable guidance for agents. Keep concise and actionable. Markdown allowed.'))
      ->setRequired(TRUE)
      ->setRevisionable(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'text_textarea',
        'weight' => 2,
        'settings' => [
          'rows' => 12,
          'placeholder' => '',
          'allowed_formats' => ['plain_text'],
        ],
      ])
      ->setDisplayOptions('view', [
        'type' => 'text_default',
        'weight' => 2,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE)
      ->setDefaultValue([
        [
          'value' => '',
          'format' => 'plain_text',
        ],
      ]);

    // Use Tagify widget if available, otherwise fall back to default autocomplete.
    $tagify_installed = \Drupal::moduleHandler()->moduleExists('tagify');
    $tags_widget = $tagify_installed
      ? [
        'type' => 'tagify_entity_reference_autocomplete_widget',
        'weight' => 3,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'match_limit' => 10,
          'placeholder' => '',
        ],
      ]
      : [
        'type' => 'entity_reference_autocomplete_tags',
        'weight' => 3,
      ];

    $fields['tags'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Tags'))
      ->setDescription(t('Taxonomy tags from the AI Context Tags vocabulary used for keyword matching.'))
      ->setSetting('target_type', 'taxonomy_term')
      ->setSetting('handler_settings', [
        'target_bundles' => ['ai_context_tags'],
      ])
      ->setCardinality(BaseFieldDefinition::CARDINALITY_UNLIMITED)
      ->setRevisionable(TRUE)
      ->setDisplayOptions('form', $tags_widget)
      ->setDisplayOptions('view', [
        'type' => 'entity_reference_label',
        'weight' => 3,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['is_global'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Global context'))
      ->setDescription(t('Always include this context for all agents, regardless of other matching criteria. Use sparingly.'))
      ->setDefaultValue(FALSE)
      ->setRevisionable(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => -5,
        'settings' => [
          'display_label' => TRUE,
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    // Configure the status field from EntityPublishedTrait.
    $status_key = $entity_type->getKey('status');
    if (isset($fields[$status_key])) {
      $fields[$status_key]
        ->setLabel(t('Published'))
        ->setDescription(t('Unpublished context items will not be included when selecting relevant context.'))
        ->setDisplayOptions('form', [
          'type' => 'boolean_checkbox',
          'weight' => 4,
          'settings' => [
            'display_label' => TRUE,
          ],
        ])
        ->setDisplayConfigurable('form', TRUE);
    }

    // Add the changed field required by EntityChangedTrait.
    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('The time that the AI Context Item was last edited.'))
      ->setRevisionable(TRUE)
      ->setTranslatable(TRUE);

    // Entity targeting field - restricts context to specific entities.
    $fields['target_entities'] = BaseFieldDefinition::create('dynamic_entity_reference')
      ->setLabel(t('Target entities'))
      ->setDescription(t('If provided, this context only applies when agents are working with the chosen entities.'))
      ->setCardinality(BaseFieldDefinition::CARDINALITY_UNLIMITED)
      ->setRevisionable(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'dynamic_entity_reference_default',
        'weight' => 15,
      ])
      ->setDisplayOptions('view', [
        'type' => 'dynamic_entity_reference_label',
        'weight' => 15,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    // Parent context item field - enables subcontext hierarchies.
    $fields['parent'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Parent context'))
      ->setDescription(t('Optional parent context item.'))
      ->setSetting('target_type', 'ai_context_item')
      ->setRevisionable(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -4,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'size' => '60',
          'placeholder' => '',
        ],
      ])
      ->setDisplayOptions('view', [
        'type' => 'entity_reference_label',
        'weight' => -4,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'))
      ->setDescription(t('The time that the AI Context Item was created.'))
      ->setRevisionable(TRUE)
      ->setTranslatable(TRUE);

    return $fields;
  }

  /**
   * Gets the purpose.
   *
   * @return string
   *   The purpose.
   */
  public function getPurpose(): string {
    return (string) ($this->get('purpose')->value ?? '');
  }

  /**
   * Gets the description.
   *
   * @return string
   *   The description.
   */
  public function getDescription(): string {
    return (string) ($this->get('description')->value ?? '');
  }

  /**
   * Gets the content.
   *
   * @return string
   *   The content.
   */
  public function getContent(): string {
    return (string) ($this->get('content')->value ?? '');
  }

  /**
   * Gets the created timestamp.
   *
   * @return int
   *   The created timestamp.
   */
  public function getCreatedTime(): int {
    return (int) $this->get('created')->value;
  }

  /**
   * Gets the tag term IDs.
   *
   * @return string[]
   *   Array of term IDs.
   */
  public function getTagIds(): array {
    $tags = [];
    foreach ($this->get('tags') as $tag_item) {
      if ($tag_item->target_id) {
        $tags[] = (string) $tag_item->target_id;
      }
    }
    return $tags;
  }

  /**
   * Checks if this context item is global.
   *
   * @return bool
   *   TRUE if this is a global context item.
   */
  public function isGlobal(): bool {
    return (bool) $this->get('is_global')->value;
  }

  /**
   * Gets the target entities.
   *
   * @return \Drupal\Core\Entity\EntityInterface[]
   *   Array of referenced entities.
   */
  public function getTargetEntities(): array {
    return $this->get('target_entities')->referencedEntities();
  }

  /**
   * Checks if this context item targets specific entities.
   *
   * @return bool
   *   TRUE if this context item has entity target restrictions.
   */
  public function hasTargetEntities(): bool {
    return !$this->get('target_entities')->isEmpty();
  }

  /**
   * Gets the target markup: "Global", target entities, or em-dash.
   *
   * @param bool $includeEntityType
   *   Whether to prefix each entity with its type label (e.g., "Page: Title").
   *   The entity type prefix is not included in the link.
   * @param string $emptyText
   *   The text to display when not global and no target entities.
   *
   * @return string
   *   The formatted markup string.
   */
  public function getTargetMarkup(bool $includeEntityType = TRUE, string $emptyText = '—'): string {
    // Global items.
    if ($this->isGlobal()) {
      return (string) $this->t('Global');
    }

    // No target entities.
    if (!$this->hasTargetEntities()) {
      return $emptyText;
    }

    // Build target entities list.
    $entity_links = [];
    foreach ($this->getTargetEntities() as $entity) {
      $fullLabel = $entity->label() ?: (string) $entity->id();
      $label = Unicode::truncate($fullLabel, 20, TRUE, TRUE);
      $prefix = '';

      // Optionally prefix with entity type label (outside the link).
      if ($includeEntityType) {
        $entityTypeLabel = $entity->getEntityType()->getLabel();
        $prefix = $entityTypeLabel . ': ';
      }

      // Create link if entity has a canonical URL.
      if ($entity->hasLinkTemplate('canonical')) {
        $url = $entity->toUrl();
        $url->setOption('attributes', ['title' => $fullLabel]);
        $entity_links[] = $prefix . Link::fromTextAndUrl($label, $url)->toString();
      }
      else {
        $entity_links[] = $prefix . $label;
      }
    }

    // Wrap in span to preserve whitespace in all rendering contexts.
    return '<span class="ai-context-target">' . implode('<br>', $entity_links) . '</span>';
  }

  /**
   * Gets the description formatted as markup with truncation and hover.
   *
   * @param int $maxLength
   *   Maximum length before truncation.
   * @param string $emptyText
   *   Text to display when description is empty.
   *
   * @return string
   *   The formatted markup string.
   */
  public function getDescriptionMarkup(int $maxLength = 100, string $emptyText = '—'): string {
    $description = $this->getDescription();

    if (empty($description)) {
      return $emptyText ? '<em>' . $this->t($emptyText) . '</em>' : '';
    }

    // Strip HTML tags and normalize whitespace for clean text.
    $fullDescription = strip_tags($description);
    $fullDescription = html_entity_decode($fullDescription, ENT_QUOTES, 'UTF-8');
    $fullDescription = trim(preg_replace('/\s+/', ' ', $fullDescription));

    if (empty($fullDescription)) {
      return $emptyText ? '<em>' . $emptyText . '</em>' : '';
    }

    // Truncate for display.
    $truncated = Unicode::truncate($fullDescription, $maxLength, TRUE, TRUE);
    $escapedTitle = htmlspecialchars($fullDescription, ENT_QUOTES, 'UTF-8');

    return '<span title="' . $escapedTitle . '" class="description-truncate">' . $truncated . '</span>';
  }

  /**
   * Checks if the context item matches the given target entity.
   *
   * @param string|null $entityType
   *   The entity type to match against.
   * @param int|string|null $entityId
   *   The entity ID to match against.
   *
   * @return bool
   *   TRUE if the context item matches the target:
   *   - Untargeted items (no target_entities) always match (return TRUE)
   *   - Targeted items with no entity context provided do not match (return FALSE)
   *   - Targeted items match if any target entity matches the given type/id
   */
  public function matchesTargetEntity(?string $entityType, int|string|null $entityId): bool {
    // Untargeted items always match (global or no restrictions).
    if (!$this->hasTargetEntities()) {
      return TRUE;
    }

    // Targeted items need a valid entity context to match against.
    if (empty($entityType) || empty($entityId)) {
      return FALSE;
    }

    // Check if any target entity matches.
    foreach ($this->get('target_entities') as $item) {
      if ($item->target_type === $entityType && (string) $item->target_id === (string) $entityId) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Gets the parent context item.
   *
   * @return \Drupal\ai_context\Entity\AiContextItem|null
   *   The parent context item, or NULL if this is a top-level item.
   */
  public function getParent(): ?AiContextItem {
    $parent = $this->get('parent')->entity;
    return $parent instanceof AiContextItem ? $parent : NULL;
  }

  /**
   * Checks if this context item has a parent.
   *
   * @return bool
   *   TRUE if this item has a parent context item.
   */
  public function hasParent(): bool {
    return !$this->get('parent')->isEmpty();
  }

  /**
   * Gets the parent context item ID.
   *
   * @return int|null
   *   The parent context item ID, or NULL if this is a top-level item.
   */
  public function getParentId(): ?int {
    $target_id = $this->get('parent')->target_id;
    return $target_id ? (int) $target_id : NULL;
  }

  /**
   * Gets the child context items.
   *
   * @return \Drupal\ai_context\Entity\AiContextItem[]
   *   Array of child context items.
   */
  public function getChildren(): array {
    $storage = \Drupal::entityTypeManager()->getStorage('ai_context_item');
    $ids = $storage->getQuery()
      ->condition('parent', $this->id())
      ->accessCheck(TRUE)
      ->execute();
    return $ids ? $storage->loadMultiple($ids) : [];
  }

  /**
   * Checks if this context item has children.
   *
   * @return bool
   *   TRUE if this item has child context items.
   */
  public function hasChildren(): bool {
    $storage = \Drupal::entityTypeManager()->getStorage('ai_context_item');
    $count = $storage->getQuery()
      ->condition('parent', $this->id())
      ->accessCheck(TRUE)
      ->count()
      ->execute();
    return $count > 0;
  }

}
