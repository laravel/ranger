<?php

namespace Laravel\Ranger\Collectors;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Ranger\Components\Model as ModelComponent;
use Laravel\Ranger\Support\Ignores;
use Laravel\Surveyor\Analyzed\ClassLikeResult;
use Laravel\Surveyor\Analyzer\Analyzer;
use Laravel\Surveyor\Analyzer\ModelAnalyzer;
use Laravel\Surveyor\Types\ArrayType;
use Laravel\Surveyor\Types\BoolType;
use Laravel\Surveyor\Types\ClassType;
use Laravel\Surveyor\Types\Contracts\Type as SurveyorTypeContract;
use Laravel\Surveyor\Types\Type;
use Laravel\Surveyor\Types\UnionType;
use ReflectionClass;
use Throwable;

class Models extends Collector
{
    protected Collection $modelComponents;

    /** @var array<class-string<Model>, true> */
    protected array $ignoredModels = [];

    public function __construct(protected Analyzer $analyzer)
    {
        $this->modelComponents = collect();
    }

    /**
     * @return Collection<ModelComponent>
     */
    public function collect(): Collection
    {
        $discovered = $this->inventory()->classesExtending(Model::class, 'Illuminate\Foundation\Auth\User', Pivot::class);

        foreach ($discovered as $model) {
            $this->toComponent($model);
        }

        return $this->modelComponents->values();
    }

    /**
     * @param  class-string<Model>  $model
     */
    public function get(string $model): ?ModelComponent
    {
        return $this->getCollection()->first(
            fn (ModelComponent $component) => $component->name === $model,
        );
    }

    /**
     * @param  class-string<Model>  $model
     */
    protected function toComponent(string $model): void
    {
        $result = $this->analyzer->analyzeClass($model)->result();

        if ($result === null) {
            return;
        }

        if ($result->isIgnored() || Ignores::markedClass($model)) {
            $this->ignoredModels[$model] = true;

            return;
        }

        $modelComponent = new ModelComponent($model);

        $eagerLoadRelations = $this->getModelArrayProperty($model, 'with');
        $modelComponent->setUnknownColumns($result->hasUnknownColumns());
        $modelComponent->setSnakeCaseAttributes($this->shouldSnakeCase($result));
        $modelComponent->setHidden($this->getModelArrayProperty($model, 'hidden'));
        $modelComponent->setVisible($this->getModelArrayProperty($model, 'visible'));
        $modelComponent->setAppends($this->getModelArrayProperty($model, 'appends'));

        $this->modelComponents->offsetSet($modelComponent->name, $modelComponent);
        $modelComponent->setFilePath($result->filePath());

        // Unless every column is known, a documented property may well be one of them.
        $key = $result->property((new ReflectionClass($model))->getDefaultProperties()['primaryKey'] ?? '');
        $knowsColumns = $key !== null && $key->modelAttribute && ! $result->hasUnknownColumns();

        foreach ($result->publicProperties() as $property) {
            $property = $property->column ?? $property;

            if ($property->modelAttribute || $property->fromDocBlock) {
                // An accessor outside $appends only reaches JSON when something calls append(), and a
                // property that is only documented, such as posts_count, when a query adds it.
                $isAlwaysThere = $property->appended && ($property->modelAttribute || ! $knowsColumns);
                $modelComponent->addAttribute($property->name, $isAlwaysThere ? $property->type : $property->type->optional());
            }
        }

        foreach ($result->publicMethods() as $method) {
            if ($method->isModelRelation()) {
                $returnType = $this->resolveReturnType(
                    $method->returnType(),
                    in_array($method->name(), $eagerLoadRelations)
                        || in_array(Str::snake($method->name()), $eagerLoadRelations),
                );

                if ($returnType === null) {
                    continue;
                }

                if ($returnType instanceof ArrayType && $pivot = app(ModelAnalyzer::class)->pivotShape($model, $method->name())) {
                    $returnType = (new ArrayType(array_map(fn ($related) => Type::intersection($related, $pivot), $returnType->value)))
                        ->optional($returnType->isOptional());
                }

                $modelComponent->addRelation($method->name(), $returnType);
            }
        }
    }

    /**
     * @param  class-string<Model>  $model
     * @return list<string>
     */
    protected function getModelArrayProperty(string $model, string $propertyName): array
    {
        $reflection = new ReflectionClass($model);
        $defaults = $reflection->getDefaultProperties();

        $propertyValues = [];

        if (array_key_exists($propertyName, $defaults) && is_array($defaults[$propertyName])) {
            $propertyValues = array_values(array_filter($defaults[$propertyName], 'is_string'));
        }

        $attributeClass = match ($propertyName) {
            'visible' => 'Illuminate\Database\Eloquent\Attributes\Visible',
            'hidden' => 'Illuminate\Database\Eloquent\Attributes\Hidden',
            'appends' => 'Illuminate\Database\Eloquent\Attributes\Appends',
            default => null,
        };

        $attributeValues = [];

        if ($attributeClass) {
            try {
                do {
                    $attributes = $reflection->getAttributes($attributeClass);

                    if (count($attributes) > 0) {
                        $arguments = $attributes[0]->getArguments();
                        $columns = [];

                        if (count($arguments) > 0) {
                            $firstArg = reset($arguments);

                            if (is_array($firstArg)) {
                                $columns = $firstArg;
                            } else {
                                $columns = $arguments;
                            }
                        }

                        $attributeValues = array_values(array_filter($columns, 'is_string'));

                        break;
                    }
                } while ($reflection = $reflection->getParentClass());
            } catch (Throwable) {
                // Ignore any reflection or class loading errors
            }
        }

        return array_values(array_unique(array_merge($propertyValues, $attributeValues)));
    }

    protected function shouldSnakeCase(ClassLikeResult $result): bool
    {
        $propertyName = 'snakeAttributes';

        if (! $result->hasProperty($propertyName) || ! $result->getProperty($propertyName)->type instanceof BoolType) {
            return true;
        }

        return $result->getProperty($propertyName)->type->value;
    }

    /**
     * A morphTo() reaches every model its docblock names, and can't say which without one.
     */
    protected function resolveMorphTo(?SurveyorTypeContract $related, bool $required): SurveyorTypeContract
    {
        $models = [];

        foreach ($related instanceof UnionType ? $related->types : [$related] as $model) {
            if (! $model instanceof ClassType) {
                return Type::mixed()->required($required);
            }

            if (! $this->modelComponents->offsetExists($model->value)) {
                $this->toComponent($model->value);
            }

            if (isset($this->ignoredModels[$model->value])) {
                return Type::mixed()->required($required);
            }

            $models[] = new ClassType($model->value);
        }

        return Type::union(...$models)->nullable()->required($required);
    }

    protected function resolveReturnType(SurveyorTypeContract $type, bool $required): ?SurveyorTypeContract
    {
        if (! $type instanceof ClassType) {
            return null;
        }

        $relatedModel = $type->genericTypes()['TRelatedModel'] ?? null;

        if ($type->value === MorphTo::class) {
            return $this->resolveMorphTo($relatedModel, $required);
        }

        if (! $relatedModel || ! $relatedModel instanceof ClassType) {
            return null;
        }

        if (! $this->modelComponents->offsetExists($relatedModel->value)) {
            $this->toComponent($relatedModel->value);
        }

        // The related model is not being generated, so there is no type left
        // for the relation to point at.
        if (isset($this->ignoredModels[$relatedModel->value])) {
            return null;
        }

        $collectionRelations = [
            BelongsToMany::class,
            HasMany::class,
            HasManyThrough::class,
            MorphMany::class,
            MorphToMany::class,
        ];

        if (in_array($type->value, $collectionRelations)) {
            return (new ArrayType([$relatedModel]))->required($required);
        }

        $maybeCollectionRelation = [
            MorphOneOrMany::class,
            HasOneOrMany::class,
            HasOneOrManyThrough::class,
        ];

        if (in_array($type->value, $maybeCollectionRelation)) {
            return Type::union(new ClassType($type->value), new ArrayType([$relatedModel]))->nullable()->required($required);
        }

        return $relatedModel->nullable()->required($required);
    }
}
