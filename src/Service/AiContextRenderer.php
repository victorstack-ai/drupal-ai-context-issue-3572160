<?php

declare(strict_types=1);

namespace Drupal\ai_context\Service;

use Drupal\ai\Utility\TextChunker;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Renders a compact, token-budgeted context block.
 */
final class AiContextRenderer {

  /**
   * Constructs an AiContextRenderer object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\ai\Utility\TextChunker $textChunker
   *   The text chunker.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly TextChunker $textChunker,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Renders global context content.
   *
   * @return string|null
   *   Formatted global context block or NULL if none is configured.
   */
  public function renderGlobal(): ?string {
    $globalConfig = $this->configFactory->get('ai_context.global_context');
    $globalContent = trim((string) ($globalConfig->get('content') ?? ''));
    if (empty($globalContent)) {
      return NULL;
    }
    return "Global Site Context:\n" . $this->indent($globalContent, 2) . "\n\n";
  }

  /**
   * Renders a compact, token-budgeted context block.
   *
   * @param string[] $ids
   *   ai_context entity IDs.
   * @param int $maxTokens
   *   Rough token budget; this method applies naive truncation.
   *
   * @return string
   *   The rendered context block.
   */
  public function render(array $ids, int $maxTokens = 1200): string {
    $entities = $this->entityTypeManager->getStorage('ai_context_item')->loadMultiple($ids);
    if (!$entities) {
      return '';
    }

    // Filter out unpublished items.
    $entities = array_filter($entities, function ($entity) {
      return $entity->isPublished();
    });
    $out = [];
    $acc = 0;
    foreach ($ids as $id) {
      if (!isset($entities[$id])) {
        continue;
      }
      $e = $entities[$id];
      $title = (string) $e->label();
      $tag_ids = $e->getTagIds();
      $tags = implode(', ', $tag_ids);
      $content = trim($e->getContent());
      // 3.5 does do token padding for all newer models.
      $this->textChunker->setModel('gpt-3.5-turbo');
      $snippets = $this->textChunker->chunkText($content, $maxTokens, 0);
      $snippet = $snippets[0] ?? '';
      $block = "- ID: $id\n  Title: $title\n  Tags: $tags\n  Guidance:\n" . $this->indent($snippet, 4);
      $tokens = (int) (mb_strlen($block) / 4.0);
      if ($acc + $tokens > $maxTokens) {
        break;
      }
      $out[] = $block;
      $acc += $tokens;
    }

    if (!$out) {
      return '';
    }

    return "Site Context (selected):\n" . implode("\n\n", $out) . "\n";
  }

  /**
   * Indents a text block.
   *
   * @param string $text
   *   The text to indent.
   * @param int $spaces
   *   The number of spaces to indent.
   *
   * @return string
   *   The indented text.
   */
  private function indent(string $text, int $spaces): string {
    $pad = str_repeat(' ', $spaces);
    return $pad . str_replace("\n", "\n$pad", $text);
  }

}
