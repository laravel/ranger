<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaggedUserResource extends JsonResource
{
    /** @param  array<string, mixed>  $tags */
    public function __construct($resource, protected array $tags = [])
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return ['name' => 'Ada', ...$this->tags];
    }
}
