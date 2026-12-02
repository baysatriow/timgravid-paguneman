<?php

namespace App\Policies;

use App\Models\AssistantConversation;
use App\Models\User;

class AssistantConversationPolicy
{
    public function view(User $user, AssistantConversation $conversation): bool
    {
        return $conversation->audience === 'internal' && (int) $conversation->user_id === (int) $user->id;
    }

    public function update(User $user, AssistantConversation $conversation): bool
    {
        return $this->view($user, $conversation);
    }

    public function delete(User $user, AssistantConversation $conversation): bool
    {
        return $this->view($user, $conversation);
    }
}
