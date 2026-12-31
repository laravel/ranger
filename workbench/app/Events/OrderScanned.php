<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

final class OrderScanned implements ShouldBroadcast
{
    private function __construct(public string $tag)
    {
        //
    }

    public static function forTag(string $tag): self
    {
        return new self($tag);
    }

    public function broadcastOn(): Channel
    {
        return new Channel('orders');
    }
}
