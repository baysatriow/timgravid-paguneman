<?php

namespace Tests\Feature\Assistant;

use App\Services\Assistant\AssistantServiceUnavailable;
use App\Services\Assistant\DeepSeekClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DeepSeekClientTest extends TestCase
{
    public function test_it_sends_a_non_thinking_chat_completion_and_returns_the_answer(): void
    {
        config([
            'assistant.deepseek.api_key' => 'test-api-key',
            'assistant.deepseek.model' => 'deepseek-flash',
            'assistant.deepseek.max_output_tokens' => 128,
            'assistant.deepseek.timeout' => 30,
        ]);

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'choices' => [[
                    'message' => ['content' => 'Gapura dibangun pada tahun 1920 [1].'],
                    'finish_reason' => 'stop',
                ]],
            ]),
        ]);

        $messages = [
            ['role' => 'system', 'content' => 'Gunakan hanya sumber yang diberikan.'],
            ['role' => 'user', 'content' => 'Tahun berapa gapura dibangun?'],
        ];

        $answer = app(DeepSeekClient::class)->chat($messages);

        $this->assertSame('Gapura dibangun pada tahun 1920 [1].', $answer);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.deepseek.com/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer test-api-key')
            && $request['model'] === 'deepseek-flash'
            && $request['messages'] === $messages
            && $request['thinking']['type'] === 'disabled'
            && $request['max_tokens'] === 128
            && $request['stream'] === false);
    }

    public function test_it_fails_without_an_api_key_and_does_not_make_a_request(): void
    {
        config(['assistant.deepseek.api_key' => null]);
        Http::fake();

        try {
            app(DeepSeekClient::class)->chat([
                ['role' => 'user', 'content' => 'Pertanyaan uji'],
            ]);
            $this->fail('A missing API key must fail closed.');
        } catch (AssistantServiceUnavailable $exception) {
            $this->assertSame('API DeepSeek belum dikonfigurasi.', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_it_reports_provider_errors_without_exposing_the_response_body(): void
    {
        config(['assistant.deepseek.api_key' => 'test-api-key']);
        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'error' => ['message' => 'private provider detail'],
            ], 429),
        ]);

        try {
            app(DeepSeekClient::class)->chat([
                ['role' => 'user', 'content' => 'Pertanyaan uji'],
            ]);
            $this->fail('A provider error must fail closed.');
        } catch (AssistantServiceUnavailable $exception) {
            $this->assertSame('Layanan DeepSeek sedang tidak tersedia. Coba lagi sebentar.', $exception->getMessage());
            $this->assertStringNotContainsString('private provider detail', $exception->getMessage());
        }
    }
}
