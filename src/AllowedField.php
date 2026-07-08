<?php

namespace Spatie\QueryBuilder;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class AllowedField
{
    protected string $name;

    /** @var Collection<int, string> */
    protected Collection $internalNames;

    /**
     * @param  string|array<int, string>|null  $internalName
     */
    public function __construct(string $name, string|array|null $internalName = null)
    {
        $this->name = $name;

        // Default the internal name(s) to the public field name so a plain
        // `AllowedField::partial('name')` maps the field onto itself.
        $this->internalNames = collect($internalName ?? $name);
    }

    public static function setFilterArrayValueDelimiter(?string $delimiter = null): void
    {
        if (isset($delimiter)) {
            QueryBuilderRequest::setFilterArrayValueDelimiter($delimiter);
        }
    }

    /**
     * @param  string|array<int, string>|null  $internalNames
     */
    public static function partial(string $name, string|array|null $internalNames = null, bool $addRelationConstraint = true, ?string $arrayValueDelimiter = null): self
    {
        static::setFilterArrayValueDelimiter($arrayValueDelimiter);

        return new static($name, $internalNames);
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return Collection<int, string>
     */
    public function getInternalNames(bool $snakeCase = false): Collection
    {
        if ($snakeCase) {
            return $this->internalNames->map(fn ($name) => Str::snake($name));
        }

        return $this->internalNames;
    }
}
