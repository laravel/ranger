<?php

use Laravel\Ranger\Collectors\Routes;
use Laravel\Ranger\Components\JsonApiResponse;
use Laravel\Ranger\Components\JsonResponse;
use Laravel\Ranger\Components\ResourceResponse;
use Laravel\Ranger\Components\Route;
use Laravel\Surveyor\Types\ArrayType;

beforeEach(function () {
    $this->routes = app(Routes::class)->collect();
});

function ranger_route(string $name): Route
{
    return test()->routes->first(fn (Route $r) => $r->name() === $name);
}

describe('resource responses', function () {
    it('captures Eloquent API resources', function () {
        $route = ranger_route('resources.users.show');
        $responses = $route->possibleResponses();

        expect($responses)->toHaveCount(1);
        expect($responses[0])->toBeInstanceOf(ResourceResponse::class);
        expect($responses[0]->resourceClass)->toBe('App\\Http\\Resources\\UserResource');
        expect($responses[0]->isCollection)->toBeFalse();
        expect($responses[0]->wrap)->toBe('data');
        expect(array_keys($responses[0]->data))->toEqual(['id', 'name', 'email']);
    });

    it('captures Eloquent API resource collections', function () {
        $route = ranger_route('resources.users.index');
        $responses = $route->possibleResponses();

        expect($responses)->toHaveCount(1);
        expect($responses[0])->toBeInstanceOf(ResourceResponse::class);
        expect($responses[0]->resourceClass)->toBe('App\\Http\\Resources\\UserResource');
        expect($responses[0]->isCollection)->toBeTrue();
    });

    it('keeps a note that a resource may send keys it does not name', function () {
        $data = ranger_route('resources.users.tagged')->possibleResponses()[0]->data;

        expect($data)->toBeInstanceOf(ArrayType::class)
            ->and($data->keys())->toContain('name')
            ->and($data->hasUnknownKeys())->toBeTrue();
    });

    it('does not duplicate Eloquent resource responses when the controller declares JsonResource as the return type', function () {
        $route = ranger_route('resources.users.show-as-base');
        $responses = $route->possibleResponses();

        expect($responses)->toHaveCount(1);
        expect($responses[0])->toBeInstanceOf(ResourceResponse::class);
        expect($responses[0]->resourceClass)->toBe('App\\Http\\Resources\\UserResource');
    });

    it('captures JSON:API resource responses', function () {
        $route = ranger_route('resources.users.json-api');
        $responses = $route->possibleResponses();

        expect($responses)->toHaveCount(1);
        expect($responses[0])->toBeInstanceOf(JsonApiResponse::class);
        expect($responses[0]->resourceClass)->toBe('App\\Http\\Resources\\UserJsonApiResource');
        expect($responses[0]->isCollection)->toBeFalse();
        expect(array_keys($responses[0]->attributes))->toEqual(['name', 'email']);
        expect(array_keys($responses[0]->additional))->toEqual(['version']);
    });

    it('captures arrayable DTOs as JSON responses', function () {
        $route = ranger_route('resources.checkout');
        $responses = $route->possibleResponses();

        expect($responses)->toHaveCount(1);
        expect($responses[0])->toBeInstanceOf(JsonResponse::class);
        expect(array_keys($responses[0]->data))->toEqual(['total', 'currency']);
    });

    it('ignores classes that are not arrayable', function () {
        $route = ranger_route('resources.plain');

        expect($route->possibleResponses())->toBe([]);
    });
});
