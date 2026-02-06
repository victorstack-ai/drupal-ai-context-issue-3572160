<?php

declare(strict_types=1);

namespace Drupal\ai_context\Controller;

use Drupal\ai_context\Entity\AiContextUsage;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a single-record view for AI Context usage records.
 */
final class AiContextUsageRecordController extends ControllerBase {

  /**
   * Constructs an AiContextUsageRecordController object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManagerService
   *   The entity type manager.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManagerService,
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('date.formatter'),
    );
  }

  /**
   * Title callback for a usage record.
   */
  public function title(AiContextUsage $ai_context_usage): string {
    return (string) $this->t('Usage record @id', [
      '@id' => $ai_context_usage->id(),
    ]);
  }

  /**
   * Builds the single-record view.
   */
  public function view(AiContextUsage $ai_context_usage): array {
    $build = [
      '#type' => 'container',
    ];

    $build['actions'] = [
      '#type' => 'actions',
    ];

    $build['actions']['back'] = Link::fromTextAndUrl(
      $this->t('Back to Usage'),
      Url::fromRoute('view.ai_context_usage.page_usage')
    )->toRenderable();

    $context_item = $ai_context_usage->get('context_item_id')->entity;
    $context_item_renderable = $context_item instanceof EntityInterface
      ? $context_item->toLink()->toRenderable()
      : ['#markup' => '-'];

    $agent_id = $ai_context_usage->getAgentId();
    $agent_link = Link::fromTextAndUrl(
      $agent_id,
      Url::fromRoute('ai_context.context_agent_edit', ['ai_agent' => $agent_id])
    )->toRenderable();

    $target_entity_type = $ai_context_usage->getTargetEntityType();
    $target_entity_id = $ai_context_usage->getTargetEntityId();
    $target_entity = $this->loadTargetEntity($target_entity_type, $target_entity_id);
    $target_entity_renderable = $this->buildTargetEntityRenderable(
      $target_entity,
      $target_entity_type,
      $target_entity_id
    );

    $tools_used = $ai_context_usage->getToolsUsed();
    $routes = $ai_context_usage->getRoutes();

    $runner_id_renderable = [
      '#type' => 'inline_template',
      '#template' => '<code>{{ runner_id }}</code>',
      '#context' => [
        'runner_id' => $ai_context_usage->getRunnerId(),
      ],
    ];

    $build['summary'] = [
      '#type' => 'table',
      '#header' => [$this->t('Field'), $this->t('Value')],
      '#rows' => [
        [$this->t('Context item'), ['data' => $context_item_renderable]],
        [$this->t('Agent'), ['data' => $agent_link]],
        [$this->t('Target entity'), ['data' => $target_entity_renderable]],
        [$this->t('Runner ID'), ['data' => $runner_id_renderable]],
        [$this->t('Last used'), $this->formatTimestamp((int) $ai_context_usage->getChangedTime())],
        [$this->t('Created'), $this->formatTimestamp((int) ($ai_context_usage->get('created')->value ?? 0))],
      ],
      '#attributes' => [
        'class' => ['ai-context-usage-record'],
      ],
    ];

    $build['tools_used'] = [
      '#type' => 'details',
      '#title' => $this->t('Tools used'),
      '#open' => TRUE,
      'items' => $this->buildItemList($tools_used),
    ];

    $build['routes'] = [
      '#type' => 'details',
      '#title' => $this->t('Routes'),
      '#open' => TRUE,
      'items' => $this->buildItemList($routes),
    ];

    if ($context_item instanceof EntityInterface) {
      $build['context_item'] = [
        '#type' => 'details',
        '#title' => $this->t('Context item content (current)'),
        '#open' => TRUE,
        'content' => $this->entityTypeManagerService
          ->getViewBuilder($context_item->getEntityTypeId())
          ->view($context_item),
      ];
    }

    return $build;
  }

  /**
   * Loads the target entity if the type and ID are available.
   */
  private function loadTargetEntity(?string $entity_type, ?int $entity_id): ?EntityInterface {
    if ($entity_type === NULL || $entity_id === NULL) {
      return NULL;
    }

    try {
      $storage = $this->entityTypeManagerService->getStorage($entity_type);
      $entity = $storage->load($entity_id);
    }
    catch (\Exception) {
      return NULL;
    }

    return $entity instanceof EntityInterface ? $entity : NULL;
  }

  /**
   * Builds the target entity field render array.
   */
  private function buildTargetEntityRenderable(?EntityInterface $entity, ?string $entity_type, ?int $entity_id): array {
    if ($entity_type === NULL || $entity_id === NULL) {
      return ['#markup' => '-'];
    }

    if ($entity === NULL) {
      return ['#markup' => $this->t('@type:@id', ['@type' => $entity_type, '@id' => $entity_id])];
    }

    if (!$entity->access('view')) {
      return ['#markup' => $this->t('@type:@id', ['@type' => $entity_type, '@id' => $entity_id])];
    }

    $fallback_label = "{$entity_type}:{$entity_id}";
    $label = $entity->label();
    $link_label = $label ? "{$label} ({$fallback_label})" : $fallback_label;

    return $entity->toLink($link_label)->toRenderable();
  }

  /**
   * Builds an item list render array.
   *
   * @param array $items
   *   List items.
   */
  private function buildItemList(array $items): array {
    if (!$items) {
      return [
        '#markup' => '-',
      ];
    }

    return [
      '#theme' => 'item_list',
      '#items' => array_values($items),
    ];
  }

  /**
   * Formats a UNIX timestamp for display.
   */
  private function formatTimestamp(int $timestamp): string {
    if ($timestamp <= 0) {
      return '-';
    }

    return $this->dateFormatter->format($timestamp, 'short');
  }

}
