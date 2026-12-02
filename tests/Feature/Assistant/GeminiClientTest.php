<?php

namespace Tests\Feature\Assistant;

use App\Services\Assistant\AssistantServiceUnavailable;
use App\Services\Assistant\GeminiClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiClientTest extends TestCase
{
    public function test_it_sends_messages_to_gemini_flash_lite_latest_with_system_instruction(): void
    {
        config([
            'assistant.gemini.api_key' => 'test-gemini-key',
            'assistant.gemini.model' => 'gemini-flash-lite-latest',
            'assistant.gemini.max_output_tokens' => 256,
            'assistant.gemini.timeout' => 30,
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-flash-lite-latest:generateContent' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [
                            ['text' => 'Gapura dibangun pada tahun 1920 [1].'],
                        ],
                    ],
                ]],
            ]),
        ]);

        $messages = [
            ['role' => 'system', 'content' => 'Gunakan hanya sumber yang diberikan.'],
            ['role' => 'user', 'content' => 'Halo'],
            ['role' => 'assistant', 'content' => 'Halo, ada yang bisa dibantu?'],
            ['role' => 'user', 'content' => 'Tahun berapa gapura dibangun?'],
        ];

        $answer = app(GeminiClient::class)->chat($messages);

        $this->assertSame('Gapura dibangun pada tahun 1920 [1].', $answer);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-flash-lite-latest:generateContent'
            && $request->hasHeader('X-goog-api-key', 'test-gemini-key')
            && $request['systemInstruction']['parts'][0]['text'] === 'Gunakan hanya sumber yang diberikan.'
            && $request['contents'][0]['role'] === 'user'
            && $request['contents'][1]['role'] === 'model'
            && $request['contents'][2]['role'] === 'user'
            && $request['generationConfig']['maxOutputTokens'] === 256);
    }

    public function test_it_fails_without_an_api_key_and_does_not_make_a_request(): void
    {
        config(['assistant.gemini.api_key' => null]);
        Http::fake();

        try {
            app(GeminiClient::class)->chat([
                ['role' => 'user', 'content' => 'Pertanyaan uji'],
            ]);
            $this->fail('A missing API key must fail closed.');
        } catch (AssistantServiceUnavailable $exception) {
            $this->assertSame('API Gemini belum dikonfigurasi.', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_it_hides_upstream_error_details(): void
    {
        config(['assistant.gemini.api_key' => 'test-gemini-key']);
        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-flash-lite-latest:generateContent' => Http::response([
                'error' => ['message' => 'private provider detail'],
            ], 429),
        ]);

        try {
            app(GeminiClient::class)->chat([
                ['role' => 'user', 'content' => 'Pertanyaan uji'],
            ]);
            $this->fail('A provider error must fail closed.');
        } catch (AssistantServiceUnavailable $exception) {
            $this->assertSame('Layanan Gemini sedang tidak tersedia. Coba lagi sebentar.', $exception->getMessage());
            $this->assertStringNotContainsString('private provider detail', $exception->getMessage());
        }
    }
}
