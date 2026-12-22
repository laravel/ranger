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
        $discovered = $this->inventory()->classesExtending('Inertia\\Middleware');

        return collect($discovered)->map($this->processSharedData(...));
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

        // Inertia types `errors` itself, from the setting below.
        if ($data instanceof ArrayType && array_key_exists('errors', $data->value)) {
            $data = (new ArrayType(array_diff_key($data->value, ['errors' => true])))->withUnknownKeys($data->hasUnknownKeys());
        }

        $withAllErrors = $result->hasProperty('withAllErrors')
            && $result->getProperty('withAllErrors')->type instanceof BoolType
            && $result->getProperty('withAllErrors')->type->value === true;

        return new SharedDataComponent($data, $withAllErrors);
    }
}
