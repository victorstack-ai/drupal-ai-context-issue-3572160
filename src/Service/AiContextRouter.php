<?php

declare(strict_types=1);

namespace Drupal\ai_context\Service;

use Drupal\ai\AiProviderPluginManager;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\ai\Utility\Tokenizer;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelInterface;

/**
 * Selects relevant AI Context Items for a given task and pool.
 */
final class AiContextRouter {

  /**
   * Constructs an AiContextRouter object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\ai\Utility\Tokenizer $tokenizer
   *   The tokenizer.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The logger channel.
   * @param \Drupal\ai\AiProviderPluginManager $aiProviderManager
   *   The AI provider plugin manager.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Tokenizer $tokenizer,
    private readonly LoggerChannelInterface $logger,
    private readonly AiProviderPluginManager $aiProviderManager,
  ) {}

  /**
   * Returns a ranked, trimmed list of AI Context IDs.
   *
   * @param string $task
   *   Task description / user prompt.
   * @param string[] $poolIds
   *   Candidate ai_context IDs.
   *
   * @return string[]
   *   Selected ai_context IDs ordered by relevance.
   */
  public function getRelevantContexts(string $task, array $poolIds): array {
    $poolIds = array_values(array_unique(array_filter($poolIds)));
    if (!$poolIds) {
      return [];
    }

    $settings = $this->configFactory->get('ai_context.settings');
    $strategy = $settings->get('strategy') ?? 'keyword';
    $max = (int) ($settings->get('max_context_items') ?? 3);

    $context_items = $this->entityTypeManager->getStorage('ai_context_item')->loadMultiple($poolIds);
    if (!$context_items) {
      return [];
    }

    // Filter out unpublished items.
    $context_items = array_filter($context_items, function ($item) {
      return $item->isPublished();
    });

    $ranked = [];
    switch ($strategy) {
      case 'llm':
        $ranked = $this->rankWithLlm($task, $context_items, $max);
        break;

      case 'keyword':
      default:
        $ranked = $this->rankWithKeyword($task, $context_items, $max);
        break;
    }

    return array_slice($ranked, 0, $max);
  }

  /**
   * Simple keyword ranking with tag and term frequency overlap.
   *
   * @param string $task
   *   The task description / user prompt.
   * @param array $context_items
   *   The context items to rank.
   * @param int $max
   *   The maximum number of context items to return.
   *
   * @return string[]
   *   The ranked context item IDs.
   */
  private function rankWithKeyword(string $task, array $context_items, int $max): array {
    $taskL = mb_strtolower($task);
    $scores = [];
    foreach ($context_items as $id => $entity) {
      $score = 0;
      $content = $entity->getContent();
      $label = (string) $entity->label();
      $tag_ids = $entity->getTagIds();
      // Load tag terms to get labels for matching.
      $terms = $this->entityTypeManager->getStorage('taxonomy_term')->loadMultiple($tag_ids);
      foreach ($terms as $term) {
        $tag_label = mb_strtolower($term->label());
        if ($tag_label !== '') {
          $score += str_contains($taskL, $tag_label) ? 2 : 0;
        }
      }
      $score += substr_count($taskL, mb_strtolower($label)) * 3;
      // Rough TF by counting overlapping words.
      $words = preg_split('/\W+/u', mb_strtolower($content));
      $unique = array_unique(array_filter($words));
      foreach ($unique as $w) {
        if ($w && strlen($w) > 3 && str_contains($taskL, $w)) {
          $score += 1;
        }
      }
      $scores[$id] = $score;
    }
    arsort($scores, SORT_NUMERIC);
    return array_keys($scores);
  }

  /**
   * LLM-assisted ranking using compact prompt; falls back to keyword.
   *
   * @param string $task
   *   The task description / user prompt.
   * @param array $context_items
   *   The context items to rank.
   * @param int $max
   *   The maximum number of context items to return.
   *
   * @return string[]
   *   The ranked context item IDs.
   */
  private function rankWithLlm(string $task, array $context_items, int $max): array {
    try {
      $config = $this->configFactory->get('ai_context.settings');
      $providerId = (string) ($config->get('provider_id') ?? '');
      $modelId = (string) ($config->get('model_id') ?? '');
      if (!$providerId || !$modelId) {
        return $this->rankWithKeyword($task, $context_items, $max);
      }

      $provider = $this->aiProviderManager->createInstance($providerId);
      $summaries = [];
      foreach ($context_items as $id => $entity) {
        $content = $entity->getContent();
        $label = (string) $entity->label();
        $snippet = mb_substr(trim($content), 0, 280);
        $summaries[] = [
          'id' => $id,
          'title' => $label,
          'snippet' => $snippet,
        ];
      }
      $instruction = "Given the task, pick up to $max relevant context IDs. Respond only with a JSON array of IDs.";
      $prompt = json_encode([
        'task' => $task,
        'candidates' => $summaries,
      ], JSON_UNESCAPED_UNICODE);

      $provider->setChatSystemRole($instruction);
      $response = $provider->chat(new ChatInput([
        new ChatMessage('user', $prompt),
      ]), $modelId, ['ai_context', 'ai_context_router']);

      $text = $response->getNormalized()->getText();
      $ids = json_decode($text, TRUE);
      if (is_array($ids)) {
        $ids = array_values(array_intersect(array_keys($context_items), array_map('strval', $ids)));
        if ($ids) {
          return $ids;
        }
      }
    }
    catch (\Throwable $e) {
      $this->logger->warning('LLM routing failed, falling back to keyword: @m', ['@m' => $e->getMessage()]);
    }
    return $this->rankWithKeyword($task, $context_items, $max);
  }

}
