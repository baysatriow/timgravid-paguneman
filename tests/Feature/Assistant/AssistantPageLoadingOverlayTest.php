<?php

namespace Tests\Feature\Assistant;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssistantPageLoadingOverlayTest extends TestCase
{
    use RefreshDatabase;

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
