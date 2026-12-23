<?php

namespace Laravel\Ranger\Collectors;

use Illuminate\Support\Collection;
use Inertia\Middleware;
use Laravel\Ranger\Components\InertiaSharedData as SharedDataComponent;
use Laravel\Surveyor\Analyzer\Analyzer;
use Laravel\Surveyor\Types\ArrayType;
use Laravel\Surveyor\Types\BoolType;
use Laravel\Surveyor\Types\Type;
use Laravel\Surveyor\Types\UnionType;

class InertiaSharedData extends Collector
{
    public function __construct(protected Analyzer $analyzer)
    {
        //
    }

    /**
     * @return Collection<SharedDataComponent>
     */
    public function collect(): Collection
    {
        $middleware = collect($this->inventory()->classesExtending('Inertia\\Middleware'))->map($this->processSharedData(...));
        $elsewhere = $this->sharedElsewhere();

        if ($elsewhere === null) {
            return $middleware;
        }

        return $middleware
            ->whenEmpty(fn ($none) => $none->push(new SharedDataComponent(new ArrayType([]))))
            ->map(fn (SharedDataComponent $shared) => new SharedDataComponent($this->addSometimes($shared->data, $elsewhere), $shared->withAllErrors));
    }

    /**
     * What the application shares by calling Inertia::share() itself. Nothing
     * says which pages those calls run for, so any page may have the props.
     */
    protected function sharedElsewhere(): ?ArrayType
    {
        $shared = null;

        foreach ($this->inventory()->classesSharingInertiaProps() as $class) {
            foreach ($this->analyzer->analyzeClass($class)->result()?->methods() ?? [] as $method) {
                if ($props = $method->sharedProps()) {
                    $shared = $shared === null
                        ? $this->addSometimes(new ArrayType([]), $props)
                        : $this->addSometimes($shared, $props);
                }
            }
        }

        return $shared;
    }

    protected function addSometimes(ArrayType $data, ArrayType $extra): ArrayType
    {
        $value = $data->value;

        foreach ($extra->value as $key => $type) {
            $known = $value[$key] ?? null;

            $value[$key] = match (true) {
                $known === null => (clone $type)->optional(),
                $known instanceof ArrayType && $type instanceof ArrayType => $this->addSometimes($known, $type)->optional($known->isOptional()),
                default => (clone Type::either($known, $type))->optional($known->isOptional()),
            };
        }

        return (new ArrayType($value))->withUnknownKeys($data->hasUnknownKeys() || $extra->hasUnknownKeys());
    }

    /**
     * @param  class-string<Middleware>  $class
     */
    protected function processSharedData(string $class): SharedDataComponent
    {
        $result = $this->analyzer->analyzeClass($class)->result();

        if (! $result->hasMethod('share')) {
            return new SharedDataComponent(new ArrayType([]));
        }

        $data = $result->getMethod('share')->returnType();

        if ($data instanceof UnionType) {
            $finalArray = [];

            foreach ($data->types as $type) {
                if ($type instanceof ArrayType) {
                    foreach ($type->value as $key => $value) {
                        $finalArray[$key] ??= [];
                        $finalArray[$key][] = $value;
                    }
                }
            }

            foreach ($finalArray as $key => $values) {
                $finalArray[$key] = Type::union(...$values);
            }

            $data = new ArrayType($finalArray);
        }

        if (! $data instanceof ArrayType) {
            $data = (new ArrayType([]))->withUnknownKeys();
        }

        $once = $result->hasMethod('shareOnce') ? $result->getMethod('shareOnce')?->returnType() : null;

        if ($once instanceof ArrayType) {
            $data = (new ArrayType([...$data->value, ...$once->value]))->withUnknownKeys($data->hasUnknownKeys() || $once->hasUnknownKeys());
        }

        // Inertia types `errors` itself, from the setting below.
        if (array_key_exists('errors', $data->value)) {
            $data = (new ArrayType(array_diff_key($data->value, ['errors' => true])))->withUnknownKeys($data->hasUnknownKeys());
        }

        $withAllErrors = $result->hasProperty('withAllErrors')
            && $result->getProperty('withAllErrors')->type instanceof BoolType
            && $result->getProperty('withAllErrors')->type->value === true;

        return new SharedDataComponent($data, $withAllErrors);
    }
}
