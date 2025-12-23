<?php

declare(strict_types=1);

namespace Drupal\ai_context\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBundleBase;

/**
 * Defines the AI Context Item Type configuration entity.
 *
 * This config entity provides bundle support for AI Context Items,
 * which is required for Scheduler integration. Scheduler settings are
 * managed via a dedicated form that the Scheduler module enhances via
 * hook_form_alter().
 *
 * @ConfigEntityType(
 *   id = "ai_context_item_type",
 *   label = @Translation("AI Context Item Type"),
 *   label_collection = @Translation("AI Context Item Types"),
 *   label_singular = @Translation("AI Context Item Type"),
 *   label_plural = @Translation("AI Context Item Types"),
 *   label_count = @PluralTranslation(
 *     singular = "@count AI Context Item Type",
 *     plural = "@count AI Context Item Types",
 *   ),
 *   handlers = {
 *     "form" = {
 *       "edit" = "Drupal\ai_context\Form\AiContextItemTypeForm",
 *     },
 *   },
 *   config_prefix = "ai_context_item_type",
 *   admin_permission = "administer ai context",
 *   bundle_of = "ai_context_item",
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "label",
 *     "uuid" = "uuid"
 *   },
 *   config_export = {
 *     "id",
 *     "label",
 *     "description",
 *     "new_revision",
 *     "default_status"
 *   }
 * )
 */
final class AiContextItemType extends ConfigEntityBundleBase {

  /**
   * The machine name of this AI Context Item Type.
   *
   * @var string
   */
  protected string $id;

  /**
   * The human-readable name of the AI Context Item Type.
   *
   * @var string
   */
  protected string $label;

  /**
   * A brief description of this AI Context Item Type.
   *
   * @var string
   */
  protected string $description = '';

  /**
   * Whether new revisions should be created by default.
   *
   * @var bool
   */
  protected bool $new_revision = TRUE;

  /**
   * Whether new items should be published by default.
   *
   * @var bool
   */
  protected bool $default_status = TRUE;

  /**
   * Gets the description.
   *
   * @return string
   *   The description.
   */
  public function getDescription(): string {
    return $this->description;
  }

  /**
   * Sets the description.
   *
   * @param string $description
   *   The description.
   *
   * @return $this
   */
  public function setDescription(string $description): self {
    $this->description = $description;
    return $this;
  }

  /**
   * Whether new revisions should be created by default.
   *
   * @return bool
   *   TRUE if new revisions should be created by default.
   */
  public function shouldCreateNewRevision(): bool {
    return $this->new_revision;
  }

  /**
   * Sets whether new revisions should be created by default.
   *
   * @param bool $new_revision
   *   TRUE to create new revisions by default.
   *
   * @return $this
   */
  public function setNewRevision(bool $new_revision): self {
    $this->new_revision = $new_revision;
    return $this;
  }

  /**
   * Whether new items should be published by default.
   *
   * @return bool
   *   TRUE if new items should be published by default.
   */
  public function getDefaultStatus(): bool {
    return $this->default_status;
  }

  /**
   * Sets whether new items should be published by default.
   *
   * @param bool $default_status
   *   TRUE to publish new items by default.
   *
   * @return $this
   */
  public function setDefaultStatus(bool $default_status): self {
    $this->default_status = $default_status;
    return $this;
  }

}

