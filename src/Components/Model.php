<?php

namespace Laravel\Ranger\Components;

use Laravel\Ranger\Concerns\HasFilePath;
use Laravel\Surveyor\Types\Contracts\Type;
use Laravel\Surveyor\Types\Type as Types;

class Model
{
    use HasFilePath;

    /**
     * @var array<string, Type>
     */
    protected array $attributes = [];

    /**
     * @var array<string, Type>
     */
    protected array $relations = [];

    /**
     * @var list<string>
     */
    protected array $hidden = [];

    /**
     * @var list<string>
     */
    protected array $visible = [];

    /**
     * @var list<string>
     */
    protected array $appends = [];

    protected bool $snakeCaseAttributes = true;

    protected bool $unknownColumns = false;

    public function __construct(public readonly string $name)
    {
        //
    }

    public function setUnknownColumns(bool $unknownColumns): void
    {
        $this->unknownColumns = $unknownColumns;
    }

    /**
     * Whether the model's table couldn't be read, so that it has more
     * attributes than the ones listed here.
     */
    public function hasUnknownColumns(): bool
    {
        return $this->unknownColumns;
    }

    public function setSnakeCaseAttributes(bool $snakeCaseAttributes): void
    {
        $this->snakeCaseAttributes = $snakeCaseAttributes;
    }

    public function snakeCaseAttributes(): bool
    {
        return $this->snakeCaseAttributes;
    }

    /**
     * @return array<string, Type>
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /**
     * @return array<string, Type>
     */
    public function getRelations(): array
    {
        return $this->relations;
    }

    public function addAttribute(string $name, Type $type): void
    {
        $this->attributes[$name] = $type;
    }

    public function addRelation(string $name, Type $type): void
    {
        $this->relations[$name] = $type;
    }

    /**
     * @param  list<string>  $hidden
     */
    public function setHidden(array $hidden): void
    {
        $this->hidden = $hidden;
    }

    /**
     * @return list<string>
     */
    public function getHidden(): array
    {
        return $this->hidden;
    }

    /**
     * @param  list<string>  $visible
     */
    public function setVisible(array $visible): void
    {
        $this->visible = $visible;
    }

    /**
     * @return list<string>
     */
    public function getVisible(): array
    {
        return $this->visible;
    }

    /**
     * @param  list<string>  $appends
     */
    public function setAppends(array $appends): void
    {
        $this->appends = $appends;
    }

    /**
     * @return list<string>
     */
    public function getAppends(): array
    {
        return $this->appends;
    }

    /**
     * Attributes and relations filtered through Eloquent's $visible/$hidden
     * serialization rules. $visible acts as a whitelist when non-empty;
     * otherwise $hidden removes the listed keys.
     *
     * @return array<string, Type>
     */
    public function visibleProperties(): array
    {
        $properties = $this->attributes;

        foreach ($this->relations as $name => $relation) {
            // A loaded relation takes the place of a column with the same name.
            $properties[$name] = isset($properties[$name])
                ? Types::either($properties[$name]->required(), $relation->required())->optional($properties[$name]->isOptional() && $relation->isOptional())
                : $relation;
        }

        if ($this->visible !== []) {
            return array_intersect_key($properties, array_flip($this->visible));
        }

        if ($this->hidden !== []) {
            return array_diff_key($properties, array_flip($this->hidden));
        }

        return $properties;
    }
}
