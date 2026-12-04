<?php

namespace App\Services\Assistant;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

class OpenAiCompatibleClient
{
    public function chat(array $messages): string
    {
        $baseUrl = rtrim(trim((string) config('assistant.openai_compatible.base_url')), '/');

        if ($baseUrl === '') {
            throw new AssistantServiceUnavailable('Endpoint OpenAI-compatible belum dikonfigurasi.');
        }

        $model = trim((string) config('assistant.openai_compatible.model'));
        if ($model === '') {
            throw new AssistantServiceUnavailable('Model OpenAI-compatible belum dikonfigurasi.');
        }

        $timeout = max(1, (int) config('assistant.openai_compatible.timeout', 60));
        $request = Http::baseUrl($baseUrl)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(min(10, $timeout))
            ->timeout($timeout);

        $apiKey = trim((string) config('assistant.openai_compatible.api_key'));
        if ($apiKey !== '') {
            $request = $request->withToken($apiKey);
        }

        try {
            $response = $request->post('/chat/completions', [
                'model' => $model,
                'messages' => array_values($messages),
                'temperature' => max(0, min(2, (float) config('assistant.openai_compatible.temperature', 0.3))),
                'max_tokens' => max(1, min(4096, (int) config('assistant.openai_compatible.max_output_tokens', 500))),
                'stream' => false,
            ]);
        } catch (ConnectionException $exception) {
            throw new AssistantServiceUnavailable(
                'Layanan OpenAI-compatible sedang tidak tersedia. Coba lagi sebentar.',
                previous: $exception,
            );
        } catch (Throwable $exception) {
            throw new AssistantServiceUnavailable('OpenAI-compatible gagal memproses jawaban saat ini.', previous: $exception);
        }

        if (! $response->successful()) {
            throw new AssistantServiceUnavailable('Layanan OpenAI-compatible sedang tidak tersedia. Coba lagi sebentar.');
        }

        $text = $response->json('choices.0.message.content');
        if (! is_string($text) || trim($text) === '') {
            throw new AssistantServiceUnavailable('OpenAI-compatible mengembalikan jawaban kosong.');
        }

        return trim($text);
    }
}
