<?php

declare(strict_types=1);

namespace Drupal\ai_context\Form;

use Drupal\ai_context\Entity\AiContextItem;
use Drupal\Component\Utility\Xss;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\RevisionLogInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Link;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a form for AI Context Item revision overview page.
 */
final class AiContextItemRevisionOverviewForm extends FormBase {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The current user service.
   *
   * @var \Drupal\Core\Session\AccountInterface
   */
  protected $currentUser;

  /**
   * The date service.
   *
   * @var \Drupal\Core\Datetime\DateFormatterInterface
   */
  protected $date;

  /**
   * The renderer service.
   *
   * @var \Drupal\Core\Render\RendererInterface
   */
  protected $renderer;

  /**
   * The language manager.
   *
   * @var \Drupal\Core\Language\LanguageManagerInterface
   */
  protected $languageManager;

  /**
   * Constructs a AiContextItemRevisionOverviewForm object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\Core\Session\AccountInterface $current_user
   *   The current user.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $date
   *   The date service.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   The renderer service.
   * @param \Drupal\Core\Language\LanguageManagerInterface $language_manager
   *   The language manager.
   */
  public function __construct(
    EntityTypeManagerInterface $entity_type_manager,
    AccountInterface $current_user,
    DateFormatterInterface $date,
    RendererInterface $renderer,
    LanguageManagerInterface $language_manager,
  ) {
    $this->entityTypeManager = $entity_type_manager;
    $this->currentUser = $current_user;
    $this->date = $date;
    $this->renderer = $renderer;
    $this->languageManager = $language_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('current_user'),
      $container->get('date.formatter'),
      $container->get('renderer'),
      $container->get('language_manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ai_context_item_revision_overview_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?AiContextItem $ai_context_item = NULL): array {
    $account = $this->currentUser;
    $langcode = $ai_context_item->language()->getId();
    $langname = $ai_context_item->language()->getName();
    $languages = $ai_context_item->getTranslationLanguages();
    $has_translations = (count($languages) > 1);
    $storage = $this->entityTypeManager->getStorage('ai_context_item');

    // Use a default pager limit of 50 revisions per page.
    $pagerLimit = 50;

    $query = $this->entityTypeManager->getStorage('ai_context_item')->getQuery()
      ->condition($ai_context_item->getEntityType()->getKey('id'), $ai_context_item->id())
      ->pager($pagerLimit)
      ->allRevisions()
      ->sort($ai_context_item->getEntityType()->getKey('revision'), 'DESC')
      ->accessCheck(FALSE)
      ->execute();
    $vids = array_keys($query);

    $revision_count = count($vids);

    $form['#title'] = $has_translations ? $this->t('@langname revisions for %title', [
      '@langname' => $langname,
      '%title' => $ai_context_item->label(),
    ]) : $this->t('Revisions for %title', [
      '%title' => $ai_context_item->label(),
    ]);
    $form['ai_context_item_id'] = [
      '#type' => 'hidden',
      '#value' => $ai_context_item->id(),
    ];

    $table_header = [];
    $table_header['revision'] = $this->t('Revision information');

    $table_header['operations'] = $this->t('Operations');

    $rev_revert_perm = $account->hasPermission('revert all ai context item revisions') ||
      $account->hasPermission('administer ai context');
    $rev_delete_perm = $account->hasPermission('delete all ai context item revisions') ||
      $account->hasPermission('administer ai context');
    $revert_permission = $rev_revert_perm && $ai_context_item->access('update');
    $delete_permission = $rev_delete_perm && $ai_context_item->access('delete');

    // Contains the table listing the revisions.
    $form['ai_context_item_revisions_table'] = [
      '#type' => 'table',
      '#header' => $table_header,
      '#attributes' => ['class' => ['ai-context-item-revisions']],
    ];

    $default_revision = $ai_context_item->getRevisionId();
    // Add rows to the table.
    foreach ($vids as $key => $vid) {
      $previous_revision = NULL;
      if (isset($vids[$key + 1])) {
        $previous_revision = $storage->loadRevision($vids[$key + 1]);
      }
      /** @var \Drupal\Core\Entity\ContentEntityInterface $revision */
      if ($revision = $storage->loadRevision($vid)) {
        if ($revision->hasTranslation($langcode) && $revision->getTranslation($langcode)->isRevisionTranslationAffected()) {
          $username = [
            '#theme' => 'username',
            '#account' => $revision->getRevisionUser(),
          ];
          $revision_date = $this->date->format($revision->getRevisionCreationTime(), 'short');
          // Use revision link to link to revisions that are not active.
          if ($vid != $ai_context_item->getRevisionId()) {
            $link = Link::fromTextAndUrl($revision_date, new Url('entity.ai_context_item.revision', [
              'ai_context_item' => $ai_context_item->id(),
              'ai_context_item_revision' => $vid,
            ]));
          }
          else {
            $link = $ai_context_item->toLink($revision_date);
          }

          if ($vid == $default_revision) {
            $row = [
              'revision' => $this->buildRevision($link, $username, $revision, $previous_revision),
              'operations' => [
                '#prefix' => '<em>',
                '#markup' => $this->t('Current revision'),
                '#suffix' => '</em>',
                '#attributes' => [
                  'class' => ['revision-current'],
                ],
              ],
            ];
            $row['#attributes'] = [
              'class' => ['revision-current'],
            ];
          }
          else {
            $route_params = [
              'ai_context_item' => $ai_context_item->id(),
              'ai_context_item_revision' => $vid,
            ];
            $links = [];
            if ($revert_permission) {
              $links['revert'] = [
                'title' => $vid < $ai_context_item->getRevisionId() ? $this->t('Revert') : $this->t('Set as current revision'),
                'url' => Url::fromRoute('entity.ai_context_item.revision_revert_confirm', [
                  'ai_context_item' => $ai_context_item->id(),
                  'ai_context_item_revision' => $vid,
                ]),
              ];
            }
            if ($delete_permission) {
              $links['delete'] = [
                'title' => $this->t('Delete'),
                'url' => Url::fromRoute('entity.ai_context_item.revision_delete_confirm', $route_params),
              ];
            }

            $row = [
              'revision' => $this->buildRevision($link, $username, $revision, $previous_revision),
              'operations' => [
                '#type' => 'operations',
                '#links' => $links,
              ],
            ];
          }
          // Add the row to the table.
          $form['ai_context_item_revisions_table'][] = $row;
        }
      }
    }

    $form['pager'] = [
      '#type' => 'pager',
    ];
    return $form;
  }

  /**
   * Set and return configuration for revision.
   *
   * @param \Drupal\Core\Link $link
   *   Link attribute.
   * @param array $username
   *   Username render array.
   * @param \Drupal\Core\Entity\ContentEntityInterface $revision
   *   Revision parameter for getRevisionDescription function.
   * @param \Drupal\Core\Entity\ContentEntityInterface|null $previous_revision
   *   (optional) Previous revision for getRevisionDescription function.
   *
   * @return array
   *   Configuration for revision.
   */
  protected function buildRevision(Link $link, array $username, ContentEntityInterface $revision, ?ContentEntityInterface $previous_revision = NULL): array {
    $revision_description = $this->getRevisionDescription($revision);
    return [
      '#type' => 'inline_template',
      '#template' => '{% trans %}{{ date }} by {{ username }}{% endtrans %}{% if message %}<p class="revision-log">{{ message }}</p>{% endif %}',
      '#context' => [
        'date' => $link->toString(),
        // @see https://www.drupal.org/node/3407994
        // Added a suggested method renderInIsolation().
        // @phpstan-ignore-next-line
        'username' => version_compare(\Drupal::VERSION, '10.3', '<') ? $this->renderer->renderPlain($username) : $this->renderer->renderInIsolation($username),
        'message' => !empty($revision_description) ? $this->renderer->renderPlain($revision_description) : '',
      ],
    ];
  }

  /**
   * Gets the revision description (log message).
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $revision
   *   The revision entity.
   *
   * @return array
   *   Render array for the revision description, or empty array if none.
   */
  protected function getRevisionDescription(ContentEntityInterface $revision): array {
    if ($revision instanceof RevisionLogInterface) {
      $revision_log_message = $revision->getRevisionLogMessage();
      if ($revision_log_message !== NULL && $revision_log_message !== '') {
        return [
          '#markup' => Xss::filter($revision_log_message),
          '#allowed_tags' => Xss::getAdminTagList(),
        ];
      }
    }
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // No form submission needed for revision overview.
  }

}

