<?php

declare(strict_types=1);

namespace Drupal\ai_context\EventSubscriber;

use Drupal\ai_agents\Event\BuildSystemPromptEvent;
use Drupal\ai_context\Service\AiContextSelector;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final class SystemPromptSubscriber implements EventSubscriberInterface {

  public function __construct(private readonly AiContextSelector $selector) {}

  public static function getSubscribedEvents(): array {
    return [
      BuildSystemPromptEvent::EVENT_NAME => 'onPreSystemPrompt',
    ];
  }

  public function onPreSystemPrompt(BuildSystemPromptEvent $event): void {
    $agentId = $event->getAgentId();
    $prompt = $event->getSystemPrompt();
    if ($agentId && $prompt) {
      $result = $this->selector->select($prompt, $agentId);
      if (!empty($result['text'])) {
        $contextPrompt = (string) $result['text'];
      }
    }
    if (!isset($contextPrompt)) {
      return;
    }
    $append = "\n\nThe following site-specific context applies to this task. Use it strictly when relevant; do not override user intent.\n";
    $append .= "-----------------------------------------------\n";
    $append .= $contextPrompt;
    $append .= "-----------------------------------------------\n";
    $event->setSystemPrompt($prompt . $append);
  }

}
