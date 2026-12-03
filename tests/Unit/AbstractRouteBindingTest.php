<?php

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;
use Laravel\Ranger\Support\RouteParameter;
use Laravel\Surveyor\Types\Type;

// Route parameters type-hinted with an abstract class or interface and resolved by an
// explicit Route::bind() (e.g. Statamic Runway's `Model $model`). See laravel/wayfinder#269.

function abstractBindingParameter(callable $route): ReflectionParameter
{
    return (new ReflectionFunction($route))->getParameters()[0];
}

describe('abstract route bindings', function () {
    it('falls back to the default types for abstract parameters', function () {
        $model = new RouteParameter('record', false, null, null, abstractBindingParameter(fn (Model $record) => null));
        $slugged = new RouteParameter('record', false, 'slug', null, abstractBindingParameter(fn (Model $record) => null));
        $interface = new RouteParameter('item', false, null, null, abstractBindingParameter(fn (AbstractBindingRoutable $item) => null));

        expect($model->types)->toEqual([Type::string(), Type::number()]);
        expect($model->key)->toBeNull();

        expect($slugged->types)->toEqual([Type::string(), Type::number()]);
        expect($slugged->key)->toBe('slug');

        expect($interface->types)->toEqual([Type::string(), Type::number()]);
        expect($interface->key)->toBeNull();
    });

    it('still throws when a model fails to resolve', function () {
        new RouteParameter('broken', false, null, null, abstractBindingParameter(fn (AbstractBindingBrokenRecord $broken) => null));
    })->throws(BindingResolutionException::class, AbstractBindingMissingService::class);
});

interface AbstractBindingRoutable extends UrlRoutable
{
    //
}

interface AbstractBindingMissingService
{
    //
}

class AbstractBindingBrokenRecord extends Model
{
    protected static function booted(): void
    {
        // A genuine app misconfiguration: the model can't boot because a service isn't bound.
        app(AbstractBindingMissingService::class);
    }
}
