<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property int $id
 * @property string $name
 * @property int $books_count
 */
class Shelf extends Furniture
{
    /**
     * @return MorphTo<Post|User, $this>
     */
    public function keeper(): MorphTo
    {
        return $this->morphTo();
    }

    public function location(): MorphTo
    {
        return $this->morphTo();
    }
}
