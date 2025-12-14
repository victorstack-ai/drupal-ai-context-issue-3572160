<?php

declare(strict_types=1);

namespace Drupal\ai_context\Controller;

use Drupal\ai_context\Entity\AiContextItem;
use Drupal\Component\Utility\Xss;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Link;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Returns responses for AI Context Item routes.
 */
final class AiContextItemController extends ControllerBase {

  /**
   * The date formatter service.
   *
   * @var \Drupal\Core\Datetime\DateFormatterInterface
   */
  protected $dateFormatter;

  /**
   * The renderer service.
   *
   * @var \Drupal\Core\Render\RendererInterface
   */
  protected $renderer;

  /**
   * The entity repository service.
   *
   * @var \Drupal\Core\Entity\EntityRepositoryInterface
   */
  protected $entityRepository;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The request stack.
   *
   * @var \Symfony\Component\HttpFoundation\RequestStack
   */
  protected $requestStack;

  /**
   * Constructs an AiContextItemController object.
   *
   * @param \Drupal\Core\Datetime\DateFormatterInterface $date_formatter
   *   The date formatter service.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   The renderer service.
   * @param \Drupal\Core\Entity\EntityRepositoryInterface $entity_repository
   *   The entity repository service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Symfony\Component\HttpFoundation\RequestStack $request_stack
   *   The request stack.
   */
  public function __construct(DateFormatterInterface $date_formatter, RendererInterface $renderer, EntityRepositoryInterface $entity_repository, EntityTypeManagerInterface $entity_type_manager, RequestStack $request_stack) {
    $this->dateFormatter = $date_formatter;
    $this->renderer = $renderer;
    $this->entityRepository = $entity_repository;
    $this->entityTypeManager = $entity_type_manager;
    $this->requestStack = $request_stack;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('date.formatter'),
      $container->get('renderer'),
      $container->get('entity.repository'),
      $container->get('entity_type.manager'),
      $container->get('request_stack')
    );
  }

  /**
   * Displays an AI Context Item revision.
   *
   * @param \Drupal\ai_context\Entity\AiContextItem $ai_context_item_revision
   *   The AI Context Item revision.
   *
   * @return array
   *   An array suitable for \Drupal\Core\Render\RendererInterface::render().
   */
  public function revisionShow(AiContextItem $ai_context_item_revision): array {
    $view_builder = $this->entityTypeManager->getViewBuilder('ai_context_item');
    $build = $view_builder->view($ai_context_item_revision);
    return $build;
  }

  /**
   * Page title callback for an AI Context Item revision.
   *
   * @param \Drupal\ai_context\Entity\AiContextItem $ai_context_item_revision
   *   The AI Context Item revision.
   *
   * @return string
   *   The page title.
   */
  public function revisionPageTitle(AiContextItem $ai_context_item_revision): string {
    return $this->t('Revision of %title from %date', [
      '%title' => $ai_context_item_revision->label(),
      '%date' => $this->dateFormatter->format($ai_context_item_revision->getRevisionCreationTime()),
    ]);
  }

  /**
   * Generates an overview table of older revisions of an AI Context Item.
   *
   * @param \Drupal\ai_context\Entity\AiContextItem $ai_context_item
   *   An AI Context Item object.
   *
   * @return array
   *   An array as expected by \Drupal\Core\Render\RendererInterface::render().
   */
  public function revisionOverview(AiContextItem $ai_context_item): array {
    $ai_context_item = $this->entityRepository->getActive('ai_context_item', $ai_context_item->id());
    $langcode = $ai_context_item->language()->getId();
    $storage = $this->entityTypeManager->getStorage('ai_context_item');

    $build['#title'] = $this->t('Revisions for %title', ['%title' => $ai_context_item->label()]);
    $header = [$this->t('Revision'), $this->t('Operations')];

    $rows = [];
    $current_revision_displayed = FALSE;

    foreach ($this->getRevisionIds($ai_context_item, $storage) as $vid) {
      /** @var \Drupal\ai_context\Entity\AiContextItem $revision */
      $revision = $storage->loadRevision($vid);
      // Only show revisions that are affected by the language that is being
      // displayed.
      if ($revision->hasTranslation($langcode) && $revision->getTranslation($langcode)->isRevisionTranslationAffected()) {
        $username = [
          '#theme' => 'username',
          '#account' => $revision->getRevisionUser(),
        ];

        // Use revision link to link to revisions that are not active.
        $date = $this->dateFormatter->format($revision->revision_timestamp->value, 'short');

        // We treat also the latest translation-affecting revision as current
        // revision, if it was the default revision, as its values for the
        // current language will be the same of the current default revision in
        // this case.
        $is_current_revision = $revision->isDefaultRevision() || (!$current_revision_displayed && $revision->wasDefaultRevision());
        if (!$is_current_revision) {
          $link = Link::fromTextAndUrl($date, Url::fromRoute('entity.ai_context_item.revision', [
            'ai_context_item' => $ai_context_item->id(),
            'ai_context_item_revision' => $vid,
          ]))->toString();
        }
        else {
          $link = $ai_context_item->toLink($date)->toString();
          $current_revision_displayed = TRUE;
        }

        $row = [];
        $column = [
          'data' => [
            '#type' => 'inline_template',
            '#template' => '{% trans %}{{ date }} by {{ username }}{% endtrans %}{% if message %}<p class="revision-log">{{ message }}</p>{% endif %}',
            '#context' => [
              'date' => $link,
              'username' => $username,
              'message' => ['#markup' => $revision->revision_log->value ?? '', '#allowed_tags' => Xss::getHtmlTagList()],
            ],
          ],
        ];
        // @todo Simplify once https://www.drupal.org/node/2334319 lands.
        $this->renderer->addCacheableDependency($column['data'], $username);
        $row[] = $column;

        if ($is_current_revision) {
          $row[] = [
            'data' => [
              '#prefix' => '<em>',
              '#markup' => $this->t('Current revision'),
              '#suffix' => '</em>',
            ],
          ];

          $rows[] = [
            'data' => $row,
            'class' => ['revision-current'],
          ];
        }
        else {
          $links = [];
          if ($revision->access('revert revision')) {
            $links['revert'] = [
              'title' => $vid < $ai_context_item->getRevisionId() ? $this->t('Revert') : $this->t('Set as current revision'),
              'url' => Url::fromRoute('entity.ai_context_item.revision_revert_confirm', [
                'ai_context_item' => $ai_context_item->id(),
                'ai_context_item_revision' => $vid,
              ]),
            ];
          }

          if ($revision->access('delete revision')) {
            $links['delete'] = [
              'title' => $this->t('Delete'),
              'url' => Url::fromRoute('entity.ai_context_item.revision_delete_confirm', [
                'ai_context_item' => $ai_context_item->id(),
                'ai_context_item_revision' => $vid,
              ]),
            ];
          }

          $row[] = [
            'data' => [
              '#type' => 'operations',
              '#links' => $links,
            ],
          ];

          $rows[] = $row;
        }
      }
    }

    $build['ai_context_item_revisions_table'] = [
      '#theme' => 'table',
      '#rows' => $rows,
      '#header' => $header,
      '#attributes' => ['class' => ['ai-context-item-revision-table']],
    ];

    $build['pager'] = ['#type' => 'pager'];

    return $build;
  }

  /**
   * Gets a list of AI Context Item revision IDs for a specific item.
   *
   * @param \Drupal\ai_context\Entity\AiContextItem $ai_context_item
   *   The AI Context Item entity.
   * @param \Drupal\Core\Entity\EntityStorageInterface $storage
   *   The AI Context Item storage handler.
   *
   * @return int[]
   *   AI Context Item revision IDs (in descending order).
   */
  protected function getRevisionIds(AiContextItem $ai_context_item, EntityStorageInterface $storage): array {
    $result = $storage->getQuery()
      ->accessCheck(TRUE)
      ->allRevisions()
      ->condition($ai_context_item->getEntityType()->getKey('id'), $ai_context_item->id())
      ->sort($ai_context_item->getEntityType()->getKey('revision'), 'DESC')
      ->pager(50)
      ->execute();
    return array_keys($result);
  }

}

