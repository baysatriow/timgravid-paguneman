<?php

namespace App\Services\Assistant;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

class OllamaClient implements ChatCompletionClient
{
    public function embed(string $text): array
    {
        $baseUrl = rtrim((string) config('assistant.ollama.url'), '/');

        try {
            $response = Http::acceptJson()
                ->timeout((int) config('assistant.ollama.timeout', 90))
                ->post($baseUrl . '/api/embed', [
                    'model' => config('assistant.ollama.embedding_model'),
                    'input' => $text,
                    'truncate' => false,
                    'keep_alive' => config('assistant.ollama.keep_alive', '30s'),
                ]);
        } catch (ConnectionException $exception) {
            throw new AssistantServiceUnavailable('Layanan AI sedang tidak tersedia.', previous: $exception);
        } catch (Throwable $exception) {
            throw new AssistantServiceUnavailable('Layanan AI gagal memproses embedding.', previous: $exception);
        }

        if (! $response->successful()) {
            throw new AssistantServiceUnavailable('Layanan embedding AI menolak permintaan.');
        }

        $vector = $response->json('embeddings.0');
        $expectedSize = (int) config('assistant.qdrant.vector_size', 1024);

        if (! is_array($vector) || count($vector) !== $expectedSize) {
            throw new AssistantServiceUnavailable('Ukuran embedding tidak sesuai konfigurasi Qdrant.');
        }

        foreach ($vector as $value) {
            if (! is_numeric($value) || ! is_finite((float) $value)) {
                throw new AssistantServiceUnavailable('Layanan embedding mengembalikan vektor yang tidak valid.');
            }
        }

        return array_map(static fn ($value): float => (float) $value, $vector);
    }

    public function chat(array $messages, array $options = []): string
    {
        $baseUrl = rtrim((string) config('assistant.ollama.url'), '/');

        try {
            $response = Http::acceptJson()
                ->timeout((int) config('assistant.ollama.timeout', 90))
                ->post($baseUrl . '/api/chat', [
                    'model' => config('assistant.ollama.chat_model'),
                    'messages' => $messages,
                    'stream' => false,
                    'think' => false,
                    'keep_alive' => config('assistant.ollama.keep_alive', '30s'),
                    'options' => array_merge([
                        'num_ctx' => (int) config('assistant.ollama.context_size', 4096),
                        'num_predict' => (int) config('assistant.ollama.max_output_tokens', 600),
                        'temperature' => 0.1,
                    ], $options),
                ]);
        } catch (ConnectionException $exception) {
            throw new AssistantServiceUnavailable('Layanan AI sedang tidak tersedia.', previous: $exception);
        } catch (Throwable $exception) {
            throw new AssistantServiceUnavailable('Layanan AI gagal memproses jawaban.', previous: $exception);
        }

        if (! $response->successful()) {
            throw new AssistantServiceUnavailable('Model AI menolak permintaan.');
        }

        $content = $response->json('message.content');

        if (! is_string($content) || trim($content) === '') {
            throw new AssistantServiceUnavailable('Model AI mengembalikan jawaban kosong.');
        }

        $thinkingEnd = strripos($content, '</think>');

        if ($thinkingEnd !== false) {
            $content = substr($content, $thinkingEnd + strlen('</think>'));
        } elseif (stripos($content, '<think>') !== false) {
            throw new AssistantServiceUnavailable('Model AI mengembalikan jawaban yang tidak lengkap.');
        }

        $content = trim($content);

        if ($content === '') {
            throw new AssistantServiceUnavailable('Model AI mengembalikan jawaban yang tidak lengkap.');
        }

        return $content;
    }
}
