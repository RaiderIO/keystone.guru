<?php

namespace App\Events;

use Override;

class UserColorChangedEvent extends ContextEvent
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function broadcastWith(): array
    {
        $result = parent::broadcastWith();

        return array_merge($result, [
            'color' => $result['user']['color'],
        ]);
    }

    public function broadcastAs(): string
    {
        return 'user-color-changed';
    }
}
