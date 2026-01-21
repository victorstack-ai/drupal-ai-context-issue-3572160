<?php

declare(strict_types=1);

namespace Drupal\ai_context\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configure AI Agent context settings.
 */
final class AiContextAgentForm extends ConfigFormBase {

  /**
   * Constructs an AiContextAgentForm object.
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
    return 'ai_context_agent_form';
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

    // Sort context items by inclusion status and then alphabetically.
    // Order: 1. Global (published), 2. Always include, 3. Include when relevant,
    // 4. Not included, 5. Unpublished (global first).
    uasort($context_rows, function ($a, $b) {
      $context_a = $a['context'];
      $context_b = $b['context'];
      $is_published_a = $context_a->isPublished();
      $is_published_b = $context_b->isPublished();
      $is_global_a = $context_a->isGlobal();
      $is_global_b = $context_b->isGlobal();
      $inclusion_a = $a['inclusion_type'];
      $inclusion_b = $b['inclusion_type'];

      // Determine sort priority (lower = higher priority).
      $priority_a = $this->getInclusionSortPriority($is_published_a, $is_global_a, $inclusion_a);
      $priority_b = $this->getInclusionSortPriority($is_published_b, $is_global_b, $inclusion_b);

      if ($priority_a !== $priority_b) {
        return $priority_a - $priority_b;
      }

      // Same priority, sort alphabetically by label.
      return strnatcasecmp((string) $context_a->label(), (string) $context_b->label());
    });

    // Build form with standard Drupal classes.
    $agent_label = $agent->label();
    $agent_description = $agent->get('description') ?? $this->t('No agent description provided.');

    $form['agent_info'] = [
      '#type' => 'item',
      '#markup' => '<div class="description"><strong>' . $agent_label . '</strong></div><div>' . $agent_description . '</div>',
    ];

    $form['help'] = [
      '#type' => 'item',
      '#title' => $this->t('Context item inclusion rules'),
      '#markup' => '<ul>'
        . '<li>' . $this->t('<strong>Global:</strong> The context item is marked as global and is always included for all agents. This cannot be changed here.') . '</li>'
        . '<li>' . $this->t('<strong>Always include:</strong> The context item will always be provided to the agent, regardless of the task.') . '</li>'
        . '<li>' . $this->t('<strong>Include when relevant:</strong> The context item will be provided when it matches the current task or user request.') . '</li>'
        . '<li>' . $this->t('<strong>Not included:</strong> The context item will not be provided to this agent.') . '</li>'
        . '<li>' . $this->t('<strong>Unpublished:</strong> The context item is not published and cannot be included. Publish it first to enable selection.') . '</li>'
        . '</ul>',
    ];

    // Build context items table.
    $form['context_items_table'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Context Item'),
        $this->t('Description'),
        $this->t('Target'),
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
      $is_global = $context->isGlobal();
      $is_published = $context->isPublished();

      // Context item name column: link to the context item edit form.
      $label = $context->label();
      if (!$is_published) {
        $label .= ' ' . $this->t('(unpublished)');
      }
      $form['context_items_table'][$context_id]['context'] = [
        '#type' => 'item',
        '#markup' => Link::fromTextAndUrl(
          $label,
          Url::fromRoute('entity.ai_context_item.edit_form', ['ai_context_item' => $context_id])
        )->toString(),
      ];

      // Description column.
      $form['context_items_table'][$context_id]['description'] = [
        '#type' => 'item',
        '#markup' => Markup::create($context->getDescriptionMarkup()),
      ];

      // Target column: show Global, target entities, or em-dash.
      $form['context_items_table'][$context_id]['target'] = [
        '#type' => 'item',
        '#markup' => Markup::create($context->getTargetMarkup()),
      ];

      // Tags column.
      $tags_markup = '—';
      if (!empty($tag_terms)) {
        $tag_labels = [];
        foreach ($tag_terms as $term) {
          $tag_link = Link::fromTextAndUrl($term->label(), $term->toUrl())->toString();
          $tag_labels[] = '<div class="ai-context-tag">' . $tag_link . '</div>';
        }
        $tags_markup = '<div class="ai-context-tags">' . implode('', $tag_labels) . '</div>';
      }
      $form['context_items_table'][$context_id]['tags'] = [
        '#type' => 'item',
        '#markup' => Markup::create($tags_markup),
      ];

      // Inclusion type dropdown - disabled for global and unpublished items.
      if (!$is_published) {
        $form['context_items_table'][$context_id]['inclusion'] = [
          '#type' => 'select',
          '#options' => [
            'unpublished' => $this->t('Unpublished'),
          ],
          '#default_value' => 'unpublished',
          '#disabled' => TRUE,
          '#attributes' => ['class' => ['context-inclusion-select', 'context-inclusion-unpublished']],
        ];
      }
      elseif ($is_global) {
        $form['context_items_table'][$context_id]['inclusion'] = [
          '#type' => 'select',
          '#options' => [
            'global' => $this->t('Global (always included)'),
          ],
          '#default_value' => 'global',
          '#disabled' => TRUE,
          '#attributes' => ['class' => ['context-inclusion-select', 'context-inclusion-global']],
        ];
      }
      else {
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
    }

    // Store agent ID for form submission.
    $form['agent_id'] = [
      '#type' => 'value',
      '#value' => $ai_agent,
    ];

    // Add custom styling.
    $form['#attached']['library'][] = 'ai_context/admin';

    $form = parent::buildForm($form, $form_state);

    // Add Cancel button after the submit button.
    $form['actions']['cancel'] = [
      '#type' => 'submit',
      '#value' => $this->t('Cancel'),
      '#submit' => ['::cancelSubmit'],
      '#limit_validation_errors' => [],
      '#weight' => 10,
    ];

    return $form;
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

      // Skip global and unpublished items - they're handled separately.
      if ($inclusion_type === 'global' || $inclusion_type === 'unpublished') {
        continue;
      }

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

    // Redirect back to the agents list.
    $form_state->setRedirect('ai_context.context_agents');
  }

  /**
   * Submit handler for the cancel button.
   */
  public function cancelSubmit(array &$form, FormStateInterface $form_state): void {
    $form_state->setRedirect('ai_context.context_agents');
  }

  /**
   * Gets the sort priority for a context item based on its inclusion status.
   *
   * @param bool $is_published
   *   Whether the item is published.
   * @param bool $is_global
   *   Whether the item is global.
   * @param string $inclusion_type
   *   The inclusion type ('always', 'relevance', 'none').
   *
   * @return int
   *   Sort priority (lower = higher priority).
   */
  protected function getInclusionSortPriority(bool $is_published, bool $is_global, string $inclusion_type): int {
    // Unpublished items go last.
    if (!$is_published) {
      // Unpublished global items before unpublished non-global.
      return $is_global ? 50 : 51;
    }

    // Published items sorted by inclusion type.
    if ($is_global) {
      return 10;
    }

    return match ($inclusion_type) {
      'always' => 20,
      'relevance' => 30,
      default => 40, // 'none'
    };
  }

}
