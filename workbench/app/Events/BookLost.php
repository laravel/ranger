<?php

namespace App\Events;

class BookLost extends LibraryEvent
{
    public function broadcastAs(): string
    {
        return 'book.lost';
    }

    protected function details(): string
    {
        return 'A book is missing';
    }
}
