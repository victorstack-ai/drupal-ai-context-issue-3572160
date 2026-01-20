<?php

declare(strict_types=1);

namespace Drupal\ai_context\Form;

use Drupal\ai\AiProviderPluginManager;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\ai_context\Service\AiContextEntityTargetResolver;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\RouteBuilderInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configure AI Context settings.
 */
final class AiContextSettingsForm extends ConfigFormBase {

  /**
   * Constructs an AiContextSettingsForm object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typedConfigManager
   *   The typed config manager.
   * @param \Drupal\ai\AiProviderPluginManager $aiProvider
   *   The AI provider plugin manager.
   * @param \Drupal\Core\Routing\RouteBuilderInterface $routeBuilder
   *   The route builder.
   * @param \Drupal\Core\Cache\CacheBackendInterface $menuCache
   *   The menu cache backend.
   * @param \Drupal\ai_context\Service\AiContextEntityTargetResolver $entityTargetResolver
   *   The entity target resolver.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typedConfigManager,
    protected AiProviderPluginManager $aiProvider,
    protected RouteBuilderInterface $routeBuilder,
    protected CacheBackendInterface $menuCache,
    protected AiContextEntityTargetResolver $entityTargetResolver,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($config_factory, $typedConfigManager);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('ai.provider'),
      $container->get('router.builder'),
      $container->get('cache.menu'),
      $container->get('ai_context.entity_target_resolver'),
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ai_context_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['ai_context.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('ai_context.settings');

    $form['show_overview_page'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show overview page'),
      '#default_value' => $config->get('show_overview_page') ?? TRUE,
      '#description' => $this->t('When enabled, the overview page is the default.'),
    ];

    // Context injection fieldset.
    $form['context_injection'] = [
      '#type' => 'details',
      '#title' => $this->t('Context injection'),
      '#open' => TRUE,
    ];

    $form['context_injection']['strategy'] = [
      '#type' => 'select',
      '#title' => $this->t('Selection strategy'),
      '#options' => [
        'keyword' => $this->t('Keyword (default)'),
        'llm' => $this->t('LLM-assisted (requires provider/model)'),
      ],
      '#default_value' => $config->get('strategy') ?? 'keyword',
      '#description' => $this->t('Determines how context items are selected for your agents.<br>LLM-assisted is preferred for smarter selection and better results.'),
    ];

    // Build provider/model options for the 'chat' operation.
    // This is broadly supported and sufficient for LLM-assisted routing.
    $options = $this->aiProvider->getSimpleProviderModelOptions('chat', TRUE, TRUE, []);
    $selected_combo = '';
    $saved_provider = (string) ($config->get('provider_id') ?? '');
    $saved_model = (string) ($config->get('model_id') ?? '');
    if ($saved_provider && $saved_model) {
      $candidate = $saved_provider . '__' . $saved_model;
      if (isset($options[$candidate])) {
        $selected_combo = $candidate;
      }
    }
    $form['context_injection']['provider_model'] = [
      '#type' => 'select',
      '#title' => $this->t('Preferred Provider/Model (LLM)'),
      '#options' => $options,
      '#default_value' => $selected_combo,
      '#states' => [
        'visible' => [
          ':input[name="strategy"]' => ['value' => 'llm'],
        ],
      ],
      '#description' => $this->t('Select the AI provider and model to use for LLM-assisted context selection.<br><a href="https://project.pages.drupalcode.org/ai/2.0.x/providers/matris/" target="_blank">Learn more about AI providers</a>.'),
    ];

    $form['context_injection']['max_global_items'] = [
      '#type' => 'number',
      '#title' => $this->t('Max global context items'),
      '#default_value' => $config->get('max_global_items') ?? 3,
      '#min' => 0,
      '#max' => 10,
      '#description' => $this->t('Maximum number of global context items to include in agent prompts.<br>Global items are always included and count toward the max context items limit.'),
    ];

    $form['context_injection']['max_context_items'] = [
      '#type' => 'number',
      '#title' => $this->t('Max context items to inject'),
      '#default_value' => $config->get('max_context_items') ?? 5,
      '#min' => 1,
      '#max' => 10,
      '#description' => $this->t('Maximum number of context items to include in agent prompts.'),
    ];

    $form['context_injection']['max_tokens'] = [
      '#type' => 'number',
      '#title' => $this->t('Token budget for injection'),
      '#default_value' => $config->get('max_tokens') ?? 1200,
      '#min' => 100,
      '#description' => $this->t('Estimated tokens reserved for context appended to agent prompts.'),
    ];

    // Entity targeting configuration.
    $form['entity_targeting'] = [
      '#type' => 'details',
      '#title' => $this->t('Entity targeting'),
      '#open' => TRUE,
    ];

    $form['entity_targeting']['target_entity_types'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Allowed entity types for targeting'),
      '#description' => $this->t('Select which entity types can be used to target context items.<br>When a context item targets an entity, it only applies when an agent is working with that entity.'),
      '#options' => $this->entityTargetResolver->getAvailableEntityTypeOptions(),
      '#default_value' => $config->get('target_entity_types') ?? ['node', 'taxonomy_term', 'canvas_page', 'media'],
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    // Require provider/model when LLM-assisted strategy is selected.
    $strategy = (string) $form_state->getValue('strategy');
    if ($strategy === 'llm') {
      $provider_model = (string) $form_state->getValue('provider_model');
      if (empty($provider_model)) {
        $form_state->setErrorByName('provider_model', $this->t('A provider/model is required when using the LLM-assisted selection strategy.'));
      }
    }

    // Check if any entity types are being removed that have context items targeting them.
    $currentTypes = $this->config('ai_context.settings')->get('target_entity_types') ?? [];
    $newTypes = array_values(array_filter($form_state->getValue('target_entity_types') ?? []));
    $removedTypes = array_diff($currentTypes, $newTypes);

    if (empty($removedTypes)) {
      return;
    }

    // Get entity type labels for the error message.
    $entityTypeLabels = $this->entityTargetResolver->getAvailableEntityTypeOptions();

    // Check each removed type for context items that target it.
    $storage = $this->entityTypeManager->getStorage('ai_context_item');
    $blockedTypes = [];

    foreach ($removedTypes as $entityType) {
      $query = $storage->getQuery()
        ->condition('target_entities.target_type', $entityType)
        ->accessCheck(FALSE)
        ->count();
      $count = $query->execute();

      if ($count > 0) {
        $label = $entityTypeLabels[$entityType] ?? $entityType;
        $blockedTypes[] = $this->formatPlural($count, '@label (1 context item)', '@label (@count context items)', [
          '@label' => $label,
          '@count' => $count,
        ]);
      }
    }

    if (!empty($blockedTypes)) {
      $form_state->setErrorByName('target_entity_types', $this->t('Cannot remove the following entity types because they are being used as targets in context items: @types. Please update or remove those targets first.', [
        '@types' => implode(', ', $blockedTypes),
      ]));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $config = $this->configFactory->getEditable('ai_context.settings');
    $old_show_overview = (bool) $config->get('show_overview_page');
    $new_show_overview = (bool) $form_state->getValue('show_overview_page');

    $strategy = (string) $form_state->getValue('strategy');
    $provider_id = '';
    $model_id = '';
    if ($strategy === 'llm') {
      $combo = (string) $form_state->getValue('provider_model');
      if ($combo) {
        $parts = explode('__', $combo);
        if (count($parts) === 2) {
          $provider_id = $parts[0];
          $model_id = $parts[1];
        }
      }
    }

    // Filter out unchecked entity types.
    $target_entity_types = array_values(array_filter($form_state->getValue('target_entity_types')));

    $config
      ->set('show_overview_page', $new_show_overview)
      ->set('strategy', $strategy)
      ->set('max_context_items', (int) $form_state->getValue('max_context_items'))
      ->set('max_global_items', (int) $form_state->getValue('max_global_items'))
      ->set('max_tokens', (int) $form_state->getValue('max_tokens'))
      ->set('provider_id', $provider_id)
      ->set('model_id', $model_id)
      ->set('target_entity_types', $target_entity_types)
      ->save();

    // Clear local tasks cache when overview setting changes.
    if ($old_show_overview !== $new_show_overview) {
      $this->menuCache->invalidateAll();
      $this->routeBuilder->rebuild();
    }

    parent::submitForm($form, $form_state);
  }

}
