<?php

namespace Tests\Feature\Assistant;

use App\Services\Assistant\OllamaClient;
use App\Services\Assistant\AssistantServiceUnavailable;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OllamaClientTest extends TestCase
{
    public function test_chat_returns_only_the_final_answer_after_a_qwen_thinking_block(): void
    {
        config([
            'assistant.ollama.url' => 'http://ollama.test',
            'assistant.ollama.chat_model' => 'qwen3:4b',
        ]);
        Http::fake([
            'http://ollama.test/api/chat' => Http::response([
                'message' => [
                    'content' => "Saya perlu memeriksa sumber terlebih dahulu.\n</think>\n\nGapura dibangun pada tahun 1920 [1].",
                ],
            ]),
        ]);

        $answer = app(OllamaClient::class)->chat([
            ['role' => 'user', 'content' => 'Tahun berapa gapura dibangun?'],
        ]);

        $this->assertSame('Gapura dibangun pada tahun 1920 [1].', $answer);
    }

    public function test_chat_rejects_an_unclosed_thinking_block_instead_of_showing_it(): void
    {
        config([
            'assistant.ollama.url' => 'http://ollama.test',
            'assistant.ollama.chat_model' => 'qwen3:4b',
        ]);
        Http::fake([
            'http://ollama.test/api/chat' => Http::response([
                'message' => ['content' => '<think>reasoning that was cut off'],
            ]),
        ]);

        $this->expectException(AssistantServiceUnavailable::class);

        app(OllamaClient::class)->chat([
            ['role' => 'user', 'content' => 'Tahun berapa gapura dibangun?'],
        ]);
    }
}
