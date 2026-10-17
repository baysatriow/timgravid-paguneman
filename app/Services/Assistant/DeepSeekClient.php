<?php

namespace App\Services\Assistant;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

class DeepSeekClient implements ChatCompletionClient
{
    private const CHAT_COMPLETIONS_URL = 'https://api.deepseek.com/chat/completions';

    public function chat(array $messages): string
    {
        $apiKey = trim((string) config('assistant.deepseek.api_key'));

        if ($apiKey === '') {
            throw new AssistantServiceUnavailable('API DeepSeek belum dikonfigurasi.');
        }

        $timeout = max(1, (int) config('assistant.deepseek.timeout', 60));

        try {
            $response = Http::acceptJson()
                ->withToken($apiKey)
                ->connectTimeout(min(10, $timeout))
                ->timeout($timeout)
                ->post(self::CHAT_COMPLETIONS_URL, [
                    'model' => (string) config('assistant.deepseek.model', 'deepseek-flash'),
                    'messages' => $messages,
                    'stream' => false,
                    'thinking' => ['type' => 'disabled'],
                    'max_tokens' => max(1, min(2048, (int) config('assistant.deepseek.max_output_tokens', 500))),
                ]);
        } catch (ConnectionException $exception) {
            throw new AssistantServiceUnavailable(
                'Layanan DeepSeek sedang tidak tersedia. Coba lagi sebentar.',
                previous: $exception,
            );
        } catch (Throwable $exception) {
            throw new AssistantServiceUnavailable('DeepSeek gagal memproses jawaban saat ini.', previous: $exception);
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw new AssistantServiceUnavailable('Kunci API DeepSeek tidak valid atau tidak memiliki akses.');
        }

        if (! $response->successful()) {
            throw new AssistantServiceUnavailable('Layanan DeepSeek sedang tidak tersedia. Coba lagi sebentar.');
        }

        $content = $response->json('choices.0.message.content');

        if (! is_string($content) || trim($content) === '') {
            throw new AssistantServiceUnavailable('DeepSeek mengembalikan jawaban kosong.');
        }

        return trim($content);
    }
}
