<?php

namespace Drupal\ai_context;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleUninstallValidatorInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;

/**
 * Prevents uninstalling ai_context if there are taxonomy terms in use.
 */
class AiContextUninstallValidator implements ModuleUninstallValidatorInterface {

  use StringTranslationTrait;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Constructs the AiContextUninstallValidator.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $string_translation
   *   The string translation service.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, TranslationInterface $string_translation) {
    $this->entityTypeManager = $entity_type_manager;
    $this->stringTranslation = $string_translation;
  }

  /**
   * {@inheritdoc}
   */
  public function validate($module) {
    $reasons = [];

    if ($module === 'ai_context') {
      // Check if ai_context_tags vocabulary has terms.
      if ($this->entityTypeManager->hasDefinition('taxonomy_term')) {
        $term_count = $this->entityTypeManager->getStorage('taxonomy_term')
          ->getQuery()
          ->condition('vid', 'ai_context_tags')
          ->accessCheck(FALSE)
          ->count()
          ->execute();

        if ($term_count > 0) {
          $url = Url::fromRoute('entity.taxonomy_vocabulary.overview_form', [
            'taxonomy_vocabulary' => 'ai_context_tags',
          ])->toString();
          $reasons[] = $this->t('There is content for the vocabulary: AI Context Tags. <a href="@url">Remove AI Context Tags terms</a>.', [
            '@url' => $url,
          ]);
        }
      }
    }

    return $reasons;
  }

}
