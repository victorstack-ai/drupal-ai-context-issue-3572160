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
      '#markup' => '<p>' . $this->t('Configure AI context items for each agent to provide additional information to agents at runtime.') . '</p>',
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
      $this->t('Context Summary'),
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
              'id' => [
                '#markup' => '<div class="description">' . $agent->id() . '</div>',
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
      ];

      $rows[] = $row;
    }

    $form['agents'] = [
      '#type' => 'table',
      '#header' => $header,
      '#rows' => $rows,
      '#empty' => $this->t('No AI Agents found. You need to create AI Agents before configuring their context items.'),
    ];

    // Don't show submit button since this is just a listing.
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // No submission needed for overview form.
  }

}
