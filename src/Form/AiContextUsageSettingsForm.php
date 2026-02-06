<?php

declare(strict_types=1);

namespace Drupal\ai_context\Form;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\RouteBuilderInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configure AI Context Usage settings.
 */
final class AiContextUsageSettingsForm extends ConfigFormBase {

  /**
   * Constructs an AiContextUsageSettingsForm object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typedConfigManager
   *   The typed config manager.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Routing\RouteBuilderInterface $routeBuilder
   *   The route builder.
   * @param \Drupal\Core\Cache\CacheBackendInterface $menuCache
   *   The menu cache backend.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typedConfigManager,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected RouteBuilderInterface $routeBuilder,
    protected CacheBackendInterface $menuCache,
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
      $container->get('router.builder'),
      $container->get('cache.menu'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ai_context_usage_settings_form';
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

    $form['usage_tracking_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable usage tracking'),
      '#description' => $this->t('When enabled, context usage will be recorded for analysis. Cleanup runs automatically via cron.'),
      '#default_value' => $config->get('usage_tracking_enabled') ?? TRUE,
    ];

    $form['usage_max_records'] = [
      '#type' => 'select',
      '#title' => $this->t('Maximum number of usage records'),
      '#description' => $this->t('Oldest records will be automatically deleted when this limit is exceeded.'),
      '#options' => [
        10000 => $this->t('10,000 records'),
        25000 => $this->t('25,000 records'),
        50000 => $this->t('50,000 records'),
        100000 => $this->t('100,000 records'),
      ],
      '#default_value' => $config->get('usage_max_records') ?? 100000,
    ];

    $form['usage_max_age'] = [
      '#type' => 'select',
      '#title' => $this->t('Maximum age of usage records'),
      '#description' => $this->t('Records older than this will be automatically deleted.'),
      '#options' => [
        2592000 => $this->t('30 days'),
        7776000 => $this->t('90 days'),
        15552000 => $this->t('180 days'),
        31536000 => $this->t('1 year'),
      ],
      '#default_value' => $config->get('usage_max_age') ?? 31536000,
    ];

    // Get the count of usage records.
    $count = $this->entityTypeManager
      ->getStorage('ai_context_usage')
      ->getQuery()
      ->accessCheck(FALSE)
      ->count()
      ->execute();

    $form['clear'] = [
      '#type' => 'details',
      '#title' => $this->t('Clear usage records'),
      '#open' => TRUE,
    ];

    $form['clear']['status'] = [
      '#type' => 'markup',
      '#markup' => '<p>' . $this->formatPlural($count, 'There is currently 1 usage record.', 'There are currently @count usage records.') . '</p>',
    ];

    $form['clear']['clear_link'] = [
      '#type' => 'link',
      '#title' => $this->t('Delete all usage records'),
      '#url' => Url::fromRoute('ai_context.usage_clear_confirm'),
      '#attributes' => [
        'class' => ['button', 'button--danger'],
      ],
      '#access' => $count > 0,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $config = $this->configFactory->getEditable('ai_context.settings');
    $old_tracking_enabled = (bool) $config->get('usage_tracking_enabled');
    $new_tracking_enabled = (bool) $form_state->getValue('usage_tracking_enabled');

    $config
      ->set('usage_tracking_enabled', $new_tracking_enabled)
      ->set('usage_max_records', (int) $form_state->getValue('usage_max_records'))
      ->set('usage_max_age', (int) $form_state->getValue('usage_max_age'))
      ->save();

    // Clear local tasks cache when tracking setting changes.
    if ($old_tracking_enabled !== $new_tracking_enabled) {
      $this->menuCache->invalidateAll();
      $this->routeBuilder->rebuild();
    }

    parent::submitForm($form, $form_state);
  }

}
