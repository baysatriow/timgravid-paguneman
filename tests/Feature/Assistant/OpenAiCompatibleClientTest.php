<?php

namespace Tests\Feature\Assistant;

use App\Services\Assistant\AssistantServiceUnavailable;
use App\Services\Assistant\OpenAiCompatibleClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OpenAiCompatibleClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'assistant.openai_compatible.base_url' => 'http://local.test/v1',
            'assistant.openai_compatible.model' => 'qwen2.5:3b',
            'assistant.openai_compatible.api_key' => null,
            'assistant.openai_compatible.timeout' => 30,
            'assistant.openai_compatible.max_output_tokens' => 256,
            'assistant.openai_compatible.temperature' => 0.2,
        ]);
    }

    public function test_it_calls_an_openai_compatible_chat_completions_endpoint(): void
    {
        Http::fake([
            'http://local.test/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => 'Gapura dibangun pada tahun 1920 [1].',
                    ],
                ]],
            ]),
        ]);

        $messages = [
            ['role' => 'system', 'content' => 'Gunakan hanya sumber yang diberikan.'],
            ['role' => 'user', 'content' => 'Tahun berapa gapura dibangun?'],
        ];

        $answer = app(OpenAiCompatibleClient::class)->chat($messages);

        $this->assertSame('Gapura dibangun pada tahun 1920 [1].', $answer);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://local.test/v1/chat/completions'
            && $request['model'] === 'qwen2.5:3b'
            && $request['messages'] === $messages
            && $request['max_tokens'] === 256
            && $request['temperature'] === 0.2
            && $request['stream'] === false
            && ! $request->hasHeader('Authorization'));
    }

    public function test_it_sends_an_optional_api_key(): void
    {
        config(['assistant.openai_compatible.api_key' => 'local-secret']);
        Http::fake([
            'http://local.test/*' => Http::response([
                'choices' => [['message' => ['content' => 'Jawaban']]],
            ]),
        ]);

        app(OpenAiCompatibleClient::class)->chat([
            ['role' => 'user', 'content' => 'Halo'],
        ]);

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer local-secret'));
    }

    public function test_it_hides_upstream_error_details(): void
    {
        Http::fake([
            'http://local.test/*' => Http::response([
                'error' => ['message' => 'private provider detail'],
            ], 429),
        ]);

        try {
            app(OpenAiCompatibleClient::class)->chat([
                ['role' => 'user', 'content' => 'Pertanyaan uji'],
            ]);
            $this->fail('A provider error must fail closed.');
        } catch (AssistantServiceUnavailable $exception) {
            $this->assertSame('Layanan OpenAI-compatible sedang tidak tersedia. Coba lagi sebentar.', $exception->getMessage());
            $this->assertStringNotContainsString('private provider detail', $exception->getMessage());
        }
    }

    public function test_it_rejects_an_empty_base_url_without_making_a_request(): void
    {
        config(['assistant.openai_compatible.base_url' => null]);
        Http::fake();

        $this->expectException(AssistantServiceUnavailable::class);
        $this->expectExceptionMessage('Endpoint OpenAI-compatible belum dikonfigurasi.');

        try {
            app(OpenAiCompatibleClient::class)->chat([
                ['role' => 'user', 'content' => 'Pertanyaan uji'],
            ]);
        } finally {
            Http::assertNothingSent();
        }
    }
}
