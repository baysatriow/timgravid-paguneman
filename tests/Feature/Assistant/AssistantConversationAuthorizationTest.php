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

    public function test_an_internal_conversation_owner_can_clear_all_their_conversations(): void
    {
        $user = User::create([
            'name' => 'Test Operator',
            'email' => 'assistant-owner2@example.test',
            'password' => 'password',
            'role' => 'super_admin',
        ]);
        $conversation1 = AssistantConversation::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'audience' => 'internal',
            'title' => 'Percakapan uji 1',
        ]);
        $conversation2 = AssistantConversation::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'audience' => 'internal',
            'title' => 'Percakapan uji 2',
        ]);

        $response = $this->actingAs($user)
            ->deleteJson(route('assistant.internal.history.clear'));

        $response->assertNoContent();
        $this->assertDatabaseMissing('assistant_conversations', ['id' => $conversation1->id]);
        $this->assertDatabaseMissing('assistant_conversations', ['id' => $conversation2->id]);
    }

    public function test_an_internal_conversation_owner_can_rename_their_conversation(): void
    {
        $user = User::create([
            'name' => 'Test Operator',
            'email' => 'assistant-rename@example.test',
            'password' => 'password',
            'role' => 'super_admin',
        ]);
        $conversation = AssistantConversation::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'audience' => 'internal',
            'title' => 'Judul lama',
        ]);

        $response = $this->actingAs($user)
            ->patchJson(route('assistant.internal.history.rename', $conversation->uuid), [
                'title' => 'Rekap Blok Makam Desember',
            ]);

        $response->assertOk()
            ->assertJsonPath('conversation.title', 'Rekap Blok Makam Desember');
        $this->assertDatabaseHas('assistant_conversations', [
            'id' => $conversation->id,
            'title' => 'Rekap Blok Makam Desember',
        ]);
    }
}
