<?php

namespace App\Services\Assistant;

class AssistantChatRouter
{
    public function __construct(
        private readonly OllamaClient $ollama,
        private readonly DeepSeekClient $deepseek,
    ) {
    }

    public function chat(string $audience, array $messages): string
    {
        return $this->clientFor($audience)->chat($messages);
    }

    private function clientFor(string $audience): ChatCompletionClient
    {
        $provider = config('assistant.chat.providers.' . $audience);

        return match ($provider) {
            'ollama' => $this->ollama,
            'deepseek' => $this->deepseek,
            default => throw new AssistantServiceUnavailable('Provider AI tidak dikenali.'),
        };
    }
}
