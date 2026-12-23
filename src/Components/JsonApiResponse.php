<?php

namespace Laravel\Ranger\Components;

use Laravel\Surveyor\Types\Contracts\Type;

class JsonApiResponse
{
    public function __construct(
        public readonly string $resourceClass,
        public readonly array $attributes,
        public readonly array $relationships,
        public readonly array|Type $links,
        public readonly array $meta,
        public readonly bool $isCollection,
        public readonly array $additional = [],
    ) {
        //
    }
}
