<?php

declare(strict_types=1);

namespace Drupal\ai_context\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configure AI Context agents.
 */
final class AiContextAgentsForm extends ConfigFormBase {

  /**
   * Constructs an AiContextAgentsForm object.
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
    return 'ai_context_agents_overview_form';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['ai_context.agent_pools'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $agents = $this->entityTypeManager->getStorage('ai_agent')->loadMultiple();
    uasort($agents, function ($a, $b) {
      return strnatcasecmp((string) $a->label(), (string) $b->label());
    });
    $pools = $this->config('ai_context.agent_pools')->get('agents') ?? [];

    // Index pools by agent ID for quick lookup.
    $pools_by_agent = [];
    foreach ($pools as $pool) {
      if (!empty($pool['id'])) {
        $pools_by_agent[$pool['id']] = $pool;
      }
    }

    $form['description'] = [
      '#type' => 'item',
      '#markup' => '<p>' . $this->t('Configure context items for each agent to provide additional guidance during tasks.') . '</p>',
    ];

    $form['search'] = [
      '#type' => 'search',
      '#title' => $this->t('Search agents'),
      '#title_display' => 'invisible',
      '#placeholder' => $this->t('Search agents...'),
      '#attributes' => [
        'id' => 'ai-context-agents-search',
      ],
    ];

    // Count published global context items (applies to all agents).
    $globalCount = (int) $this->entityTypeManager->getStorage('ai_context_item')
      ->getQuery()
      ->accessCheck(TRUE)
      ->condition('status', 1)
      ->condition('is_global', 1)
      ->count()
      ->execute();

    $header = [
      $this->t('Agent'),
      $this->t('Context Inclusion'),
      $this->t('Operations'),
    ];

    $rows = [];
    foreach ($agents as $agent) {
      $agent_id = $agent->id();
      $pool = $pools_by_agent[$agent_id] ?? [];

      // Get context item counts.
      $assigned_context_items = $pool['context_items'] ?? [];
      $always_include = $pool['always_include'] ?? [];
      $assigned_count = count($assigned_context_items);
      $always_count = count($always_include);

      // Build context summary - global first, then always included, then relevant.
      $summary_parts = [];
      if ($globalCount > 0) {
        $summary_parts[] = $this->t('@count global', ['@count' => $globalCount]);
      }
      if ($always_count > 0) {
        $summary_parts[] = $this->t('@count always included', ['@count' => $always_count]);
      }
      if ($assigned_count > 0) {
        $summary_parts[] = $this->t('@count include when relevant', ['@count' => $assigned_count]);
      }

      $summary = !empty($summary_parts) ? implode('<br>', $summary_parts) : $this->t('No context items assigned');

      $agent_description = $agent->get('description') ?? '';

      $row = [
        'data' => [
          'agent' => [
            'data' => [
              '#type' => 'container',
              '#attributes' => ['class' => ['agent-info']],
              'name' => [
                '#markup' => '<strong>' . Link::createFromRoute(
                  $agent->label(),
                  'entity.ai_agent.edit_form',
                  ['ai_agent' => $agent->id()]
                )->toString() . '</strong>',
              ],
              'description' => [
                '#markup' => $this->getAgentDescription($agent),
              ],
            ],
          ],
          'summary' => [
            'data' => [
              '#type' => 'container',
              '#attributes' => [],
              '#markup' => $summary,
            ],
          ],
          'operations' => [
            'data' => Link::createFromRoute(
              $this->t('Configure context items'),
              'ai_context.context_agent_edit',
              ['ai_agent' => $agent_id],
              ['attributes' => ['class' => ['button', 'button--small']]]
            ),
          ],
        ],
        'data-agent-name' => $agent->label(),
        'data-agent-description' => $agent_description,
      ];

      $rows[] = $row;
    }

    $form['agents'] = [
      '#type' => 'table',
      '#header' => $header,
      '#rows' => $rows,
      '#empty' => $this->t('No AI Agents found. You need to create AI Agents before configuring their context items.'),
      '#attributes' => [
        'id' => 'ai-context-agents-table',
      ],
    ];

    $form['#attached']['library'][] = 'ai_context/ai_context';

    // Don't show submit button since this is just a listing.
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // No submission needed for overview form.
  }

  /**
   * Gets a truncated description for an agent.
   *
   * @param \Drupal\ai_agents\AiAgentInterface $agent
   *   The agent entity.
   *
   * @return string
   *   The truncated description markup, or empty string if no description.
   */
  protected function getAgentDescription($agent): string {
    $full_description = $agent->get('description') ?? '';
    if (empty($full_description)) {
      return '<div class="description"><em>' . $this->t('No description available') . '</em></div>';
    }

    // Truncate to ~60 characters without cutting words.
    $display_description = $full_description;
    $is_truncated = FALSE;
    if (mb_strlen($full_description) > 60) {
      $is_truncated = TRUE;
      $truncated = mb_substr($full_description, 0, 60);
      // Find the last space to avoid cutting words.
      $last_space = mb_strrpos($truncated, ' ');
      if ($last_space !== FALSE && $last_space > 20) {
        $display_description = mb_substr($truncated, 0, $last_space) . '…';
      }
      else {
        // No suitable space found, fall back to hard cut.
        $display_description = $truncated . '…';
      }
    }

    // Add title attribute and hover styling only for truncated descriptions.
    if ($is_truncated) {
      $escaped_title = htmlspecialchars($full_description, ENT_QUOTES, 'UTF-8');
      return '<div class="description"><span title="' . $escaped_title . '" class="description-truncate">' . htmlspecialchars($display_description) . '</span></div>';
    }

    return '<div class="description">' . htmlspecialchars($display_description) . '</div>';
  }

}
