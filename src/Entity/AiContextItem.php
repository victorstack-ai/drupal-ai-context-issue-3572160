<?php

declare(strict_types=1);

namespace Drupal\ai_context\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;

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
 *     "form" = {
 *       "add" = "Drupal\ai_context\Form\AiContextItemForm",
 *       "edit" = "Drupal\ai_context\Form\AiContextItemForm",
 *       "delete" = "Drupal\Core\Entity\ContentEntityDeleteForm"
 *     },
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\AdminHtmlRouteProvider",
 *     },
 *     "access" = "Drupal\Core\Entity\EntityAccessControlHandler",
 *   },
 *   base_table = "ai_context_item",
 *   revision_table = "ai_context_item_revision",
 *   admin_permission = "administer ai context",
 *   entity_keys = {
 *     "id" = "id",
 *     "revision" = "revision_id",
 *     "label" = "label",
 *     "uuid" = "uuid",
 *     "status" = "status",
 *   },
 *   links = {
 *     "collection" = "/admin/config/ai/context/items",
 *     "add-form" = "/admin/config/ai/context/items/add",
 *     "canonical" = "/admin/config/ai/context/items/{ai_context_item}",
 *     "edit-form" = "/admin/config/ai/context/items/{ai_context_item}/edit",
 *     "delete-form" = "/admin/config/ai/context/items/{ai_context_item}/delete",
 *   },
 *   bundle_entity_type = NULL,
 *   field_ui_base_route = NULL,
 * )
 */
final class AiContextItem extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public function getBundle(): string {
    return 'ai_context_item';
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    // Create the label field (ContentEntityBase doesn't automatically create
    // it just because it's in entity_keys).
    $fields['label'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Label'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255)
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
      ->setDescription(t('Brief description of this context item\'s purpose. Used for admin reference only.'))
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
      ->setDescription(t('Reusable site-specific guidance. Keep concise and actionable. Markdown allowed.'))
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

    $fields['tags'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Tags'))
      ->setDescription(t('Taxonomy tags from the AI Context Tags vocabulary.'))
      ->setSetting('target_type', 'taxonomy_term')
      ->setSetting('handler_settings', [
        'target_bundles' => ['ai_context_tags'],
      ])
      ->setCardinality(BaseFieldDefinition::CARDINALITY_UNLIMITED)
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete_tags',
        'weight' => 3,
      ])
      ->setDisplayOptions('view', [
        'type' => 'entity_reference_label',
        'weight' => 3,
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

}

