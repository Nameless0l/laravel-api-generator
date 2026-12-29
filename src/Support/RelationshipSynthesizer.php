<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use nameless\CodeGenerator\Exceptions\CodeGeneratorException;
use nameless\CodeGenerator\ValueObjects\EntityDefinition;
use nameless\CodeGenerator\ValueObjects\RelationshipDefinition;

/**
 * Declaring one side of a relation in a schema, Mermaid or class_data.json
 * source is enough: the missing side is synthesized here, mirroring what
 * DatabaseIntrospector already does for introspected schemas. Synthesizing
 * belongsTo from a declared hasMany or hasOne is what puts the FK column in
 * the child migration.
 */
class RelationshipSynthesizer
{
    /**
     * @param  Collection<int, EntityDefinition>  $entities
     * @return Collection<int, EntityDefinition>
     */
    public static function addInverses(Collection $entities): Collection
    {
        /** @var array<string, array<int, RelationshipDefinition>> $added */
        $added = [];
        $byName = $entities->keyBy(fn (EntityDefinition $e) => $e->name);

        foreach ($entities as $entity) {
            foreach ($entity->relationships as $relation) {
                $target = $byName->get($relation->relatedModel);
                if ($target === null || $relation->isPolymorphic()) {
                    continue;
                }

                $inverse = self::inverseFor($entity->name, $relation);
                if ($inverse === null) {
                    continue;
                }

                $types = $inverse->type === 'oneToMany' ? ['oneToMany', 'oneToOne'] : [$inverse->type];
                if (self::hasRelationTo($target, $types, $entity->name)
                    || self::roleTaken($target, $added[$target->name] ?? [], $inverse->role)) {
                    continue;
                }

                $added[$target->name][] = $inverse;
            }
        }

        if ($added === []) {
            return $entities;
        }

        return $entities->map(function (EntityDefinition $entity) use ($added) {
            if (! isset($added[$entity->name])) {
                return $entity;
            }

            return new EntityDefinition(
                name: $entity->name,
                fields: $entity->fields,
                relationships: $entity->relationships->concat($added[$entity->name]),
                parent: $entity->parent,
                options: $entity->options
            );
        });
    }

    /**
     * When a relation targets an entity with a custom primary key, the FK
     * column name, its type and the referenced column must all follow it.
     * A hasMany or hasOne then takes the FK of the belongsTo that points back at it.
     *
     * @param  Collection<int, EntityDefinition>  $entities
     * @return Collection<int, EntityDefinition>
     */
    public static function resolveRelatedKeys(Collection $entities): Collection
    {
        return self::pairInverseForeignKeys(self::followMorphParents(self::followCustomPrimaryKeys($entities)));
    }

    /**
     * A relation writes its own columns, so a field of the same name leaves the
     * entity. That of a foreign key only says whether the relation is optional.
     *
     * @param  Collection<int, EntityDefinition>  $entities  with their related keys resolved
     * @return array{Collection<int, EntityDefinition>, array<int, array{code: string, message: string}>} the entities, then the warnings
     */
    public static function absorbForeignKeyFields(Collection $entities, string $source): array
    {
        $warnings = [];

        $entities = $entities->map(function (EntityDefinition $entity) use ($source, &$warnings) {
            $fields = $entity->fields->keyBy('name');

            $relationships = $entity->relationships->map(function (RelationshipDefinition $rel) use ($entity, $source, $fields, &$warnings) {
                foreach ($rel->getColumnNames() as $column) {
                    $field = $fields->pull($column);
                    if ($field === null) {
                        continue;
                    }

                    if ($field->isPrimary()) {
                        throw CodeGeneratorException::invalidSchema($source, "relation '{$entity->name}.{$rel->role}': its foreign key '{$field->name}' cannot also be the primary key");
                    }

                    if ($field->unique || $field->default !== null || $field->validationRules !== [] || $field->isEnum()) {
                        $warnings[] = [
                            'code' => 'foreign_key_field',
                            'message' => "{$entity->name}.{$field->name}: the relation '{$rel->role}' creates this column, only 'nullable' was kept from the field",
                        ];
                    }

                    if ($field->nullable && $rel->requiresForeignKey()) {
                        $rel = $rel->with(['nullable' => true]);
                    }
                }

                // Required, no first row could ever exist.
                return $rel->requiresForeignKey() && $rel->relatedModel === $entity->name ? $rel->with(['nullable' => true]) : $rel;
            });

            return new EntityDefinition($entity->name, $fields->values(), $relationships, $entity->parent, $entity->options);
        });

        return [$entities, $warnings];
    }

    /**
     * @param  Collection<int, EntityDefinition>  $entities
     * @return Collection<int, EntityDefinition>
     */
    private static function pairInverseForeignKeys(Collection $entities): Collection
    {
        $byName = $entities->keyBy(fn (EntityDefinition $e) => $e->name);

        return $entities->map(function (EntityDefinition $entity) use ($byName) {
            $changed = false;
            $relationships = $entity->relationships->map(function (RelationshipDefinition $rel) use ($entity, $byName, &$changed) {
                if (! in_array($rel->type, ['oneToMany', 'oneToOne'], true) || $rel->foreignKey !== null) {
                    return $rel;
                }

                $backReferences = $byName->get($rel->relatedModel)?->relationships
                    ->filter(fn (RelationshipDefinition $back) => $back->type === 'manyToOne' && $back->relatedModel === $entity->name);

                if ($backReferences === null || $backReferences->count() !== 1) {
                    return $rel;
                }

                $changed = true;

                return $rel->with(['foreignKey' => $backReferences->first()?->getForeignKeyName()]);
            });

            return $changed ? self::withRelationships($entity, $relationships) : $entity;
        });
    }

    /**
     * The id column of a morphTo holds the keys of every parent that points at it,
     * as strings when those keys are of several types.
     *
     * @param  Collection<int, EntityDefinition>  $entities
     * @return Collection<int, EntityDefinition>
     */
    private static function followMorphParents(Collection $entities): Collection
    {
        return $entities->map(function (EntityDefinition $entity) use ($entities) {
            $changed = false;
            $relationships = $entity->relationships->map(function (RelationshipDefinition $rel) use ($entity, $entities, &$changed) {
                if ($rel->type !== 'morphTo' || $rel->relatedKeyType !== null) {
                    return $rel;
                }

                $types = $entities
                    ->filter(fn (EntityDefinition $parent) => $parent->relationships->contains(
                        fn (RelationshipDefinition $back) => in_array($back->type, ['morphOne', 'morphMany'], true)
                            && $back->relatedModel === $entity->name
                            && $back->getMorphName() === $rel->getMorphName()
                    ))
                    ->map(fn (EntityDefinition $parent) => match ($parent->getPrimaryField()?->getKeyColumnType()) {
                        null, 'integer', 'int', 'bigint' => 'bigint',
                        'uuid', 'UUID' => 'uuid',
                        default => 'string',
                    })
                    ->unique();

                if ($types->reject('bigint')->isEmpty()) {
                    return $rel;
                }

                $changed = true;

                return $rel->with(['relatedKeyType' => $types->count() === 1 ? $types->first() : 'string']);
            });

            return $changed ? self::withRelationships($entity, $relationships) : $entity;
        });
    }

    /**
     * @param  Collection<int, EntityDefinition>  $entities
     * @return Collection<int, EntityDefinition>
     */
    private static function followCustomPrimaryKeys(Collection $entities): Collection
    {
        $byName = $entities->keyBy(fn (EntityDefinition $e) => $e->name);

        return $entities->map(function (EntityDefinition $entity) use ($byName) {
            $changed = false;
            $relationships = $entity->relationships->map(function (RelationshipDefinition $rel) use ($byName, &$changed) {
                if (! in_array($rel->type, ['manyToOne', 'manyToMany'], true) || $rel->relatedKey !== null) {
                    return $rel;
                }

                $target = $byName->get($rel->relatedModel);
                $primaryField = $target?->getPrimaryField();
                if ($primaryField === null) {
                    return $rel;
                }

                $changed = true;

                return $rel->with(['relatedKey' => $primaryField->name, 'relatedKeyType' => $primaryField->getKeyColumnType()]);
            });

            return $changed ? self::withRelationships($entity, $relationships) : $entity;
        });
    }

    /**
     * @param  Collection<int, RelationshipDefinition>  $relationships
     */
    private static function withRelationships(EntityDefinition $entity, Collection $relationships): EntityDefinition
    {
        return new EntityDefinition(
            name: $entity->name,
            fields: $entity->fields,
            relationships: $relationships,
            parent: $entity->parent,
            options: $entity->options
        );
    }

    private static function inverseFor(string $owner, RelationshipDefinition $relation): ?RelationshipDefinition
    {
        return match ($relation->type) {
            'manyToOne' => new RelationshipDefinition(
                type: 'oneToMany',
                relatedModel: $owner,
                role: Str::camel(Str::plural($owner)),
                foreignKey: $relation->foreignKey
            ),
            'oneToMany', 'oneToOne' => new RelationshipDefinition(
                type: 'manyToOne',
                relatedModel: $owner,
                role: Str::camel($owner),
                foreignKey: $relation->foreignKey
            ),
            'manyToMany' => new RelationshipDefinition(
                type: 'manyToMany',
                relatedModel: $owner,
                role: Str::camel(Str::plural($owner)),
                pivotTable: $relation->pivotTable
            ),
            default => null,
        };
    }

    /**
     * @param  array<int, string>  $types
     */
    private static function hasRelationTo(EntityDefinition $entity, array $types, string $relatedModel): bool
    {
        return $entity->relationships->contains(
            fn (RelationshipDefinition $rel) => in_array($rel->type, $types, true) && $rel->relatedModel === $relatedModel
        );
    }

    /**
     * @param  array<int, RelationshipDefinition>  $pending
     */
    private static function roleTaken(EntityDefinition $entity, array $pending, string $role): bool
    {
        if ($entity->relationships->contains(fn (RelationshipDefinition $rel) => $rel->role === $role)) {
            return true;
        }

        foreach ($pending as $rel) {
            if ($rel->role === $role) {
                return true;
            }
        }

        return false;
    }
}
