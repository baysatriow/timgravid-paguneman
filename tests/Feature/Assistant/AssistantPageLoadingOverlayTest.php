<?php

namespace Tests\Feature\Assistant;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssistantPageLoadingOverlayTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_chat_has_a_collapsible_history_and_viewport_sized_transcript(): void
    {
        $response = $this->get(route('assistant.public'));

        $response->assertOk()
            ->assertSee('h-[100dvh]', false)
            ->assertSee('data-history-toggle', false)
            ->assertSee('aria-controls="public-assistant-history"', false)
            ->assertSee('aria-expanded="false"', false)
            ->assertSee('id="public-assistant-history" data-public-history', false)
            ->assertSee('data-transcript-scroll class="flex-1 min-h-0 overflow-y-auto assistant-scroll"', false)
            ->assertSee('data-chat-form', false)
            ->assertSee('Jangan masukkan NIK');
    }

    public function test_internal_chat_form_is_excluded_from_the_global_submit_overlay(): void
    {
        $user = User::create([
            'name' => 'Test Operator',
            'email' => 'assistant-overlay@example.test',
            'password' => 'password',
            'role' => 'super_admin',
        ]);

        $response = $this->actingAs($user)->get(route('assistant.internal'));

        $response->assertOk()
            ->assertSee('data-chat-form', false)
            ->assertSee('data-no-global-loading', false);
    }
}
