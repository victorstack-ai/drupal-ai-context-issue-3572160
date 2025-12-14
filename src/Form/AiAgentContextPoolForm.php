<?php

declare(strict_types=1);

namespace Drupal\ai_context\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configure AI Agent context pool settings.
 */
final class AiAgentContextPoolForm extends ConfigFormBase {

  /**
   * Constructs an AiAgentContextPoolForm object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typedConfigManager
   *   The typed config manager.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typedConfigManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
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
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ai_agent_context_pool_form';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['ai_context.agent_pools'];
  }

  /**
   * Gets the title for the form.
   *
   * @param string|null $ai_agent
   *   The AI agent ID.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The form title.
   */
  public function getTitle($ai_agent = NULL): TranslatableMarkup {
    if (!$ai_agent) {
      return $this->t('Configure AI Context Items');
    }

    $agent_storage = $this->entityTypeManager->getStorage('ai_agent');
    $agent = $agent_storage->load($ai_agent);

    if (!$agent) {
      return $this->t('Configure AI Context Items');
    }

    return $this->t('Configure AI Context Items for @agent', [
      '@agent' => $agent->label(),
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, $ai_agent = NULL): array {
    if (!$ai_agent) {
      $this->messenger()->addError($this->t('No agent specified.'));
      return $form;
    }

    // Load the agent entity.
    $agent_storage = $this->entityTypeManager->getStorage('ai_agent');
    $agent = $agent_storage->load($ai_agent);

    if (!$agent) {
      $this->messenger()->addError($this->t('Agent not found.'));
      return $form;
    }

    // Load context items and existing configuration.
    $context_storage = $this->entityTypeManager->getStorage('ai_context_item');
    $context_items = $context_storage->loadMultiple();
    $pools = $this->config('ai_context.agent_pools')->get('agents') ?? [];

    // Find current agent's configuration.
    $current_config = [];
    foreach ($pools as $pool) {
      if ($pool['id'] === $ai_agent) {
        $current_config = $pool;
        break;
      }
    }

    // Prepare context items with their tags for table display.
    $context_rows = [];
    foreach ($context_items as $context) {
      $context_id = $context->id();
      $tag_ids = $context->getTagIds();

      // Get tag terms and labels.
      $tag_terms = [];
      if (!empty($tag_ids)) {
        $terms = $this->entityTypeManager->getStorage('taxonomy_term')->loadMultiple($tag_ids);
        foreach ($terms as $term) {
          $tag_terms[] = $term;
        }
      }

      // Determine current inclusion type.
      $inclusion_type = 'none';
      if (in_array($context_id, $current_config['always_include'] ?? [])) {
        $inclusion_type = 'always';
      }
      elseif (in_array($context_id, $current_config['context_items'] ?? [])) {
        $inclusion_type = 'relevance';
      }

      $context_rows[$context_id] = [
        'context' => $context,
        'tag_terms' => $tag_terms,
        'inclusion_type' => $inclusion_type,
      ];
    }

    // Build form with standard Drupal classes.
    $agent_description = $agent->get('description') ?? '';

    if (!empty($agent_description)) {
      $form['agent_info'] = [
        '#type' => 'item',
        '#markup' => '<div class="description">' . $agent_description . '</div>',
      ];
    }

    $form['help'] = [
      '#type' => 'details',
      '#title' => $this->t('Help'),
      '#open' => FALSE,
      'content' => [
        '#markup' => '<p>' . $this->t('<strong>Not included:</strong> The context will not be provided to this agent.') . '</p>'
        . '<p>' . $this->t('<strong>Include when relevant:</strong> The context will be provided when it matches the current task or user request.') . '</p>'
        . '<p>' . $this->t('<strong>Always include:</strong> The context will always be provided to the agent, regardless of the task.') . '</p>',
      ],
    ];

    // Build context items table.
    $form['context_items_table'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Context Item'),
        $this->t('Description'),
        $this->t('Tags'),
        $this->t('Inclusion'),
      ],
      '#empty' => $this->t('No context items available.'),
    ];

    // Add context item rows to table.
    foreach ($context_rows as $context_id => $row_data) {
      $context = $row_data['context'];
      $tag_terms = $row_data['tag_terms'];
      $inclusion_type = $row_data['inclusion_type'];

      // Context item name column: link to the context item edit form.
      $form['context_items_table'][$context_id]['context'] = [
        '#type' => 'item',
        '#markup' => Link::fromTextAndUrl(
          $context->label(),
          Url::fromRoute('entity.ai_context_item.edit_form', ['ai_context_item' => $context_id])
        )->toString(),
      ];

      // Description column.
      $context_description = $context->getDescription();
      // Strip HTML tags from description.
      $context_description = strip_tags($context_description);
      $form['context_items_table'][$context_id]['description'] = [
        '#type' => 'item',
        '#markup' => !empty($context_description) ? '<span class="description">' . $context_description . '</span>' : '<em>' . $this->t('No description') . '</em>',
      ];

      // Tags column with commas.
      $tags_markup = '';
      if (!empty($tag_terms)) {
        $tag_labels = [];
        foreach ($tag_terms as $term) {
          $tag_labels[] = '<span class="description">' . $term->label() . '</span>';
        }
        $tags_markup = implode(', ', $tag_labels);
      }
      $form['context_items_table'][$context_id]['tags'] = [
        '#type' => 'item',
        '#markup' => $tags_markup ?: '<em>' . $this->t('No tags') . '</em>',
      ];

      // Inclusion type dropdown.
      $form['context_items_table'][$context_id]['inclusion'] = [
        '#type' => 'select',
        '#options' => [
          'none' => $this->t('Not included'),
          'relevance' => $this->t('Include when relevant'),
          'always' => $this->t('Always include'),
        ],
        '#default_value' => $inclusion_type,
        '#attributes' => ['class' => ['context-inclusion-select']],
      ];
    }

    // Store agent ID for form submission.
    $form['agent_id'] = [
      '#type' => 'value',
      '#value' => $ai_agent,
    ];

    // Add custom styling.
    $form['#attached']['library'][] = 'ai_context/admin';

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $agent_id = $form_state->getValue('agent_id');
    $pools = $this->config('ai_context.agent_pools')->get('agents') ?? [];

    // Collect context items from table select values.
    $context_items_table = $form_state->getValue('context_items_table');
    $all_context_items = [];
    $all_always_include = [];

    foreach ($context_items_table as $context_id => $row_values) {
      $inclusion_type = $row_values['inclusion'];

      switch ($inclusion_type) {
        case 'relevance':
          $all_context_items[] = $context_id;
          break;

        case 'always':
          $all_always_include[] = $context_id;
          break;

        // 'none' case - do nothing, context item won't be included
      }
    }

    // Update or add the agent's configuration.
    $found = FALSE;
    foreach ($pools as &$pool) {
      if ($pool['id'] === $agent_id) {
        $pool['context_items'] = array_values($all_context_items);
        $pool['always_include'] = array_values($all_always_include);
        $found = TRUE;
        break;
      }
    }

    // If not found, add new configuration.
    if (!$found) {
      $pools[] = [
        'id' => $agent_id,
        'context_items' => array_values($all_context_items),
        'always_include' => array_values($all_always_include),
      ];
    }

    $this->configFactory->getEditable('ai_context.agent_pools')
      ->set('agents', $pools)
      ->save();

    $this->messenger()->addStatus($this->t('Context configuration saved for @agent.', [
      '@agent' => $agent_id,
    ]));

    // Redirect back to the pools list.
    $form_state->setRedirect('ai_context.pools');
  }

}
