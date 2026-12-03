<?php

namespace Laravel\Ranger\Support;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Model;
use Laravel\Surveyor\Analyzer\Analyzer;
use Laravel\Surveyor\Types\Contracts\Type as TypeContract;
use ReflectionClass;

class RouteBindingResolver
{
    protected static $booted = [];

    protected static $analyzed = [];

    /**
     * @return array{0: TypeContract|null, 1: string|null}
     */
    public static function resolveTypeAndKey(string $routable, $key): array
    {
        try {
            $booted = self::$booted[$routable] ??= app($routable);
        } catch (BindingResolutionException $e) {
            if (self::isUnboundAbstraction($routable)) {
                return [null, $key];
            }

            throw $e;
        }

        $key ??= $booted->getRouteKeyName();

        if (! $booted instanceof Model) {
            return [null, $key];
        }

        $result = self::$analyzed[$routable] ??= app(Analyzer::class)->analyzeClass($routable)->result();

        if ($result === null || ! $result->hasProperty($key)) {
            return [null, $key];
        }

        return [$result->getProperty($key)->type, $key];
    }

    /**
     * Whether the type-hint is an interface or abstract class (e.g. `Model $model`) that the
     * container has no binding for. Such a parameter is resolved by an explicit Route::bind(),
     * so its concrete model, and therefore its route key, can't be known here.
     */
    protected static function isUnboundAbstraction(string $routable): bool
    {
        $type = new ReflectionClass($routable);

        $isAbstraction = $type->isInterface() || $type->isAbstract();
        $hasBinding = app()->bound($routable);

        return $isAbstraction && ! $hasBinding;
    }
}
