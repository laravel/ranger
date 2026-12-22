<?php

namespace Laravel\Ranger\Components;

use Laravel\Surveyor\Types\Contracts\Type;

class JsonResponse
{
    public function __construct(
        public readonly array|Type $data,
    ) {
        //
    }
}
