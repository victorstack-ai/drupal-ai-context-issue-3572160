<?php

declare(strict_types=1);

namespace Drupal\ai_context\Entity;

use Drupal\Core\Entity\EditorialContentEntityBase;
use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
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
final class AiContextItem extends EditorialContentEntityBase implements EntityOwnerInterface, EntityPublishedInterface {
  use EntityOwnerTrait;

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
      ->setDescription(t('Brief description of the context item for admin reference.'))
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

    return $fields;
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

}
