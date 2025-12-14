<?php

declare(strict_types=1);

namespace Drupal\ai_context\Form;

use Drupal\ai_context\Entity\AiContextItem;
use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;

/**
 * Add/Edit form for AI Context Item content entities.
 */
final class AiContextItemForm extends ContentEntityForm {

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);

    // Hide uid field from users who don't have admin permission.
    // It will be automatically set to the current user for new entities.
    if (isset($form['uid'])) {
      $account = \Drupal::currentUser();
      if (!$account->hasPermission('administer ai context')) {
        $form['uid']['#access'] = FALSE;
        // Ensure uid is set to current user for new entities.
        if ($this->entity->isNew() && $form['uid']['widget'][0]['target_id']['#default_value'] === NULL) {
          $form['uid']['widget'][0]['target_id']['#default_value'] = $account->id();
        }
      }
    }

    // Adjust form display.
    $form['label']['widget'][0]['value']['#title'] = $this->t('Label');
    $form['label']['widget'][0]['value']['#required'] = TRUE;

    // Handle description field.
    if (isset($form['description']['widget'][0])) {
      $form['description']['widget'][0]['value']['#title'] = $this->t('Description');
      $form['description']['widget'][0]['value']['#description'] = $this->t("Brief description of this context item's purpose. Used for admin reference only.");
      // Force plain_text format and hide selector.
      // @todo this should go away when switching to markdown editor
      if (isset($form['description']['widget'][0]['format'])) {
        $form['description']['widget'][0]['format']['#value'] = 'plain_text';
        $form['description']['widget'][0]['format']['#default_value'] = 'plain_text';
        if (isset($form['description']['widget'][0]['format']['#options'])) {
          $format_label = $form['description']['widget'][0]['format']['#options']['plain_text'] ?? 'Plain text';
          $form['description']['widget'][0]['format']['#options'] = ['plain_text' => $format_label];
        }
        $form['description']['widget'][0]['format']['#access'] = FALSE;
      }
      // Use after_build to ensure format is set after widget processing.
      $form['description']['widget'][0]['#after_build'][] = [static::class, 'afterBuildForcePlainText'];
    }
    
    // Handle content field.
    if (isset($form['content']['widget'][0])) {
      $form['content']['widget'][0]['value']['#title'] = $this->t('Content (Markdown allowed)');
      $form['content']['widget'][0]['value']['#description'] = $this->t('Reusable site-specific guidance. Keep concise and actionable.');
      // Force plain_text format and hide selector.
      // @todo this should go away when switching to markdown editor
      if (isset($form['content']['widget'][0]['format'])) {
        $form['content']['widget'][0]['format']['#value'] = 'plain_text';
        $form['content']['widget'][0]['format']['#default_value'] = 'plain_text';
        if (isset($form['content']['widget'][0]['format']['#options'])) {
          $format_label = $form['content']['widget'][0]['format']['#options']['plain_text'] ?? 'Plain text';
          $form['content']['widget'][0]['format']['#options'] = ['plain_text' => $format_label];
        }
        $form['content']['widget'][0]['format']['#access'] = FALSE;
      }
      // Use after_build to ensure format is set after widget processing.
      $form['content']['widget'][0]['#after_build'][] = [static::class, 'afterBuildForcePlainText'];
    }

    $form['tags']['widget']['#title'] = $this->t('Tags');
    $form['tags']['widget']['#description'] = $this->t('Taxonomy tags from the AI Context Tags vocabulary.');
    $form['tags']['widget']['#required'] = TRUE;

    return $form;
  }

  /**
   * After build callback to force plain_text format and remove editor.
   *
   * @todo this should go away when switching to markdown editor
   * Note that Drupal CMS was making it very hard not to default to their
   * Content text format for text_textarea fields. This is a temporary
   * workaround after several attempts and back and forth with Cursor.
   * There still might be a much cleaner way to do this, but this is temporary
   * so not spending more time on this for now.
   *
   * @param array $element
   *   The form element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array
   *   The modified form element.
   */
  public static function afterBuildForcePlainText(array $element, FormStateInterface $form_state): array {
    // Ensure format is plain_text.
    if (isset($element['format'])) {
      $element['format']['#value'] = 'plain_text';
      $element['format']['#default_value'] = 'plain_text';
      $element['format']['#access'] = FALSE;
      if (isset($element['format']['#options'])) {
        $format_label = $element['format']['#options']['plain_text'] ?? 'Plain text';
        $element['format']['#options'] = ['plain_text' => $format_label];
      }
    }

    // Remove editor libraries from value element.
    if (isset($element['value']['#attached']['library'])) {
      $libraries = $element['value']['#attached']['library'];
      $filtered = [];
      foreach ($libraries as $key => $library) {
        $library_string = is_string($library) ? $library : (is_array($library) && isset($library[0]) ? $library[0] : '');
        if ($library_string && (strpos($library_string, 'ckeditor5') === FALSE && strpos($library_string, 'editor') === FALSE)) {
          $filtered[$key] = $library;
        }
      }
      $element['value']['#attached']['library'] = $filtered;
      if (empty($element['value']['#attached']['library'])) {
        unset($element['value']['#attached']['library']);
      }
    }

    // Remove drupalSettings that might contain editor configuration.
    if (isset($element['value']['#attached']['drupalSettings'])) {
      unset($element['value']['#attached']['drupalSettings']);
    }

    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // Ensure description and content fields use plain_text format.
    // @todo this should go away when switching to markdown editor
    $description_value = $form_state->getValue(['description', 0, 'value']);
    if ($description_value !== NULL) {
      $form_state->setValue(['description', 0, 'format'], 'plain_text');
    }
    $content_value = $form_state->getValue(['content', 0, 'value']);
    if ($content_value !== NULL) {
      $form_state->setValue(['content', 0, 'format'], 'plain_text');
    }
    parent::submitForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): void {
    $entity = $this->entity;

    // Ensure uid is set for new entities if not already set.
    if ($entity->isNew() && $entity->get('uid')->isEmpty()) {
      $entity->setOwnerId(\Drupal::currentUser()->id());
    }

    $status = $entity->save();

    $this->messenger()->addStatus($this->t('The AI Context Item %label has been %action.', [
      '%label' => $entity->label(),
      '%action' => $status === SAVED_NEW ? $this->t('created') : $this->t('updated'),
    ]));

    $form_state->setRedirect('entity.ai_context_item.collection');
  }

}

