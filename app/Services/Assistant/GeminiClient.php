<?php

namespace App\Services\Assistant;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

class GeminiClient
{
    private const BASE_URL = 'https://generativelanguage.googleapis.com/v1beta/models';

    public function chat(array $messages): string
    {
        $apiKey = trim((string) config('assistant.gemini.api_key'));

        if ($apiKey === '') {
            throw new AssistantServiceUnavailable('API Gemini belum dikonfigurasi.');
        }

        $model = trim((string) config('assistant.gemini.model', 'gemini-flash-lite-latest'));
        if ($model === '') {
            $model = 'gemini-flash-lite-latest';
        }

        $timeout = max(1, (int) config('assistant.gemini.timeout', 60));
        $maxOutputTokens = max(1, min(4096, (int) config('assistant.gemini.max_output_tokens', 500)));

        $systemParts = [];
        $contents = [];

        foreach ($messages as $message) {
            if (! is_array($message)) {
                continue;
            }

            $role = (string) ($message['role'] ?? 'user');
            $content = trim((string) ($message['content'] ?? ''));

            if ($content === '') {
                continue;
            }

            if ($role === 'system') {
                $systemParts[] = ['text' => $content];
                continue;
            }

            $contents[] = [
                'role' => $role === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $content]],
            ];
        }

        if ($contents === []) {
            throw new AssistantServiceUnavailable('Pesan untuk Gemini tidak valid.');
        }

        $payload = [
            'contents' => $contents,
            'generationConfig' => [
                'maxOutputTokens' => $maxOutputTokens,
            ],
        ];

        if ($systemParts !== []) {
            $payload['systemInstruction'] = [
                'parts' => $systemParts,
            ];
        }

        $url = self::BASE_URL . '/' . rawurlencode($model) . ':generateContent';

        try {
            $response = Http::acceptJson()
                ->withHeaders([
                    'X-goog-api-key' => $apiKey,
                ])
                ->connectTimeout(min(10, $timeout))
                ->timeout($timeout)
                ->post($url, $payload);
        } catch (ConnectionException $exception) {
            throw new AssistantServiceUnavailable(
                'Layanan Gemini sedang tidak tersedia. Coba lagi sebentar.',
                previous: $exception,
            );
        } catch (Throwable $exception) {
            throw new AssistantServiceUnavailable('Gemini gagal memproses jawaban saat ini.', previous: $exception);
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw new AssistantServiceUnavailable('Kunci API Gemini tidak valid atau tidak memiliki akses.');
        }

        if (! $response->successful()) {
            throw new AssistantServiceUnavailable('Layanan Gemini sedang tidak tersedia. Coba lagi sebentar.');
        }

        $parts = $response->json('candidates.0.content.parts', []);
        $text = collect(is_array($parts) ? $parts : [])
            ->filter(fn ($part): bool => is_array($part)
                && ! ($part['thought'] ?? false)
                && is_string($part['text'] ?? null))
            ->map(fn (array $part): string => $part['text'])
            ->implode("\n");

        if (trim($text) === '') {
            throw new AssistantServiceUnavailable('Gemini mengembalikan jawaban kosong.');
        }

        return trim($text);
    }
}
