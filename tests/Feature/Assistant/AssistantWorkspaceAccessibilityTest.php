<?php

namespace Tests\Feature\Assistant;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssistantWorkspaceAccessibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_and_internal_workspaces_wrap_prompts_and_size_controls(): void
    {
        $user = User::create([
            'name' => 'Test Operator',
            'email' => 'assistant-accessibility@example.test',
            'password' => 'password',
            'role' => 'super_admin',
        ]);

        foreach ([
            $this->get(route('assistant.public')),
            $this->actingAs($user)->get(route('assistant.internal')),
        ] as $response) {
            $response->assertOk()
                ->assertSee('data-prompts class="flex flex-wrap', false)
                ->assertDontSee('flex-nowrap overflow-x-auto', false)
                ->assertSee('min-width: 44px;', false)
                ->assertSee('min-height: 44px;', false)
                ->assertSee('font-size: 0.875rem;', false);
        }
    }
}
