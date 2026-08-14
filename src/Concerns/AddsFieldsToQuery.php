<?php

namespace Spatie\QueryBuilder\Concerns;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\QueryBuilder\AllowedField;
use Spatie\QueryBuilder\Exceptions\AllowedFieldsMustBeCalledBeforeAllowedIncludes;
use Spatie\QueryBuilder\Exceptions\InvalidFieldQuery;
use Spatie\QueryBuilder\Exceptions\UnknownIncludedFieldsQuery;

trait AddsFieldsToQuery
{
    public ?Collection $allowedFields = null;

    public function allowedFields(AllowedField|string ...$fields): static
    {
        if ($this->allowedIncludes instanceof Collection) {
            throw new AllowedFieldsMustBeCalledBeforeAllowedIncludes;
        }

        $this->allowedFields = collect($fields)->map(function ($field) {
            if ($field instanceof AllowedField) {
                return $field;
            }

            return AllowedField::partial($field);
        });

        $this->ensureAllFieldsExist();

        $this->addRequestedModelFieldsToQuery();

        return $this;
    }

    protected function addRequestedModelFieldsToQuery(): void
    {
        $modelTableName = $this->getModel()->getTable();

        // The requested-fields collection is keyed by (converted) table name,
        // so look it up with the same conversion strategy while keeping the real
        // table name for the SELECT prefix.
        $lookupTableName = $modelTableName;

        if (config('query-builder.convert_relation_table_name_strategy', false) === 'camelCase') {
            $lookupTableName = Str::camel($modelTableName);
        }

        if (config('query-builder.convert_relation_table_name_strategy', false) === 'snake_case') {
            $lookupTableName = Str::snake($modelTableName);
        }

        $fields = $this->request->fields();

        $requestFields = $fields->get($lookupTableName, $fields->get('_', []));
        $requestFields = is_array($requestFields) ? $requestFields : [];

        if (empty($requestFields)) {
            // No fields requested for this model: leave the query selecting all columns.
            return;
        }

        $modelFields = $this->allowedFields->mapWithKeys(function (AllowedField $field) {
            return [
                $field->getName() => $field->getInternalNames(config('query-builder.convert_field_names_to_snake_case', false))->toArray(),
            ];
        });

        // Only keep the allowed fields that were actually requested.
        $modelFields = $modelFields->filter(function ($internalNames, $name) use ($requestFields) {
            return in_array($name, $requestFields, true);
        })->toArray();

        if (empty($modelFields)) {
            return;
        }

        // Flatten the internal names of the requested fields.
        $modelFields = array_unique(array_merge(...array_values($modelFields)));

        // Prepend the fields with the table name
        $prependedFields = $this->prependFieldsWithTableName($modelFields, $modelTableName);

        $this->select($prependedFields);
    }

    public function getRequestedFieldsForRelatedTable(string $relation, ?string $tableName = null): array
    {
        // Build list of possible table names to check
        $possibleRelatedNames = [];

        // Original table name conversion logic
        $possibleRelatedNames[] = config('query-builder.convert_relation_names_to_snake_case_plural', true)
            ? Str::plural(Str::snake($relation))
            : $relation;

        // New strategy-based conversions
        $strategy = config('query-builder.convert_relation_table_name_strategy', false);
        if ($tableName) {
            if ($strategy === 'snake_case') {
                $possibleRelatedNames[] = Str::snake($tableName);
            } elseif ($strategy === 'camelCase') {
                $possibleRelatedNames[] = Str::camel($tableName);
            } elseif ($strategy === 'none') {
                $possibleRelatedNames[] = $tableName;
            }
        }

        // Get fields with potential snake_case conversion
        $fields = $this->request->fields();

        if (config('query-builder.convert_field_names_to_snake_case', false)) {
            $fields = $fields->mapWithKeys(fn ($fields, $table) => [
                $table => collect($fields)->map(fn ($field) => Str::snake($field)),
            ]);
        }

        // Find fields for any of the possible table names. Use a separate loop
        // variable so the real related table name in $tableName (used below for
        // prefixing the SELECT) is not overwritten by the matched request key.
        $matchedFields = null;
        foreach ($possibleRelatedNames as $possibleRelatedName) {
            if ($fields->has($possibleRelatedName)) {
                $matchedFields = $fields->get($possibleRelatedName);

                break;
            }
        }

        if (! $matchedFields) {
            return [];
        }

        // fields() values are plain arrays; snake-case conversion above may wrap
        // them in a Collection, so normalize either shape to an array.
        $matchedFields = $matchedFields instanceof Collection
            ? $matchedFields->toArray()
            : (array) $matchedFields;

        // Validate against allowed fields as in original implementation
        if (! $this->allowedFields instanceof Collection) {
            throw new UnknownIncludedFieldsQuery($matchedFields);
        }

        // Prepend table name if provided (from new implementation)
        if ($tableName !== null) {
            $matchedFields = $this->prependFieldsWithTableName($matchedFields, $tableName);
        }

        return $matchedFields;
    }

    /**
     * Validates that all requested fields are allowed for the model.
     *
     * @throws InvalidFieldQuery If any requested field is not configured as allowed.
     */
    protected function ensureAllFieldsExist(): void
    {
        $modelTable = $this->getModel()->getTable();

        // Flatten the table-keyed requested fields into fully-qualified "table.field"
        // names so they can be compared against the (also prepended) allowed fields.
        $requestedFields = $this->request->fields()
            ->map(function (array $tableFields, $model) use ($modelTable) {
                return $this->prependFieldsWithTableName($tableFields, $model === '_' ? $modelTable : (string) $model);
            })
            ->flatten()
            ->unique();

        $allowedFields = $this->allowedFields
            ->map(fn (AllowedField $field) => $this->prependField($field->getName()));

        $unknownFields = $requestedFields->diff($allowedFields);

        if ($unknownFields->isNotEmpty()) {
            throw InvalidFieldQuery::fieldsNotAllowed(
                $unknownFields->map(fn (string $field) => Str::afterLast($field, '.')),
                $this->allowedFields->map(fn (AllowedField $field) => $field->getName()),
            );
        }
    }

    protected function prependFieldsWithTableName(array $fields, string $tableName): array
    {
        return array_map(function ($field) use ($tableName) {
            return $this->prependField($field, $tableName);
        }, $fields);
    }

    protected function prependField(string $field, ?string $table = null): string
    {
        if (! $table) {
            $table = $this->getModel()->getTable();
        }

        if (Str::contains($field, '.')) {
            // Already prepended
            return $field;
        }

        return "{$table}.{$field}";
    }

    /**
     * @return Collection<int, AllowedField>|null
     */
    public function getAllowedFields(): ?Collection
    {
        return $this->allowedFields;
    }
}
