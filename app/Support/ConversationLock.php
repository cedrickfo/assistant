<?php

namespace App\Support;

use App\Models\Conversation;
use RuntimeException;

/**
 * All PHP workers must share this directory. The OS releases the lock on process exit.
 */
final class ConversationLock
{
    /** @param resource $handle */
    private function __construct(private mixed $handle) {}

    public static function acquire(Conversation $conversation): ?self
    {
        $path = storage_path('framework/cache/chat-'.app()->environment().'-'.$conversation->id.'.lock');
        $handle = fopen($path, 'c');
        if ($handle === false) {
            throw new RuntimeException('Impossible d’ouvrir le verrou de la conversation.');
        }

        if (! flock($handle, LOCK_EX | LOCK_NB, $busy)) {
            fclose($handle);
            if (! $busy) {
                throw new RuntimeException('Impossible de verrouiller la conversation.');
            }

            return null;
        }

        return new self($handle);
    }

    public function release(): void
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    public function __destruct()
    {
        $this->release();
    }
}
