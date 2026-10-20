<?php

namespace Tests\Feature\Assistant;

use App\Services\Assistant\AssistantServiceUnavailable;
use App\Services\Assistant\OpenAiClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OpenAiClientTest extends TestCase
{
    public function test_it_sends_the_messages_to_gpt_6_luna_without_storing_provider_state(): void
    {
        config([
            'assistant.openai.api_key' => 'test-api-key',
            'assistant.openai.model' => 'gpt-6-luna',
            'assistant.openai.max_output_tokens' => 128,
            'assistant.openai.timeout' => 30,
        ]);

        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response([
                'output' => [[
                    'type' => 'message',
                    'content' => [[
                        'type' => 'output_text',
                        'text' => 'Gapura dibangun pada tahun 1920 [1].',
                    ]],
                ]],
            ]),
        ]);

        $messages = [
            ['role' => 'system', 'content' => 'Gunakan hanya sumber yang diberikan.'],
            ['role' => 'user', 'content' => 'Tahun berapa gapura dibangun?'],
        ];

        $answer = app(OpenAiClient::class)->chat($messages);

        $this->assertSame('Gapura dibangun pada tahun 1920 [1].', $answer);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.openai.com/v1/responses'
            && $request->hasHeader('Authorization', 'Bearer test-api-key')
            && $request['model'] === 'gpt-6-luna'
            && $request['input'] === $messages
            && $request['reasoning']['effort'] === 'none'
            && $request['max_output_tokens'] === 128
            && $request['store'] === false);
    }

    public function test_it_fails_without_an_api_key_and_does_not_make_a_request(): void
    {
        config(['assistant.openai.api_key' => null]);
        Http::fake();

        try {
            app(OpenAiClient::class)->chat([
                ['role' => 'user', 'content' => 'Pertanyaan uji'],
            ]);
            $this->fail('A missing API key must fail closed.');
        } catch (AssistantServiceUnavailable $exception) {
            $this->assertSame('API OpenAI belum dikonfigurasi.', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_it_hides_upstream_error_details(): void
    {
        config(['assistant.openai.api_key' => 'test-api-key']);
        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response([
                'error' => ['message' => 'private provider detail'],
            ], 429),
        ]);

        try {
            app(OpenAiClient::class)->chat([
                ['role' => 'user', 'content' => 'Pertanyaan uji'],
            ]);
            $this->fail('A provider error must fail closed.');
        } catch (AssistantServiceUnavailable $exception) {
            $this->assertSame('Layanan OpenAI sedang tidak tersedia. Coba lagi sebentar.', $exception->getMessage());
            $this->assertStringNotContainsString('private provider detail', $exception->getMessage());
        }
    }
}
