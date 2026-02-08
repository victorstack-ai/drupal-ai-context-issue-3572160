<?php

declare(strict_types=1);

namespace Drupal\ai_context\Form;

use Drupal\ai_context\Entity\AiContextItemType;
use Drupal\ai_context\Service\AiContextEntityTargetResolver;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Component\Datetime\TimeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Add/Edit form for AI Context Item content entities.
 */
final class AiContextItemForm extends ContentEntityForm {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The date formatter service.
   *
   * @var \Drupal\Core\Datetime\DateFormatterInterface
   */
  protected $dateFormatter;

  /**
   * The current user.
   *
   * @var \Drupal\Core\Session\AccountInterface
   */
  protected $currentUser;

  /**
   * The config factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * The entity target resolver.
   *
   * @var \Drupal\ai_context\Service\AiContextEntityTargetResolver
   */
  protected $entityTargetResolver;

  /**
   * Constructs an AiContextItemForm object.
   *
   * @param \Drupal\Core\Entity\EntityRepositoryInterface $entity_repository
   *   The entity repository.
   * @param \Drupal\Core\Entity\EntityTypeBundleInfoInterface $entity_type_bundle_info
   *   The entity type bundle service.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $date_formatter
   *   The date formatter service.
   * @param \Drupal\Core\Session\AccountInterface $current_user
   *   The current user.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\ai_context\Service\AiContextEntityTargetResolver $entity_target_resolver
   *   The entity target resolver.
   */
  public function __construct(EntityRepositoryInterface $entity_repository, EntityTypeBundleInfoInterface $entity_type_bundle_info, TimeInterface $time, EntityTypeManagerInterface $entity_type_manager, DateFormatterInterface $date_formatter, AccountInterface $current_user, ConfigFactoryInterface $config_factory, AiContextEntityTargetResolver $entity_target_resolver) {
    parent::__construct($entity_repository, $entity_type_bundle_info, $time);
    $this->entityTypeManager = $entity_type_manager;
    $this->dateFormatter = $date_formatter;
    $this->currentUser = $current_user;
    $this->configFactory = $config_factory;
    $this->entityTargetResolver = $entity_target_resolver;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('entity.repository'),
      $container->get('entity_type.bundle.info'),
      $container->get('datetime.time'),
      $container->get('entity_type.manager'),
      $container->get('date.formatter'),
      $container->get('current_user'),
      $container->get('config.factory'),
      $container->get('ai_context.entity_target_resolver')
    );
  }

  /**
   * Gets the bundle entity for this AI Context Item.
   *
   * @return \Drupal\ai_context\Entity\AiContextItemType|null
   *   The bundle entity, or NULL if not found.
   */
  protected function getBundleEntity(): ?AiContextItemType {
    $bundle = $this->entity->bundle();
    return $this->entityTypeManager->getStorage('ai_context_item_type')->load($bundle);
  }

  /**
   * {@inheritdoc}
   */
  protected function getNewRevisionDefault(): bool {
    // Get default from bundle entity (like nodes do).
    $type = $this->getBundleEntity();
    return $type ? $type->shouldCreateNewRevision() : TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);

    /** @var \Drupal\ai_context\Entity\AiContextItem $entity */
    $entity = $this->entity;

    // Sidebar setup.
    $form['advanced']['#attributes']['class'][] = 'entity-meta';

    $form['meta'] = [
      '#type' => 'details',
      '#group' => 'advanced',
      '#weight' => -10,
      '#title' => $this->t('Status'),
      '#attributes' => ['class' => ['entity-meta__header']],
      '#tree' => TRUE,
      '#access' => $this->currentUser->hasPermission('administer ai context'),
    ];
    // Show moderation state if available, otherwise fall back to published status.
    $moderation_state_label = NULL;
    if (\Drupal::moduleHandler()->moduleExists('content_moderation') && !$entity->isNew()) {
      $moderation_info = \Drupal::service('content_moderation.moderation_information');
      if ($moderation_info->isModeratedEntity($entity)) {
        $state = $entity->get('moderation_state')->value;
        if ($state) {
          $workflow = $moderation_info->getWorkflowForEntity($entity);
          if ($workflow && $workflow->getTypePlugin()->hasState($state)) {
            $moderation_state_label = $workflow->getTypePlugin()->getState($state)->label();
          }
        }
      }
    }
    $form['meta']['published'] = [
      '#type' => 'item',
      '#markup' => $moderation_state_label ?? ($entity->isPublished() ? $this->t('Published') : $this->t('Not published')),
      '#access' => !$entity->isNew(),
      '#wrapper_attributes' => ['class' => ['entity-meta__title']],
    ];
    $form['meta']['changed'] = [
      '#type' => 'item',
      '#title' => $this->t('Last saved'),
      '#markup' => !$entity->isNew() ? $this->dateFormatter->format($entity->getChangedTime(), 'short') : $this->t('Not saved yet'),
      '#wrapper_attributes' => ['class' => ['entity-meta__last-saved']],
    ];
    $form['meta']['created'] = [
      '#type' => 'item',
      '#title' => $this->t('Created'),
      '#markup' => !$entity->isNew() && $entity->getCreatedTime() ? $this->dateFormatter->format($entity->getCreatedTime(), 'short') : $this->t('Not created yet'),
      '#access' => !$entity->isNew(),
      '#wrapper_attributes' => ['class' => ['entity-meta__created']],
    ];
    $form['meta']['author'] = [
      '#type' => 'item',
      '#title' => $this->t('Author'),
      '#markup' => $entity->getOwner()?->getAccountName(),
      '#wrapper_attributes' => ['class' => ['entity-meta__author']],
    ];

    // Authoring information.
    $form['author'] = [
      '#type' => 'details',
      '#title' => $this->t('Authoring information'),
      '#group' => 'advanced',
      '#attributes' => [
        'class' => ['ai-context-item-form-author'],
      ],
      '#weight' => 90,
      '#optional' => TRUE,
    ];

    // Move uid field to author section.
    if (isset($form['uid'])) {
      $form['uid']['#group'] = 'author';
      // Hide uid field from users who don't have admin permission.
      // It will be automatically set to the current user for new entities.
      if (!$this->currentUser->hasPermission('administer ai context')) {
        $form['uid']['#access'] = FALSE;
        // Ensure uid is set to current user for new entities.
        if ($this->entity->isNew() && isset($form['uid']['widget'][0]['target_id']) && $form['uid']['widget'][0]['target_id']['#default_value'] === NULL) {
          $form['uid']['widget'][0]['target_id']['#default_value'] = $this->currentUser->id();
        }
      }
    }

    // Move created field to author section.
    if (isset($form['created'])) {
      $form['created']['#group'] = 'author';
    }

    // Adjust form display.
    $form['label']['widget'][0]['value']['#required'] = TRUE;

    // Handle description field.
    if (isset($form['description']['widget'][0])) {
      // Force plain_text format and hide selector.
      // @todo this should go away when switching to markdown editor
      if (isset($form['description']['widget'][0]['format'])) {
        $form['description']['widget'][0]['format']['#value'] = 'plain_text';
        $form['description']['widget'][0]['format']['#default_value'] = 'plain_text';
        if (isset($form['description']['widget'][0]['format']['#options'])) {
          $format_label = $form['description']['widget'][0]['format']['#options']['plain_text'] ?? 'Plain text';
          $form['description']['widget'][0]['format']['#options'] = ['plain_text' => $format_label];
        }
        $form['description']['widget'][0]['format']['#access'] = FALSE;
      }
      // Use after_build to ensure format is set after widget processing.
      $form['description']['widget'][0]['#after_build'][] = [static::class, 'afterBuildForcePlainText'];
    }

    // Handle purpose field.
    if (isset($form['purpose']['widget'][0])) {
      $form['purpose']['widget'][0]['value']['#title'] = $this->t('Purpose');
      $form['purpose']['widget'][0]['value']['#description'] = $this->t("Explain what context item is for, so AI knows when to use it.");
      // Force plain_text format and hide selector.
      // @todo this should go away when switching to markdown editor
      if (isset($form['purpose']['widget'][0]['format'])) {
        $form['purpose']['widget'][0]['format']['#value'] = 'plain_text';
        $form['purpose']['widget'][0]['format']['#default_value'] = 'plain_text';
        if (isset($form['purpose']['widget'][0]['format']['#options'])) {
          $format_label = $form['purpose']['widget'][0]['format']['#options']['plain_text'] ?? 'Plain text';
          $form['purpose']['widget'][0]['format']['#options'] = ['plain_text' => $format_label];
        }
        $form['purpose']['widget'][0]['format']['#access'] = FALSE;
      }
      // Use after_build to ensure format is set after widget processing.
      $form['purpose']['widget'][0]['#after_build'][] = [static::class, 'afterBuildForcePlainText'];
    }
    
    // Handle content field.
    if (isset($form['content']['widget'][0])) {
      $form['content']['widget'][0]['value']['#title'] = $this->t('Content (Markdown allowed)');
      // Force plain_text format and hide selector.
      // @todo this should go away when switching to markdown editor
      if (isset($form['content']['widget'][0]['format'])) {
        $form['content']['widget'][0]['format']['#value'] = 'plain_text';
        $form['content']['widget'][0]['format']['#default_value'] = 'plain_text';
        if (isset($form['content']['widget'][0]['format']['#options'])) {
          $format_label = $form['content']['widget'][0]['format']['#options']['plain_text'] ?? 'Plain text';
          $form['content']['widget'][0]['format']['#options'] = ['plain_text' => $format_label];
        }
        $form['content']['widget'][0]['format']['#access'] = FALSE;
      }
      // Use after_build to ensure format is set after widget processing.
      $form['content']['widget'][0]['#after_build'][] = [static::class, 'afterBuildForcePlainText'];
    }

    $form['tags']['widget']['#required'] = TRUE;

    // Entity targeting section.
    // Hidden when "Global context" is checked since global items apply everywhere.
    $form['entity_target'] = [
      '#type' => 'details',
      '#title' => $this->t('Target Entities'),
      '#open' => !$entity->get('target_entities')->isEmpty(),
      '#weight' => 15,
      '#states' => [
        'visible' => [
          ':input[name="is_global[value]"]' => ['checked' => FALSE],
        ],
      ],
    ];

    // Move the target_entities field into the entity target section.
    // Note: The allowed entity types are filtered via hook_field_widget_single_element_form_alter()
    // in ai_context.module because the widget is already built at this point.
    if (isset($form['target_entities'])) {
      $form['target_entities']['#group'] = 'entity_target';
    }

    // Get publishing defaults from bundle entity (like nodes do).
    $type = $this->getBundleEntity();
    $default_status = $type ? $type->getDefaultStatus() : TRUE;
    $new_revision = $type ? $type->shouldCreateNewRevision() : TRUE;

    if (isset($form['status'])) {
      // Set default for new entities based on bundle settings.
      if ($this->entity->isNew()) {
        // Handle different widget structures.
        if (isset($form['status']['widget']['value'])) {
          $form['status']['widget']['value']['#default_value'] = $default_status;
        }
        elseif (isset($form['status']['widget'][0]['value'])) {
          $form['status']['widget'][0]['value']['#default_value'] = $default_status;
        }
      }
    }

    // Set moderation_state default based on bundle's default_status setting.
    // Content moderation uses its own dropdown ("Save as") which defaults to the
    // workflow's default_moderation_state. We override this for new entities to
    // respect the bundle's "Publish by default" setting.
    if ($this->entity->isNew() && isset($form['moderation_state']['widget'][0]['state'])) {
      // Map default_status to moderation state: TRUE = 'published', FALSE = 'draft'.
      $default_moderation_state = $default_status ? 'published' : 'draft';
      $form['moderation_state']['widget'][0]['state']['#default_value'] = $default_moderation_state;
    }

    // Handle revision checkbox - it's added by ContentEntityForm::addRevisionableFormFields().
    // We need to modify it after parent::form() calls that method.
    if (isset($form['revision'])) {
      // Override default value from bundle settings.
      if ($new_revision) {
        $form['revision']['#default_value'] = TRUE;
        // Disable the checkbox if revision is required by bundle.
        // This ensures revisions are always created when the default is set.
        $form['revision']['#disabled'] = TRUE;
        $form['revision']['#description'] = $this->t('Revisions are required for this type.');
      }
      // Make revision checkbox visible for new entities if we have defaults.
      if ($this->entity->isNew() && $new_revision) {
        $form['revision']['#access'] = TRUE;
      }
    }

    // Ensure revision_information section is visible and open when we have
    // moderation state or revision fields.
    if (isset($form['revision_information'])) {
      $has_moderation = isset($form['moderation_state']);
      $has_revision = isset($form['revision']) && !empty($form['revision']['#access']);
      if ($has_moderation || $has_revision) {
        $form['revision_information']['#access'] = TRUE;
        $form['revision_information']['#open'] = TRUE;
      }
    }

    // Support for Gin theme.
    $active_theme = \Drupal::theme()->getActiveTheme();
    if ($active_theme && ($active_theme->getName() === 'gin' || array_key_exists('gin', $active_theme->getBaseThemeExtensions()))) {
      $form['#gin_content_form'] = TRUE;
    }

    // Add warning about global limit if approaching/at limit.
    $maxGlobalItems = (int) ($this->configFactory->get('ai_context.settings')->get('max_global_items') ?? 3);
    $currentGlobalCount = $this->countGlobalItems();
    $entityIsGlobal = !$entity->isNew() && $entity->isGlobal();

    // Show warnings based on current count.
    if ($currentGlobalCount >= $maxGlobalItems) {
      if ($entityIsGlobal) {
        // This item is already global and we're at/over the limit.
        $form['is_global']['widget']['value']['#description'] = $this->t('⚠️ Global item limit reached (%count/%max).', [
          '%count' => $currentGlobalCount,
          '%max' => $maxGlobalItems,
        ]);
      }
      else {
        // This item is not global but limit is reached.
        $form['is_global']['widget']['value']['#description'] = $this->t('⚠️ Global item limit reached (%count/%max). Marking this item as global will exceed the limit, and only the first %max global items will be included.', [
          '%count' => $currentGlobalCount,
          '%max' => $maxGlobalItems,
        ]);
      }
    }
    elseif ($currentGlobalCount >= $maxGlobalItems - 1) {
      $form['is_global']['widget']['value']['#description'] = $this->t('Global item limit almost reached (%count/%max).', [
        '%count' => $currentGlobalCount,
        '%max' => $maxGlobalItems,
      ]);
    }

    return $form;
  }

  /**
   * Counts the current number of global context items.
   *
   * @return int
   *   The count of published global context items.
   */
  protected function countGlobalItems(): int {
    $query = $this->entityTypeManager->getStorage('ai_context_item')->getQuery()
      ->accessCheck(TRUE)
      ->condition('status', 1)
      ->condition('is_global', 1);
    return (int) $query->count()->execute();
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    // Prevent self-referencing parent.
    /** @var \Drupal\ai_context\Entity\AiContextItem $entity */
    $entity = $this->entity;
    if (!$entity->isNew()) {
      $parent_value = $form_state->getValue(['parent', 0, 'target_id']);
      if ($parent_value && (string) $parent_value === (string) $entity->id()) {
        $form_state->setErrorByName('parent', $this->t('A context item cannot be its own parent.'));
      }
    }

    // Check if marking as global would exceed the limit.
    $isGlobal = $form_state->getValue(['is_global', 'value']);
    if (!$isGlobal) {
      return;
    }

    $maxGlobalItems = (int) ($this->configFactory->get('ai_context.settings')->get('max_global_items') ?? 3);
    $currentGlobalCount = $this->countGlobalItems();
    $entityIsGlobal = !$entity->isNew() && $entity->isGlobal();

    // Adjust count if current entity is already global.
    $effectiveCount = $entityIsGlobal ? $currentGlobalCount - 1 : $currentGlobalCount;

    if ($effectiveCount >= $maxGlobalItems) {
      $this->messenger()->addWarning($this->t('The global context limit (%max items) has been reached. Only the first %max global items will be included in context selection.', [
        '%max' => $maxGlobalItems,
      ]));
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function actions(array $form, FormStateInterface $form_state) {
    $actions = parent::actions($form, $form_state);

    // Add cancel button as a submit button that redirects (matches save button styling).
    $actions['cancel'] = [
      '#type' => 'submit',
      '#value' => $this->t('Cancel'),
      '#submit' => ['::cancelSubmit'],
      '#limit_validation_errors' => [],
      '#weight' => 10,
    ];

    return $actions;
  }

  /**
   * Submit handler for the cancel button.
   */
  public function cancelSubmit(array &$form, FormStateInterface $form_state): void {
    $form_state->setRedirect('entity.ai_context_item.collection');
  }

  /**
   * After build callback to force plain_text format and remove editor.
   *
   * @todo this should go away when switching to markdown editor
   * Note that Drupal CMS was making it very hard not to default to their
   * Content text format for text_textarea fields. This is a temporary
   * workaround after several attempts and back and forth with Cursor.
   * There still might be a much cleaner way to do this, but this is temporary
   * so not spending more time on this for now.
   *
   * @param array $element
   *   The form element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array
   *   The modified form element.
   */
  public static function afterBuildForcePlainText(array $element, FormStateInterface $form_state): array {
    // Ensure format is plain_text.
    if (isset($element['format'])) {
      $element['format']['#value'] = 'plain_text';
      $element['format']['#default_value'] = 'plain_text';
      $element['format']['#access'] = FALSE;
      if (isset($element['format']['#options'])) {
        $format_label = $element['format']['#options']['plain_text'] ?? 'Plain text';
        $element['format']['#options'] = ['plain_text' => $format_label];
      }
    }

    // Remove editor libraries from value element.
    if (isset($element['value']['#attached']['library'])) {
      $libraries = $element['value']['#attached']['library'];
      $filtered = [];
      foreach ($libraries as $key => $library) {
        $library_string = is_string($library) ? $library : (is_array($library) && isset($library[0]) ? $library[0] : '');
        if ($library_string && (strpos($library_string, 'ckeditor5') === FALSE && strpos($library_string, 'editor') === FALSE)) {
          $filtered[$key] = $library;
        }
      }
      $element['value']['#attached']['library'] = $filtered;
      if (empty($element['value']['#attached']['library'])) {
        unset($element['value']['#attached']['library']);
      }
    }

    // Remove drupalSettings that might contain editor configuration.
    if (isset($element['value']['#attached']['drupalSettings'])) {
      unset($element['value']['#attached']['drupalSettings']);
    }

    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // Ensure fields use plain_text format.
    // @todo this should go away when switching to markdown editor
    $purpose_value = $form_state->getValue(['purpose', 0, 'value']);
    if ($purpose_value !== NULL) {
      $form_state->setValue(['purpose', 0, 'format'], 'plain_text');
    }
    $description_value = $form_state->getValue(['description', 0, 'value']);
    if ($description_value !== NULL) {
      $form_state->setValue(['description', 0, 'format'], 'plain_text');
    }
    $content_value = $form_state->getValue(['content', 0, 'value']);
    if ($content_value !== NULL) {
      $form_state->setValue(['content', 0, 'format'], 'plain_text');
    }
    parent::submitForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function buildEntity(array $form, FormStateInterface $form_state) {
    /** @var \Drupal\ai_context\Entity\AiContextItem $entity */
    $entity = parent::buildEntity($form, $form_state);

    // If revision checkbox is disabled (because it's required by bundle), the form
    // value won't be submitted. Check bundle settings and force revision if needed.
    if ($this->showRevisionUi() && $form_state->isValueEmpty('revision') && !$entity->isNew()) {
      $type = $this->getBundleEntity();
      if ($type && $type->shouldCreateNewRevision()) {
        $entity->setNewRevision();
        if ($entity instanceof \Drupal\Core\Entity\RevisionLogInterface) {
          $entity->setRevisionUserId($this->currentUser()->id());
          $entity->setRevisionCreationTime($this->time->getRequestTime());
        }
      }
    }

    return $entity;
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): void {
    $entity = $this->entity;

    // Ensure uid is set for new entities if not already set.
    if ($entity->isNew() && $entity->get('uid')->isEmpty()) {
      $entity->setOwnerId(\Drupal::currentUser()->id());
    }

    $status = $entity->save();

    $this->messenger()->addStatus($this->t('The AI Context Item %label has been %action.', [
      '%label' => $entity->label(),
      '%action' => $status === SAVED_NEW ? $this->t('created') : $this->t('updated'),
    ]));

    $form_state->setRedirect('entity.ai_context_item.collection');
  }

}

