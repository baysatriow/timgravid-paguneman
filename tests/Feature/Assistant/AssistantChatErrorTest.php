<?php

namespace Tests\Feature\Assistant;

use App\Models\User;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AssistantChatErrorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'assistant.enabled' => true,
        ]);
    }

    public function test_invalid_chat_input_returns_indonesian_json_for_both_audiences(): void
    {
        foreach (['/asisten-ai/chat', '/app/asisten-ai/chat'] as $path) {
            $this->actingAs(new User(['role' => 'super_admin']))
                ->postJson($path, ['message' => ''])
                ->assertStatus(422)
                ->assertExactJson(['message' => 'Pesan atau ID percakapan tidak valid. Periksa kembali masukan Anda.']);
        }
    }

    public function test_public_chat_rate_limit_returns_indonesian_json_and_retry_header(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/asisten-ai/chat', [])->assertStatus(422);
        }

        $this->postJson('/asisten-ai/chat', [])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertExactJson(['message' => 'Terlalu banyak permintaan. Silakan coba lagi nanti.']);
    }

    public function test_chat_exceptions_are_safe_even_with_debug_enabled(): void
    {
        config(['app.debug' => true]);

        foreach (['/asisten-ai/chat', '/app/asisten-ai/chat'] as $path) {
            Route::post($path, function () {
                throw new \RuntimeException('Sensitive /private/path.php stack trace');
            });

            $response = $this->post($path)
                ->assertStatus(500)
                ->assertExactJson(['message' => 'Terjadi kesalahan. Silakan coba lagi nanti.']);

            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
    }

    public function test_expired_csrf_session_returns_indonesian_json_for_both_chat_routes(): void
    {
        foreach (['/asisten-ai/chat', '/app/asisten-ai/chat'] as $path) {
            Route::post($path, function () {
                throw new TokenMismatchException;
            });

            $this->post($path)
                ->assertStatus(419)
                ->assertExactJson(['message' => 'Sesi Anda telah berakhir. Muat ulang halaman dan coba lagi.']);
        }
    }

    public function test_other_routes_and_statuses_keep_their_existing_error_responses(): void
    {
        Route::post('/asisten-ai/chat', fn () => abort(403, 'Forbidden test'));
        Route::post('/other', fn () => abort(429, 'Other route'));

        $this->postJson('/asisten-ai/chat')->assertStatus(403)->assertJsonPath('message', 'Forbidden test');
        $this->postJson('/other')->assertStatus(429)->assertJsonPath('message', 'Other route');
    }
}
