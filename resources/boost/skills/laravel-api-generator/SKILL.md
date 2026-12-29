---
name: laravel-api-generator
description: Generate complete Laravel REST APIs with nameless/laravel-api-generator (model, migration, controller, service, DTO, store and update requests, resource, policy, factory, seeder, tests and routes) instead of writing those files by hand. Use when the user asks for new API resources, CRUD endpoints, entities with relations, or new columns on an entity generated before.
---

# Laravel API Generator

## When to use this skill

Use it when `composer.json` requires `nameless/laravel-api-generator` and you need to:

- create CRUD endpoints for one or more entities;
- add columns to an entity that was generated before;
- know what a generation would write before running it.

One command writes the whole stack for an entity, and the generated tests pass out of the box. That is faster and more consistent than writing a dozen files by hand.

## Workflow

1. Describe the entities in `api-schema.yaml` at the project root (format below). Keep this file in the repository: it is the source of truth of the API.
2. Preview without writing anything:

```bash
php artisan make:fullapi --schema=api-schema.yaml --dry-run --json
```

3. Read the JSON document on the last line of the output. Fix every entry of `errors` and read the `warnings`. A file whose `action` is `update` would be regenerated, except when it was edited by hand since it was generated: then it carries `"kept": true` and stays as it is unless you add `--force`.
4. Generate, migrate, and run the generated tests:

```bash
php artisan make:fullapi --schema=api-schema.yaml
php artisan migrate
php artisan test
```

5. Put business logic in the generated service (`app/Services/PostService.php`) and keep the controller thin. Restrict access in the generated policy (`app/Policies/PostPolicy.php`): every controller action calls `Gate::authorize()`, and the policy allows everyone, guests included, until you change it.

A single entity also works from the command line:

```bash
php artisan make:fullapi Post --fields="title:string,body:text,status:enum(draft,published)" --soft-deletes
```

`--fields` takes `name:type` pairs, `enum(a,b)` values and the `:nullable`, `:unique` and `:primary` suffixes. Default values and rules need the schema file.

## Schema file

```yaml
options:
  query_builder: true
entities:
  Category:
    fields:
      name: string unique
  Post:
    soft_deletes: true
    fields:
      title: string
      slug: string unique
      body: text nullable
      views: integer default=0
      status: enum(draft,published)
    relations:
      category: belongsTo Category
      tags: belongsToMany Tag
  Tag:
    fields:
      name: string unique
```

- Field shorthand: `<type> [nullable] [unique] [primary] [default=<value>]`.
- Types: `string`, `text`, `integer`, `bigint`, `float`, `decimal`, `boolean`, `json`, `date`, `datetime`, `timestamp`, `time`, `uuid`, or `enum(a,b)` written without spaces.
- Mapping form, for rules or typed defaults: `price: { type: decimal, nullable: true, default: 0, rules: [min:0] }`. `rules` adds to the rules of the type (`nullable|numeric|min:0|max:999999.99` here) and sizes the column: `max:500` on a string gives a column of 500 characters. A `|` inside the pattern of a `regex` does not cut it. A date can declare its `date_format` (`d/m/Y`), and the API stores the right day.
- `primary` replaces the auto-increment `id` with that column.
- Relations: `belongsTo`, `hasOne`, `hasMany`, `belongsToMany`, `morphTo`, `morphOne`, `morphMany`. Declaring one side is enough: the inverse relation and the foreign key column are added. The requests take the foreign key and the responses give it back, except in a JSON:API resource (`?include=category`).
- A `belongsTo` is required. For an optional parent, also declare its foreign key as a nullable field: `category_id: bigint nullable` next to `category: belongsTo Category`. A relation of an entity with itself is always optional.
- Mapping form of a relation, for custom names: `borrower: { type: belongsTo, model: Reader, foreignKey: reader_id }`, `pivotTable` on a `belongsToMany`, `name` on a morph relation.
- Entity options: `soft_deletes`, `query_builder`, `pest`, `json_api`, `mcp`. Under `options`, they apply to every entity.
- JSON Schema of this file, for validation: `vendor/nameless/laravel-api-generator/resources/schema/api-schema.json`.

The schema can also come from stdin, so nothing has to be saved first:

```bash
cat api-schema.yaml | php artisan make:fullapi --schema=- --dry-run --json
```

## MCP tools

When the `laravel-api-generator` MCP server is connected (the project requires `laravel/mcp`), call its tools instead of the shell commands:

- `list-entities`: the generated entities and their files, each marked intact, edited or missing.
- `plan-api`: the files an api-schema document would create or update, nothing written. Pass the schema as a JSON object, or `openapi` with the path of a spec in the project.
- `generate-api`: writes them. Files edited by hand are kept, never overwritten.
- `add-fields`: new columns on a generated entity, with `dry_run` to preview.

They return the same JSON document as `--json`. Run `php artisan migrate` and `php artisan test` yourself after generating.

## Other sources

- Existing database: `php artisan make:fullapi --from-database --tables=posts,tags --with-migrations`. Without `--tables`, every table except `users` is used. Names, keys and missing timestamps that do not follow Laravel's conventions are read. A `table_left_out` warning names the tables without a primary key of one column: they need an `id`, or a resource written by hand.
- Mermaid `erDiagram` or `classDiagram`: `php artisan make:fullapi --mermaid=diagram.mmd`.
- OpenAPI 3 or Swagger 2 spec, JSON or YAML: `php artisan make:fullapi --openapi=openapi.yaml`. Each object schema becomes an entity; error, pagination and payload schemas (`NewPet`, `CreatePetRequest`) are skipped with an `openapi_schema_skipped` warning. Read them in the dry run first.

## Options

| Option | Effect |
|---|---|
| `--soft-deletes` | SoftDeletes trait, `deleted_at` column, restore and force-delete endpoints |
| `--auth` | Sanctum register, login, logout and user endpoints; resource routes move behind `auth:sanctum` (requires `laravel/sanctum`) |
| `--postman` | `postman_collection.json` at the project root |
| `--query-builder` | Index filters, sorts and pagination through `spatie/laravel-query-builder` (must be installed) instead of the built-in code, same parameters |
| `--pest` | Pest tests instead of PHPUnit classes |
| `--json-api` | JSON:API resources (Laravel 12.45+, standard resources otherwise) |
| `--mcp` | One MCP tool per action in `app/Mcp/Tools/{Entity}`, registered on `App\Mcp\Servers\ApiServer` (`php artisan mcp:start api`), so agents use the API through its service, request rules and policy (requires `laravel/mcp`) |
| `--only=Resource,FeatureTest` | Regenerate only these files; routes and the seeder registration stay untouched |

`--only` types: `Model`, `Controller`, `Service`, `DTO`, `Request`, `Resource`, `Migration`, `Factory`, `Seeder`, `Policy`, `FeatureTest`, `UnitTest`, `McpTool`.

## Evolving the API

- New columns on a generated entity: `php artisan make:fullapi Post --add-fields="excerpt:text,published_at:datetime"`. It writes an incremental migration and patches the model, both requests, factory, resource, DTO and MCP tools in place. Modifiers: `excerpt:text:nullable`, `ref:string:unique`. A required column without a default cannot be added to a table that already has rows on PostgreSQL and SQLite, so make it nullable. Update the tests yourself.
- Rebuild some files of a generated entity: `php artisan make:fullapi Post --only=Model,Request`, without `--fields`. Since 4.1 the definition recorded at generation brings back the relations, enums and column modifiers that retyped fields would drop. An entity generated before 4.1 fails with `invalid_request`: generate it again from its source, or pass its fields once.
- Remove an entity and all its files: `php artisan delete:fullapi Post --force` (without `--force` it asks for confirmation).
- After deleting controllers by hand: `php artisan api-generator:clean-routes`.
- Read the database structure as JSON: `php artisan api-generator:introspect --table=posts`.

## JSON output

```json
{"protocol":1,"dryRun":true,"files":[{"path":"app/Models/Post.php","kind":"Model","entity":"Post","action":"create","content":"<?php ..."}],"warnings":[],"errors":[]}
```

- `action` is `create`, `update` (the file exists and would change) or `unchanged`.
- `"kept": true` marks a file edited by hand since it was generated. It is not written.
- Warnings worth acting on: `unknown_field_type` (a typo in a field type, generated as a string column), `foreign_key_field` (only `nullable` is read from a field named like a foreign key or a column of a `morphTo`, its other modifiers and rules were left out), `field_may_be_absent` (the rules let a request leave out a field whose column is `NOT NULL`: make it nullable or give it a default), `modified_file_kept`, `legacy_request` (a request left by 3.x, to merge into the new ones then delete) and `api_routes_not_loaded`.
- `content` is only present with `--dry-run`.
- On failure the exit code is 1 and each error has a stable `code`: `invalid_request`, `invalid_schema`, `invalid_diagram`, `invalid_json`, `file_not_found`, `write_failed`, `invalid_manifest`, `reserved_field_name`, `enum_name_collision` (two fields would write the same enum class, rename one), `generation_failed` or `unexpected_error`. A `hint` often gives the fix.

## Good to know

- On Laravel 11 and later, the generator registers `routes/api.php` in `bootstrap/app.php` when it can. If it warns `api_routes_not_loaded`, run `php artisan install:api`.
- Customized stubs live in `stubs/vendor/laravel-api-generator/`. Check them with `php artisan api-generator:validate-stubs --json`.
