<?php

namespace App\Services\Assistant;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GroqFallbackClient
{
    private const CHAT_URL = 'https://api.groq.com/openai/v1/chat/completions';

    public function isConfigured(): bool
    {
        return $this->apiKey() !== '' && $this->models() !== [];
    }

    /**
     * Tries each configured model in order and returns the first usable answer.
     */
    public function chat(array $messages): string
    {
        if (! $this->isConfigured()) {
            throw new AssistantServiceUnavailable('API Groq belum dikonfigurasi.');
        }

        foreach ($this->models() as $model) {
            $answer = $this->attempt($model, $messages);

            if ($answer !== null) {
                return $answer;
            }
        }

        throw new AssistantServiceUnavailable('Layanan Groq sedang tidak tersedia. Coba lagi sebentar.');
    }

    private function attempt(string $model, array $messages): ?string
    {
        $timeout = max(1, (int) config('assistant.groq.timeout', 20));

        try {
            $response = Http::acceptJson()
                ->withToken($this->apiKey())
                ->connectTimeout(min(10, $timeout))
                ->timeout($timeout)
                ->post(self::CHAT_URL, [
                    'model' => $model,
                    'messages' => array_values($messages),
                    'temperature' => 0.3,
                    'max_completion_tokens' => max(1, min(4096, (int) config('assistant.groq.max_output_tokens', 2000))),
                    'stream' => false,
                    ...$this->reasoningOptions($model),
                ]);
        } catch (Throwable $exception) {
            Log::warning('Groq fallback request failed.', ['model' => $model, 'exception' => $exception::class]);

            return null;
        }

        $text = $response->successful() ? $response->json('choices.0.message.content') : null;

        if (! is_string($text) || trim($text) === '') {
            Log::warning('Groq fallback returned no answer.', ['model' => $model, 'status' => $response->status()]);

            return null;
        }

        return $this->normalizeCitations(trim($text));
    }

    /**
     * GPT-OSS can cite as 【1】 or 【1†L1-L3】, but ChatService only recognizes [1].
     */
    private function normalizeCitations(string $text): string
    {
        return preg_replace(
            '/(?:【|\[)\s*(\d+(?:\s*,\s*\d+)*)\s*(?:†[^】\]]*)?(?:】|\])/u',
            '[$1]',
            $text,
        ) ?? $text;
    }

    /**
     * Groq accepts different reasoning parameters per model family. Without them,
     * Qwen can place its <think> text inside the answer.
     */
    private function reasoningOptions(string $model): array
    {
        return match (true) {
            str_starts_with($model, 'openai/gpt-oss-') => ['reasoning_effort' => 'low', 'include_reasoning' => false],
            str_starts_with($model, 'qwen/') => ['reasoning_effort' => 'none'],
            default => [],
        };
    }

    private function apiKey(): string
    {
        return trim((string) config('assistant.groq.api_key'));
    }

    private function models(): array
    {
        return array_values(array_filter(array_map('trim', (array) config('assistant.groq.models', []))));
    }
}
