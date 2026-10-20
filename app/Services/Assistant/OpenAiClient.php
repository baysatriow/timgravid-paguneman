<?php

namespace App\Services\Assistant;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

class OpenAiClient implements ChatCompletionClient
{
    private const RESPONSES_URL = 'https://api.openai.com/v1/responses';

    public function chat(array $messages): string
    {
        $apiKey = trim((string) config('assistant.openai.api_key'));

        if ($apiKey === '') {
            throw new AssistantServiceUnavailable('API OpenAI belum dikonfigurasi.');
        }

        $timeout = max(1, (int) config('assistant.openai.timeout', 60));

        try {
            $response = Http::acceptJson()
                ->withToken($apiKey)
                ->connectTimeout(min(10, $timeout))
                ->timeout($timeout)
                ->post(self::RESPONSES_URL, [
                    'model' => (string) config('assistant.openai.model', 'gpt-6-luna'),
                    'input' => array_values($messages),
                    'reasoning' => ['effort' => 'none'],
                    'max_output_tokens' => max(1, min(2048, (int) config('assistant.openai.max_output_tokens', 500))),
                    'store' => false,
                ]);
        } catch (ConnectionException $exception) {
            throw new AssistantServiceUnavailable(
                'Layanan OpenAI sedang tidak tersedia. Coba lagi sebentar.',
                previous: $exception,
            );
        } catch (Throwable $exception) {
            throw new AssistantServiceUnavailable('OpenAI gagal memproses jawaban saat ini.', previous: $exception);
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw new AssistantServiceUnavailable('Kunci API OpenAI tidak valid atau tidak memiliki akses.');
        }

        if (! $response->successful()) {
            throw new AssistantServiceUnavailable('Layanan OpenAI sedang tidak tersedia. Coba lagi sebentar.');
        }

        $text = collect($response->json('output', []))
            ->filter(fn ($item) => is_array($item) && ($item['type'] ?? null) === 'message')
            ->flatMap(fn (array $item) => collect($item['content'] ?? [])
                ->map(function ($content): ?string {
                    if (! is_array($content)) {
                        return null;
                    }

                    if (($content['type'] ?? null) === 'output_text' && is_string($content['text'] ?? null)) {
                        return $content['text'];
                    }

                    if (($content['type'] ?? null) === 'refusal' && is_string($content['refusal'] ?? null)) {
                        return $content['refusal'];
                    }

                    return null;
                })
                ->filter())
            ->implode("\n");

        if (! is_string($text) || trim($text) === '') {
            throw new AssistantServiceUnavailable('OpenAI mengembalikan jawaban kosong.');
        }

        return trim($text);
    }
}
