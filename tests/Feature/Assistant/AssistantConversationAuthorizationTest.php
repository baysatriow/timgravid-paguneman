<?php

namespace Tests\Feature\Assistant;

use App\Models\AssistantConversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AssistantConversationAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_internal_conversation_owner_can_delete_their_conversation(): void
    {
        $user = User::create([
            'name' => 'Test Operator',
            'email' => 'assistant-owner@example.test',
            'password' => 'password',
            'role' => 'super_admin',
        ]);
        $conversation = AssistantConversation::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'audience' => 'internal',
            'title' => 'Percakapan uji',
        ]);

        $response = $this->actingAs($user)
            ->deleteJson(route('assistant.internal.history.delete', $conversation->uuid));

        $response->assertNoContent();
        $this->assertDatabaseMissing('assistant_conversations', ['id' => $conversation->id]);
    }
}
