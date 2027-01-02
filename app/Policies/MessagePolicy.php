<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;

class MessagePolicy
{
    public function create(User $user, Conversation $conversation): bool
    {
        return $user->id === $conversation->user_id;
    }

    public function stream(User $user, Message $message, Conversation $conversation): bool
    {
        return $this->create($user, $conversation) && $message->conversation_id === $conversation->id;
    }
}
