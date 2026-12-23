<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

abstract class LibraryEvent implements ShouldBroadcast
{
    public function broadcastOn(): array
    {
        return [new Channel('library')];
    }

    public function broadcastAs(): string
    {
        return 'library.changed';
    }

    public function broadcastWith(): array
    {
        return ['details' => $this->details()];
    }

    protected function details(): string
    {
        return 'A book moved';
    }
}
