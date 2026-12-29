# YAML & JSON Schemas

Describe your whole API in one declarative, versionable file: commit it, review it in PRs, regenerate at will.

## YAML schema

Create `api-schema.yaml` at the project root:

```yaml
options:
  query_builder: true
  pest: true

entities:
  Category:
    fields:
      name: string unique
    relations:
      posts: hasMany Post

  Post:
    soft_deletes: true
    fields:
      title: string
      content: text nullable
      status: enum(draft,published) default=draft
      views: { type: integer, default: 0 }
    relations:
      tags: belongsToMany Tag

  Tag:
    fields:
      name: string unique
```

```bash
php artisan make:fullapi --schema=api-schema.yaml
```

When `api-schema.yaml` (or `.yml` / `.json`) exists at the project root, you can even drop the flag: a bare `php artisan make:fullapi` picks it up automatically.

## Field syntax

Fields accept a shorthand (`title: string`) or a full mapping when you need extra keys like `rules`:

```yaml
fields:
  title: string
  slug: string unique
  excerpt: text nullable
  code: string primary
  status: enum(draft,published) default=draft
  views: { type: integer, default: 0, rules: 'min:0' }
```

`unique`, `nullable` and `default=` decorate the shorthand, and `primary` promotes the field to [custom primary key](/guide/field-types).

## Validation rules

`rules` adds to the [rules of the type](/guide/field-types#supported-types). Write a string separated by `|`, or a list with one rule per item:

| In the schema | In the store request |
|---------------|----------------------|
| `views: { type: integer, default: 0, rules: 'min:0' }` | `required\|integer\|min:0` |
| `email: { type: string, rules: email }` | `required\|string\|max:255\|email` |
| `title: { type: string, rules: 'max:120' }` | `required\|string\|max:120` |
| `phone: { type: string, rules: 'numeric\|digits:9' }` | `required\|numeric\|digits:9` |
| `nickname: { type: string, nullable: true, rules: 'required_if:kind,vip' }` | `nullable\|string\|max:255\|required_if:kind,vip` |

A rule of the type gives way to yours when both settle the same thing:

- `max`, `between` and `size` replace `max:255`;
- a rule for another type, such as `numeric`, `boolean`, `array` or `mimes`, replaces `string` and `max:255`;
- `date_format` replaces `date`;
- `nullable`, `sometimes`, `filled`, `present` and the conditional rules (`required_if`, `prohibited_unless`, `exclude_if`...) replace `required`. The column stays `NOT NULL`: also make the field nullable, or give it a default, when it may be absent. A `field_may_be_absent` warning names the fields concerned.

Your rules follow those of the type, and `Rule::enum()` on an enum field. Only `required` and the exclusions (`exclude_if`, `exclude_unless`...) come before, so an empty or excluded value is not checked against the type. The update request puts `sometimes` in front, as it does for every field.

A date or a time can come in any `date_format` that holds the whole value, such as `d/m/Y` or `h:i A`: the DTO rewrites it for the database. The API still answers with ISO dates.

A `|` inside the pattern of a `regex` or a `not_regex` does not cut it, in a string or in a list:

```yaml
country: { type: string, rules: 'size:2|regex:/^(FR|CM)$/' }
```

The length and the bounds you declare also [size the column](/guide/field-types#column-sizes).

## Optional parents

A `belongsTo` is required by default. To make it optional, declare its foreign key as a nullable field next to the relation:

```yaml
Invoice:
  fields:
    number: string
    customer_id: bigint nullable
  relations:
    customer: belongsTo Customer
```

The relation still writes the column, as `foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete()`. The API then accepts an invoice without `customer_id` or with `null`, and deleting a customer keeps its invoices. A relation of an entity with itself, such as `parent: belongsTo Category` on `Category`, is always optional: the first row has no parent.

The field takes the name of the foreign key: the relation followed by `_id`, or by the key of the parent when it is a [custom one](/guide/field-types#custom-primary-keys), such as `branch_uuid`. Only `nullable` is read from it. When it also has `unique`, a default, rules or enum values, a `foreign_key_field` warning says that they were left out.

## Options

Options can be global (under `options:`) or per entity:

| Option | Effect |
|--------|--------|
| `soft_deletes: true` | SoftDeletes trait + restore/force-delete endpoints |
| `query_builder: true` | Spatie QueryBuilder filtering & sorting on index |
| `pest: true` | Pest tests instead of PHPUnit |
| `json_api: true` | JSON:API resources (Laravel 12.45+, standard resources on older versions) |
| `mcp: true` | MCP tools and a server for agents (needs `laravel/mcp`). See [MCP Tools for Your API](/guide/mcp-tools) |

## Editor autocompletion

The package ships a JSON Schema of this format. Point the first line of the file at it, and any editor running the YAML language server completes keys and types, and flags typos such as `strng` or `nulable` before you generate:

```yaml
# yaml-language-server: $schema=https://nameless0l.github.io/laravel-api-generator/schema/api-schema.json
```

The [VS Code extension](/guide/extension/) applies the schema to `api-schema.yaml`, `api-schema.yml` and `api-schema.json` on its own. Offline, the same file sits in `vendor/nameless/laravel-api-generator/resources/schema/api-schema.json`.

Outside the editor, `make:fullapi` still generates a field of unknown type as a string column, and reports it with an `unknown_field_type` warning that names the field.

## What you get for free

- **Inverse relations synthesized**: declare `posts: hasMany Post` on `Category`, and `Post` receives the `belongsTo` and its `category_id` migration column. [Details](/guide/relationships).
- **Foreign-key-safe ordering**: entities are generated parents-first so `php artisan migrate` never trips on a missing table.
- **Automatic pivots**: every `belongsToMany` creates its pivot migration.

## JSON bulk mode (`class_data.json`)

The original bulk format, still fully supported: create `class_data.json` at the project root and run `php artisan make:fullapi` with no arguments. See [Relationships → JSON mode](/guide/relationships#json-mode-class-data-json) for the format, or [download the sample Blog schema](https://github.com/Nameless0l/laravel-api-generator/blob/main/examples/class_data.json).

::: tip AI-friendly
A single YAML file describing a whole API is an ideal target for AI assistants: ask your favorite model for a schema, review it, generate. The assistant cannot hallucinate file paths, since the generator decides the layout. With Laravel Boost, the agent learns the format from the package's skill: see [Tools & Agents](/guide/integrations#ai-coding-agents).
:::
