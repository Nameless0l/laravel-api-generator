# Changelog

All notable changes to `laravel-api-generator` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [4.6.0] - 2026-12-29

### Added
- **`--from-database` follows databases that do not use Laravel's conventions.** The model declares the real name of the table (`customer`), an auto-increment key with its own name (`customer_id`), a key the database does not number (a `CHAR(2)` code, a UUID) and the timestamps the table does not have. The relations, the `exists` and `unique` rules, the pivot tables, the resources, the MCP tools, `--add-fields` and the migrations of `--with-migrations` follow. Such tables gave models that failed on their first query.
- **`--from-database` reads the sizes of the integers and the defaults.** A `SMALLINT UNSIGNED` gives `between:0,65535`, and a value too large answers 422 instead of 500. With `--with-migrations`, the migration writes the defaults.
- A `table_left_out` warning names the tables Eloquent cannot use: no primary key, a key of several columns, or a key that is also a foreign key.
- A `datetime` or `timestamp` field with the default `CURRENT_TIMESTAMP` gives `useCurrent()`. It was written as text, which MySQL refuses.
- `api-generator:introspect --table=` gives the `primary_key` of the table and the `default` of each column.

### Fixed
- The generated factories draw integers within their declared bounds.
- A default with a quote, such as `it's new`, wrote a migration that did not compile.
- A `BIGINT` of PostgreSQL was read as an `integer`.
- `--from-database` leaves out the generated columns, which no request can write.

See [After 4.5](https://nameless0l.github.io/laravel-api-generator/guide/upgrading#after-4-5) before you regenerate an entity that comes from a database.

## [4.5.0] - 2026-12-29

### Added
- **`--from-database` reads the sizes, the unique indexes and the enums.** A `varchar(60)` gives `max:60`, a `decimal(12,4)` its bounds, a unique index `Rule::unique()`, and an enum column of MySQL or MariaDB a PHP enum. With `--with-migrations`, the migration follows. The documentation already announced the last two. A MySQL `tinyint(1)` is now a boolean, not an integer. `api-generator:introspect --table=` gives `unique`, `rules` and `enum` for each column.
- **A `field_may_be_absent` warning.** Rules such as `sometimes` or `required_if` let a request leave out a field whose column is `NOT NULL` without a default, and the API answered 500. The generation now names the field and the two ways out.

### Fixed
- A relation of an entity with itself (`parent: belongsTo Folder`) was required: no first row could exist, and the factory ran until the memory was full. It is optional now, with nothing to declare.
- A `morphTo` whose parents have a `uuid` or a string key got an integer id column. The column now follows the keys of the parents, and holds strings when they differ.
- Mermaid: the optional side of a relation (`|o--o{`, or `"0..1" --> "*"` in a class diagram) gives an optional parent.
- The generated tests, factories and Postman bodies fit the declared lengths and bounds. A `max:5` made the generated tests fail.
- Enum values such as `1`, `class` or `it's` wrote an enum class that did not compile.

See [After 4.4](https://nameless0l.github.io/laravel-api-generator/guide/upgrading#after-4-4) before you regenerate an entity.

## [4.4.0] - 2026-12-28

### Added
- **The responses give the foreign keys.** A client sent `customer_id` and could not read it back. The generated resource now lists the key of each `belongsTo`, under the name the requests take, on the API and in the MCP tools. Resources already generated do not change until you regenerate them: see [After 4.3.2](https://nameless0l.github.io/laravel-api-generator/guide/upgrading#after-4-3-2). JSON:API resources stay as they are, because the format keeps foreign keys out of the attributes: read the parent with `?include=customer`, which needs a JSON:API resource on the parent too.

## [4.3.2] - 2026-12-28

### Fixed
- **A declared `date_format` is stored as the right date.** With `rules: 'date_format:d/m/Y'`, `05/04/2026` passed the validation and was saved as May 4th, and `31/12/2026` answered 500: PHP reads a date with slashes the American way. The generated DTO now rewrites the value from the declared formats, for `date`, `datetime`, `timestamp` and `time` fields, on the API and in the MCP tools. Formats that start with `Y-m-d` go through as before. Regenerate the DTO to get the fix. **Dates already saved are not corrected**: see [After 4.3.1](https://nameless0l.github.io/laravel-api-generator/guide/upgrading#after-4-3-1).
- The generated tests and the Postman collection send a date in the declared format. They sent `2025-01-01 00:00:00`, which the request refused.
- The MCP tools announce the declared format of a date instead of an ISO one.

## [4.3.1] - 2026-12-28

### Added
- Stubs: `migration.pivot` has a `{{foreignKeys}}` placeholder with the two columns of the pivot table and their constraints. A stub published earlier still works with the default keys. Publish it again to use a custom primary key on either side.

### Fixed
- **A foreign key has the type of the key it references.** It was always unsigned toward an `integer` or a `bigint` primary key, which is signed, and MySQL refused the table (error 3780). It now follows it: `integer` or `bigInteger`.
- **A primary key named `id` is followed like any other.** With `id: uuid primary`, or an OpenAPI spec with uuid ids, the children got a `foreignId` and an `integer` rule: MySQL refused the table, and the API refused every parent on SQLite. The column, the rules, the DTO and the PHPDoc now follow the type of the key.
- Pivot tables follow the primary keys of both sides, in the name and in the type of their columns (`tag_uuid`). They always held `foreignId` columns named `*_id`.
- **The models receive the names you declare.** `borrower: { type: belongsTo, model: Reader, foreignKey: reader_id }` created the column `reader_id`, while `borrower()` looked for `borrower_id` and always answered `null`. The method is now `belongsTo(Reader::class, 'reader_id')`. A `belongsToMany` receives its `pivotTable` and a `morphTo` its `name` in the same way. What Eloquent guesses on its own stays out of the code.
- A `foreignKey` declared on a `hasMany` or a `hasOne` names the column of the child, which took the default name.
- `--from-database` passes the column to the relations that need it: `createdBy()` for a `created_by` column, and the `hasMany` of a `parent_id` tree, which failed with "no such column".

## [4.3.0] - 2026-12-28

Regenerating an entity written by 4.2 or earlier makes its requests stricter and leaves its table as it is: see [After 4.2](https://nameless0l.github.io/laravel-api-generator/guide/upgrading#after-4-2).

### Added
- Stubs: `test.feature` and `test.feature.pest` have an optional `{{requiredFieldsTest}}` placeholder for the test that posts an empty payload and expects a 422. It stays empty when the entity requires nothing.

### Fixed
- **Declared `rules` add to the rules of the type.** They replaced them: `views: { type: integer, default: 0, rules: 'min:0' }` validated `min:0` alone, so a missing value or a word passed. It now gives `required|integer|min:0`. A rule of the type gives way to a declared one that settles the same thing: `max:120` replaces `max:255`, `nullable` or `required_if` replaces `required`, `numeric` or `mimes` replaces `string|max:255` and `date_format` replaces `date`. `required` and the exclusions (`exclude_if`...) come before the rules of the type, so an empty or excluded value stops there. Enum fields keep their declared rules instead of losing them, and the pattern of a `regex` may contain a `|` or a quote, in a string or in a list (`rules: 'size:2|regex:/^(FR|CM)$/'`). Both requests and the MCP tools follow.
- **A nullable field named like a foreign key makes the parent optional.** `customer_id: bigint nullable` next to `customer: belongsTo Customer` created the column twice, and the migration failed. The relation now writes it once, as `foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete()`. The requests and the MCP tools accept a missing value or `null`, the PHPDoc says `Customer|null`, and the factory leaves the key `null`. A parent with a custom key (`branch_uuid`) and a tree (`parent_id` with `parent: belongsTo Category`) work the same way. Only `nullable` is read from the field: a `foreign_key_field` warning says when `unique`, a default, rules or enum values were left out, and a foreign key that is also the primary key is refused.
- A field named like a column of a `morphTo` (`commentable_id`, `commentable_type`) leaves it to the relation, with the same warning. The column was created twice, and the migration failed. `--add-fields` leaves these names out too.
- `--from-database` makes a relation optional when its column is nullable, and `--openapi` when the id property is nullable or absent from `required`. Both always required the parent.
- **Columns are sized for the values their rules accept.** A string with `max:500` kept a column of 255 characters, and a price of 1500000 passed the validation: both ended in a 500 on MySQL and PostgreSQL. `max:500` now gives `string('address', 500)`, a `text` above 1000 characters and a `longText` above 16383, also for a `text` field. A `unique` string stops at 768 characters, the most MySQL can index, and a `primary` one at 255, like the foreign keys toward it. A string with a default stops at 1000, because MySQL refuses a literal default on a `text`. The requests get the same `max` when the rules allow more. The bounds and the `digits` of a decimal size its column (`min:0|max:100000000` gives `decimal('budget', 11, 2)`), `decimal:0,4` gives four places to the column and to the cast, and a side left open is bounded by the column: `price: decimal` validates `required|numeric|between:-999999.99,999999.99`. Above 14 digits the DTO holds the amount as a `string`, because a float loses the last ones. An integer whose bounds, `digits` or default do not fit in 32 bits becomes a `bigInteger`. `--add-fields` does the same.
- `float` columns are `double` instead of `decimal(8, 2)`, which rounded a latitude to two places and failed above 999999.99.
- A `hasOne` declared along with the `belongsTo` of its child no longer adds a `hasMany` to the parent.
- The input schema of the MCP tools requires what their rules require. A field with `sometimes` was announced as required, and a nullable field with `required` as optional.

### Removed
- `FieldDefinition::getValidationRule()`, which no generator calls any more.

## [4.2.0] - 2026-11-11

### Added
- **`--mcp` opens the generated API to agents.** For each entity, the generator writes one [Laravel MCP](https://laravel.com/docs/mcp) tool per action under `app/Mcp/Tools/{Entity}` (`list-posts`, `show-post`, `create-post`, `update-post`, `delete-post`, and `restore-post` with soft deletes) and registers them on `App\Mcp\Servers\ApiServer`, which an agent starts with `php artisan mcp:start api`. The tools call `Gate::authorize()` with the abilities of the controller, validate with the rules of the store and update requests, go through the service and answer with the resource. Force delete is not exposed. In a schema file the option is `mcp: true`, per entity or under `options`. Without `laravel/mcp` the files are still written, and a `mcp_missing` warning says what to install.
- The server is written once and patched afterwards: each entity adds its tools to `$tools`, and `delete:fullapi` removes them. `routes/ai.php` registers the local server, and `Mcp::web('/mcp/api')` behind `auth:sanctum` when the API uses Sanctum.
- `--add-fields` adds the new fields to the rules and the input schema of the create and update tools, `--only=McpTool` regenerates the tools alone, and the handshake of the preview worker reports `capabilities.options.mcp`.
- The DTO gains `fromArray(array $data)`, which `fromRequest()` calls, so the same validated data can come from an HTTP request or from a tool. When tools are added to an entity whose DTO was generated earlier, a `mcp_dto_outdated` warning asks to regenerate it.
- `--fields` and `--add-fields` take the `nullable` and `unique` modifiers on the command line: `--fields="sku:string:unique,notes:text:nullable"`. An unknown modifier is reported with an `unknown_modifier` warning instead of being dropped in silence.
- Stubs: `mcp.tool.list`, `mcp.tool.show`, `mcp.tool.create`, `mcp.tool.update`, `mcp.tool.delete`, `mcp.tool.restore` and `mcp.server`, checked by `api-generator:validate-stubs`. The `dto` stub has the `fromArray()` method, and the `migration.add-fields` stub an optional `{{dropIndexes}}` placeholder.

### Changed
- `laravel/mcp` installs with `composer require laravel/mcp`, without `--dev`, in the docs and in the error of `api-generator:mcp`: the tools written by `--mcp` need it in production. `--mcp` warns with `mcp_dev_dependency` when `laravel/mcp` sits in `require-dev`.

### Fixed
- A unique field added with `--add-fields` gets its `Rule::unique()` in both requests, and the update one ignores the current row. It only had the database index, so a duplicate ended in a 500 instead of a 422.
- The `down()` of an `--add-fields` migration drops a unique index before its column. SQLite refused to roll it back.
- `--add-fields` names the required fields that have no default: such a column cannot be added to a table that already has rows on PostgreSQL and SQLite.
- `float` attributes are cast to `float`. Their column is a decimal, which MySQL and PostgreSQL return as a string.
- The values of an `enum(...)` typed in `--fields` or `--add-fields` keep their case, and a value may contain a colon. They were lowercased, unlike the same values in a schema file.

## [4.1.1] - 2026-11-10

### Fixed
- **`--add-fields` updates the DTO.** The new properties and their `fromRequest()` arguments are inserted before `$provided`, so the added fields reach the service without editing `PostDTO.php` by hand. The MCP `add-fields` tool does the same. A DTO written by 3.x has no `$provided` parameter: it is left alone and reported.
- Two fields that would generate the same enum class are refused with an `enum_name_collision` error instead of overwriting each other. `Post.tag_status` and `PostTag.status` both gave `App\Enums\PostTagStatus`.
- The model PHPDoc declares `decimal` attributes as `string`, which is what the `decimal:2` cast returns.

## [4.1.0] - 2026-10-27

### Added
- **Regenerate an entity without retyping its fields.** The manifest now keeps the definition each entity was generated from: fields with their modifiers and enum values, relations and options. `make:fullapi Post --only=Model,Request` rebuilds those files from it, so the relations, enums, foreign keys, unique and nullable columns stay as they were. Without `--fields`, an entity generated before 4.1 is refused with a hint: pass its fields once, or generate it again from its source.
- Fields added with `--add-fields` join the recorded definition and keep their own migration, so regenerating the create migration does not add them twice. `delete:fullapi` forgets the definition with the files.

## [4.0.0] - 2026-09-27

### Changed
- **Laravel 12 or 13 is required.** Laravel 10 and 11 projects keep the 3.x line: 3.15 carries every generator fix released before 4.0. `laravel/mcp` needs Laravel 12.41 or later.
- **Controllers bind the model from the route and enforce the policies.** `show`, `update`, `destroy`, `restore` and `forceDelete` receive the model through implicit binding, under the name of the `apiResource` parameter (`$medium` for `Media`), and every action starts with `Gate::authorize()`. The generated policies take `?User $user` and return `true`, so an API stays public until a policy says otherwise. The restore and force-delete routes take the same parameter and call `withTrashed()`, and regenerating an entity replaces the `{id}` routes written by 3.x. `restore` returns the resource, and the deletions answer `204 No Content`.
- **`StorePostRequest` and `UpdatePostRequest` replace `PostRequest`.** The update rules start with `sometimes`, so a PATCH may send a single field, and their unique rules keep ignoring the current row. Nullable fields validate with `nullable`, which accepts an explicit `null`. A request left by 3.x is reported with a `legacy_request` warning, and `delete:fullapi` removes it.
- **A PATCH keeps the fields it leaves out.** The DTO is built from the validated data, remembers which keys the request sent and returns them through `toArray()`, which the services save. An explicit `null` on an integer or boolean field stays `null` instead of becoming `0` or `false`. A field named `provided` is refused with a `reserved_field_name` error, since the DTO uses that name.
- The generated feature tests cover a partial update and, with soft deletes, restore and force delete.
- **Paginated, filtered and sorted index.** Every generated index answers `data`, `links` and `meta`, and takes `filter[column]=value` (exact match on the key and the fillable columns, JSON excluded), `sort=column,-column` (`-{key}` by default), `page` and `per_page`. The page size (15, at most 100) comes from the new `config/api-generator.php`, published with the `api-generator-config` tag and written into the generated services. The services' `getAll()` becomes `paginate(array $query)`, and `--query-builder` takes the same parameters through Spatie, with exact filters. The generated tests check `meta.total`, a filter and a sort.
- **Generated models follow Laravel 13.** On Laravel 13, the model declares its key with `#[Table]` (custom keys only) and its fillable columns with `#[Fillable]`, while Laravel 12 keeps the properties. The version is read when generating. On both, casts live in a `casts()` method, and `--add-fields` patches `$fillable` or `#[Fillable]`, and `casts()` or a `$casts` property written by 3.x.
- **Enums are named after the entity and the field.** `Post.status` gives `App\Enums\PostStatus`, so two `status` fields no longer write to the same enum. An enum named by 3.x is reported with a `legacy_enum` warning, and `delete:fullapi` removes the entity's enums.
- **The generated code passes `pint --test`** with the Laravel preset: sorted imports, short class names, and `routes/api.php` importing its controllers. The CI checks it on Laravel 12 and 13.
- `json` fields validate with `array`, so clients send an object or a list. The DTO casts string fields too, so a date sent as a number no longer fails with a `TypeError`. The resource of an entity with a custom primary key drops its `id`, which was always `null`, and `morphTo` columns are nullable, since the generated requests do not fill them.
- Stubs: `request.store.stub` and `request.update.stub` replace `request.stub`, the controller stubs need `{{routeParameter}}`, the DTO stub needs `{{attributesFromValidated}}` instead of `{{attributesFromRequest}}`, the policy stub needs `{{modelVariable}}`, and the service stubs need `{{allowedFilters}}`, `{{allowedSorts}}`, `{{perPage}}` and `{{maxPerPage}}`. The model stub needs `{{members}}` and `{{classAttributes}}`, the migration stub `{{columns}}` and the request stubs `{{imports}}`, while the 3.x model and migration placeholders are still filled. `api-generator:validate-stubs` reports these, and flags a service stub that still saves `get_object_vars($dto)` or a unit test stub that still calls `getAll()`.

### Fixed
- The policy of a `User` entity no longer imports `App\Models\User` twice nor declares two `$user` parameters, which would have broken every request once policies are enforced.
- New migrations are stamped after the newest existing one, so a migration from `--add-fields` no longer runs before the table it changes when both were generated in the same second.
- The generated create test no longer looks up a JSON column, which the database may store reformatted, and the Postman bodies send a valid enum case and a time of day for `time` fields.

### Removed
- `config/laravel-api-generator.php`, which was never loaded, so its paths, namespaces and field types had no effect.
- `ApiGenerationServiceInterface::generateFromJson()` and `deleteCompleteApi()`, deprecated since 3.8.

## [3.15.1] - 2026-09-27

### Fixed
- **A `belongsTo` toward a custom string primary key works through the DTO.** The DTO typed every foreign key as `?int` and cast it with `(int)`, so `country_code` became `0` and creating or updating a `City` failed on the foreign key constraint, generated tests included. The DTO now follows the key type of the related model, like the request and the model PHPDoc already did.

## [3.15.0] - 2026-09-27

### Fixed
- **Custom primary keys are validated as unique.** Posting a key that already exists failed with a 500 (SQL error) and now fails validation with a 422.
- **A `hasOne` puts its foreign key on the related table.** `profile: hasOne Profile` added a `profile_id` column to the owner, so the relation never returned anything. The related table now gets the key through a synthesized `belongsTo`, and a `has_one_foreign_key` warning names the column to add when the related model is generated separately. In a Mermaid erDiagram, `A ||--|| B` gives A the `hasOne` and B the `belongsTo`.
- **`date`, `time` and `datetime` fields get their own column types** instead of `timestamp`. `time` fields are validated with `date_format:H:i,H:i:s` and get matching fakes and test values, and `datetime` columns no longer stop at 2038 on MySQL.
- **`--query-builder` sorts on the real primary key.** With a custom key, `defaultSort('-id')` made every index request fail.
- `class_data.json` gets the missing side of its relations, like schema files and Mermaid diagrams.

## [3.14.0] - 2026-09-27

### Added
- **`design-api` prompt on the MCP server.** Given a description in plain words, it walks the agent through `list-entities`, an api-schema document, `plan-api`, your agreement and `generate-api`. Clients show it as a slash command.

## [3.13.0] - 2026-09-27

### Added
- **OpenAPI source.** `make:fullapi --openapi=<file|->` generates an entity from each object schema of an OpenAPI 3.0, 3.1 or Swagger 2.0 document, in JSON or YAML. References become relations, `post_id` or `postId` next to a `Post` schema a `belongsTo`, string enums PHP enums, `deleted_at` soft deletes and a string `id` a custom primary key. Error, pagination and payload schemas (`NewPet`, `CreatePetRequest`) are skipped with an `openapi_schema_skipped` warning.
- The MCP tools `plan-api` and `generate-api` accept `openapi`, the path of a spec in the project, instead of `schema`.

### Fixed
- A `hasMany` uses the foreign key of the `belongsTo` that points back at it. With `author: belongsTo Writer` on `Story`, `Writer::stories()` looked for `writer_id` while the migration created `author_id`.

## [3.12.0] - 2026-09-27

### Added
- **MCP server for coding agents.** `php artisan api-generator:mcp` starts a local server built on `laravel/mcp` (optional, Laravel 11.45+) with four tools: `list-entities`, `plan-api`, `generate-api` and `add-fields`. It also serves the JSON Schema of the api-schema format as a resource. Agents never overwrite a file edited by hand, never delete and never migrate.
- **`unknown_field_type` warning.** A schema field whose type is unknown, such as the typo `strng`, is still generated as a string column, and `make:fullapi --schema`, its `--json` document, the preview worker and the MCP tools now name it.

### Fixed
- `make:fullapi --add-fields` refuses an entity name that points outside `app/Models`, such as `../../config/app`.

## [3.11.0] - 2026-09-27

### Added
- **Generation manifest.** The generator records a hash of every file it writes in `.api-generator/manifest.json`. Commit it with your code.
- **`--force`** on `make:fullapi` overwrites files edited by hand.
- **`delete:fullapi --dry-run`** lists the files and entries that would be removed.

### Changed
- **Regenerating keeps your edits.** A generated file edited by hand since the last run is left as it is and reported: `kept` in the text report, `"kept": true` and a `modified_file_kept` warning in `--json`. Files you never touched are refreshed as before. Entities generated before 3.11 are regenerated as before on their next run, then tracked.
- `delete:fullapi` also removes the migrations added with `--add-fields`, and its confirmation names the files edited by hand.
- The handshake of `api-generator:serve` announces `keepsEditedFiles`.

## [3.10.0] - 2026-09-27

### Added
- **Laravel Boost support.** The package ships guidelines (`resources/boost/guidelines/core.blade.php`) and a `laravel-api-generator` skill (`resources/boost/skills/`). Tick the package in `php artisan boost:install` and your coding agent learns to generate APIs with `make:fullapi` instead of writing the files by hand.
- **JSON Schema for schema files** in `resources/schema/api-schema.json`, also served at `https://nameless0l.github.io/laravel-api-generator/schema/api-schema.json`. Editors running the YAML language server complete keys and flag typos; the example schema points at it.
- **`php artisan about`** gains a Laravel Api Generator section: installed version, protocol, detected schema file and published stubs.
- The documentation site publishes `llms.txt` and `llms-full.txt` for AI agents.

## [3.9.0] - 2026-09-27

### Added
- **`--dry-run`** on `make:fullapi` runs the whole generation and lists every file it would create or update, with nothing written. It works with every source: `--fields`, schema files, Mermaid, the database, `class_data.json` and `--add-fields`.
- **`--json`** prints a single machine-readable document (protocol 1) for scripts, editors and AI agents. Errors carry a stable code. The JSON Schema ships in `resources/protocol/v1.schema.json`.
- **`--schema=-`** reads a YAML or JSON schema from stdin.
- **`api-generator:serve --stdio`** keeps a read-only JSON-RPC 2.0 process running for editors (`handshake`, `plan`, `shutdown`). The VS Code extension uses it for its live preview.

### Changed
- Generation now runs in memory and writes everything at the end. A failure no longer leaves half an API behind.
- The interactive wizard lists the real files before asking for confirmation.
- The Postman collection keeps the same `_postman_id` when regenerated.
- `GeneratorInterface` gains `render(EntityDefinition, Workspace)`. The interface is not a documented extension point, but custom implementations must add the method.

### Fixed
- **Resource routes lost on a second `--auth` run.** Generating another entity with `--auth`, or the same one again, moved every resource route out of the `auth:sanctum` group without putting them back, so `routes/api.php` lost them all. Routes already in the group now stay there and new ones join them.

## [3.8.0] - 2026-09-27

### Fixed
- **Updates rejected by the `unique` rule.** For multi-word entities (`BlogPost`), the generated request read `$this->route('blog_post')` while `Route::apiResource()` names the parameter `blogpost`, so the current record was never ignored and a PUT keeping the same unique value returned 422. Entities with a custom primary key ignored the record on a nonexistent `id` column. The rule now reads the real route parameter and passes the key column when it is not `id`.
- **Seeder missing from `DatabaseSeeder` on CRLF files.** When `DatabaseSeeder.php` used Windows line endings, the generated seeder was silently left out. The insertion now works on both line endings and keeps the file's own.
- **`api-generator:install`** pointed to a nonexistent `api:generate` command and `config/api-generator.php` file, overwrote `config/scramble.php` and offered Breeze or Laravel UI. It now offers `php artisan install:api` when `routes/api.php` is missing, offers Scramble as a dev dependency when it is absent, never republishes configuration, and ends with the real `make:fullapi` command.
- **`delete:fullapi` deleted without asking**, although `--force` was documented as skipping a confirmation. It now asks first, and `--force` skips the question (the VS Code extension already passes it).
- **`json_api: true` was ignored in schema files.** It is now read (`json_api` or `jsonApi`), with the same Laravel 12.45 fallback as `--json-api`.

### Security
- The `--auth` scaffolding limits `POST /api/register` and `POST /api/login` to 6 requests per minute (`throttle:6,1`).

### Removed
- The undocumented `make:loic` debug command, the unregistered legacy `MakeApi` command class, empty placeholder files, and the sample data left at the repository root.

### Deprecated
- `ApiGenerationServiceInterface::generateFromJson()` and `deleteCompleteApi()`, unused by the package commands. They will be removed in 4.0.

### Changed
- `LICENSE.md` now contains the MIT license text (the file was empty).
- Composer no longer downloads the documentation, tests and examples: the package archive drops from about 7 MB to under 0.5 MB.
- `delete:fullapi` messages are in English, like the rest of the CLI.
- CI adds PHP 8.5, and a job that creates fresh Laravel 12 and 13 applications, installs the package from the checkout, generates `examples/api-schema.yaml`, runs the migrations and then the generated tests.

## [3.7.1] - 2026-07-17

### Fixed
- Corrected the maintainer contact email in `composer.json` and the README security section: loicaronmbassiewolo@gmail.com.

## [3.7.0] - 2026-07-17

### Added
- **`--json-api`** -- Generates [JSON:API](https://jsonapi.org/)-compliant resources extending `Illuminate\Http\Resources\JsonApi\JsonApiResource` (Laravel 12.45+): the resource declares an `$attributes` list (fields plus timestamps, the `id` becoming the JSON:API resource identifier) and a `$relationships` list built from the entity's relations. Controllers are unchanged -- `Resource::collection()` and `new Resource()` produce the JSON:API envelope automatically. The generated feature test asserts the response with `assertJsonPath('data.id', ...)` in this mode. On Laravel below 12.45 the flag warns once and falls back to a standard resource rather than emit an unresolvable class.

## [3.6.1] - 2026-07-17

### Fixed
- **The package could not be installed on Laravel 13** -- Laravel 13.0 was released on 2026-03-17, but the `laravel/framework` constraint stopped at `^12.0`, so `composer require` was rejected on any up-to-date application. The constraint now allows `^13.0`, with `symfony/yaml` widened to `^8.0` accordingly.
- **55 of the 68 tests were silently not collected on PHPUnit 12** -- the suite declared its tests with `/** @test */`, a doc-comment form PHPUnit 12 no longer reads; it reported 13 tests and still exited 0. Tests now use the `#[Test]` attribute. Generated stubs were never affected: they name their methods `test_*`, which every PHPUnit version collects.

### Changed
- CI now covers PHP 8.3/8.4 x Laravel 13 (and Laravel 12 was already covered), alongside the existing Laravel 10 and 11 jobs.
- `orchestra/testbench` allows `^11.0` and `phpunit/phpunit` allows `^12.0`, both required to test against Laravel 13.
- Fixed the author email typo (`@email.com` -> `@gmail.com`) displayed on Packagist.

## [3.6.0] - 2026-07-16

### Added
- **Model PHPDoc** -- Every generated model now carries a full `@property` / `@property-read` docblock (fields with real PHP types, nullability, FK columns, relations as `Category` or `Collection<int, Comment>`, timestamps, soft-delete column). IDE autocompletion works out of the box in VS Code (Intelephense) and PhpStorm -- no `barryvdh/laravel-ide-helper` needed.
- **Native enum fields** -- `status:enum(draft,published)` (CLI) or `status: enum(draft,published)` (schema file) generates a backed `App\Enums\Status` enum, casts it on the model, validates with `Rule::enum()` in the Request, fakes with `fake()->randomElement(Status::cases())` in the factory and emits a real `$table->enum()` column in the migration.
- **`--pest`** -- Generates Pest tests (`it(...)`, `expect(...)`, `beforeEach`) instead of PHPUnit classes. Also available as a `pest: true` option in schema files. New publishable stubs: `test.feature.pest.stub`, `test.unit.pest.stub`.
- **Automatic inverse relations on schema/Mermaid sources** -- Declaring one side is now enough: `hasMany` synthesizes the `belongsTo` (and its FK column in the migration), `belongsTo` synthesizes the `hasMany`, `belongsToMany` synthesizes the other side. Same behaviour as `--from-database`, now shared via `RelationshipSynthesizer`.
- **Polymorphic relations** -- `morphTo`, `morphOne` and `morphMany` in schema files (`commentable: morphTo`, `comments: morphMany Comment`): `$table->morphs()` in the migration, correct Eloquent methods and PHPDoc on both models. `--from-database` detects `*_type`/`*_id` column pairs as `morphTo`.
- **Entity evolution (`--add-fields`)** -- `make:fullapi Post --add-fields="excerpt:text,status:enum(draft,published)"` adds fields to an already generated entity without touching manual changes: incremental `Schema::table` migration, in-place patches of `$fillable`/`$casts`/PHPDoc, validation rules, factory definition and resource fields. Fields that already exist are skipped; DTO and tests are reported as manual follow-ups. New publishable stub: `migration.add-fields.stub`.
- **Custom primary keys (`primary`)** -- `code:string:primary` (CLI) or `code: string primary` (schema file) replaces the default `id`: the migration emits `->primary()` and drops `$table->id()`, the model declares `$primaryKey`/`$incrementing`/`$keyType`, and every relation targeting the entity follows automatically (FK column named `country_code`, typed after the key, `->references('code')`, `exists:countries,code` validation, unique factory fakes). Generated tests use `getKey()` so they pass with either key style.
- **`api-generator:clean-routes`** -- removes route lines (and imports) referencing controllers whose file no longer exists, the leftovers that crash `route:list` and IDE tooling with a ReflectionException. Supports `--dry-run`.

### Changed
- `delete:fullapi` route cleanup is now reference-based: any `Route::` line or import mentioning the entity's controller is removed, in `routes/api.php` and `routes/web.php` both.

### Fixed
- Generated models no longer import their own class on self-referential relations.
- Models with `hasMany`/`belongsToMany`/`morphMany` relations now import `Illuminate\Database\Eloquent\Collection` for the PHPDoc types.

## [3.5.1] - 2026-07-16

### Fixed
- **Unique columns generated a broken validation rule** -- fields marked unique (typically discovered by `--from-database` or declared `unique` in a schema/Mermaid file) emitted a bare `unique` rule, making every generated store/update endpoint fail with a 500 ("Validation rule unique requires at least 1 parameters"). The generated Request now uses `Rule::unique('<table>')->ignore($this->route('<param>'))`, which also lets updates keep the current value.
- **Factories for unique columns collided** -- generated factories now use `fake()->unique()` for unique fields (and `fake()->slug()` for `slug` fields), so seeding or tests creating several rows no longer hit unique-constraint violations.
- **`--only` was ignored on multi-entity sources** -- `--from-database`, `--schema` and `--mermaid` regenerated every file type regardless of the filter. The filter now applies, and pivot migrations are only (re)created when `Migration` is included.
- **Duplicate model import in generated tests** -- self-referential relations (e.g. a `parent_id` on the same table) produced a fatal duplicate `use App\Models\X;` in the generated Feature/Unit tests.

## [3.5.0] - 2026-07-15

### Added
- **Generate from an existing database (`--from-database`)** -- Introspects the project database and generates a complete API for every table: columns become typed fields, foreign keys become `belongsTo` relations (with the inverse `hasMany` on generated parents), pure pivot tables become `belongsToMany` on both sides, and `deleted_at` columns enable soft deletes. Real FK constraints are read on Laravel 11+, with a `<singular>_id` naming-convention fallback for databases without declared constraints. Migrations are skipped by default (`--with-migrations` opts in) and the `users` table is protected unless explicitly requested via `--tables=`.
- **Declarative schema file (`--schema=api-schema.yaml`)** -- Describe every entity (fields with shorthand `string nullable unique default=x` or mapping form, Eloquent-style relations, global/per-entity options) in a single versionable YAML or JSON file. `make:fullapi` with no arguments now auto-detects `api-schema.yaml` / `.yml` / `.json` at the project root before falling back to `class_data.json`. Example in `examples/api-schema.yaml`.
- **Mermaid diagram import (`--mermaid=diagram.mmd`)** -- Generates entities from Mermaid `erDiagram` (cardinality symbols `||--o{`, `}o--o{`, attribute blocks with PK/FK/UK markers) and `classDiagram` (typed members, cardinalities, composition/aggregation, inheritance) definitions. Markdown fences and `%%` comments are stripped so diagrams can be pasted as-is; dropped entities/relations produce explicit warnings. Example in `examples/blog.mmd`.
- **Spatie QueryBuilder integration (`--query-builder`)** -- Generates the service and controller on top of `spatie/laravel-query-builder` (`allowedFilters` / `allowedSorts` for every fillable field, `?filter[field]=value&sort=-created_at`). Available as a CLI flag on every generation mode and as a `query_builder` option in the schema file; warns when the spatie package is not installed. New publishable stubs: `service.query-builder.stub`, `controller.query-builder.stub`.
- **Pivot table migrations for `belongsToMany`** -- Every generation mode now creates the pivot migration (composite primary key, cascading FKs, deduplicated across both sides) after the entity migrations. New publishable stub: `migration.pivot.stub`.
- **Foreign-key-safe migration ordering** -- Entities are sorted parents-first (topological sort on `belongsTo`/`hasOne` dependencies) and migration timestamps are sequenced, so `php artisan migrate` runs cleanly on schemas with relations.
- **`DatabaseIntrospector` support class** -- The schema-reading logic behind `api-generator:introspect` and `--from-database`, reusable by tooling.

### Changed
- `symfony/yaml` added as a runtime dependency (YAML schema file support).
- `api-generator:introspect` now delegates to `DatabaseIntrospector` (output unchanged).
- `ApiGenerationService` constructor now takes a `StubLoader`; `ApiGenerationServiceInterface` gains `generatePivotMigrations()`.
- JSON bulk generation (`class_data.json`) also benefits from dependency-sorted generation and pivot migrations.

## [3.3.1] - 2026-04-05

### Fixed
- **Strict typing compatibility** -- Changed `int $id` to `int|string $id` in service stubs, controller generators, and service generators. This fixes `TypeError` when using `declare(strict_types=1)` since Laravel route parameters are always strings.
- **JSON test value formatting** -- Fixed feature test generator to use compact JSON (`{"key":"value"}`) instead of pretty-printed JSON (`{"key": "value"}`), matching how databases store JSON columns.

### Added
- **`.gitignore`** -- Added proper `.gitignore` to exclude `vendor/`, `composer.lock`, `.phpunit.result.cache`, `.claude/`, and IDE files.

### Changed
- Updated README with VS Code extension reference and `int|string` service method signatures.

## [3.3.0] - 2026-03-20

### Added
- **Auto-register API routes in `bootstrap/app.php`** -- On Laravel 11+/12, the generator automatically adds `api: __DIR__.'/../routes/api.php'` to `withRouting()`. No more manual `php artisan install:api` needed.
- **Auto-register seeders in `DatabaseSeeder.php`** -- Generated seeders are now automatically registered with `$this->call()`, so `php artisan db:seed` works out of the box.
- **Migration duplicate detection** -- If a migration for the same table already exists, it is overwritten instead of creating a duplicate that crashes on migrate.
- **Route cleanup on delete** -- `delete:fullapi` now removes the `Route::apiResource()` line (and soft-delete routes) from `routes/api.php`.
- **Seeder cleanup on delete** -- `delete:fullapi` also removes the seeder registration from `DatabaseSeeder.php`.
- **Scramble integration docs** -- README now includes full setup guide and feature overview for automatic API documentation with Scramble.
- **Database seeding section** in README.

### Fixed
- **Validation rules default to `required`** -- Fields now default to `nullable: false`, generating `required|string|max:255` instead of `sometimes|string|max:255`. This fixes the bug where POSTing an empty body returned 201 instead of 422.
- **`delete:fullapi` did not clean `routes/api.php`** -- Routes were left behind after deleting an entity, causing "undefined controller" errors.

### Changed
- `FieldDefinition` constructor: `nullable` parameter default changed from `true` to `false`.
- Laravel 12 added to supported versions (`^12.0` in composer.json).
- Updated requirements in README: PHP >= 8.1, Laravel 10.x / 11.x / 12.x.

## [3.2.0] - 2026-03-15

### Added
- **Interactive wizard** -- `--interactive` flag launches a step-by-step guided setup: entity name, fields (with type, nullable, unique, default), relationships, options, preview, and confirmation
- **Sanctum authentication** -- `--auth` flag scaffolds a complete auth system: AuthController (register/login/logout/user), LoginRequest, RegisterRequest, auth routes, and wraps API resources in `auth:sanctum` middleware
- **Auto-generated tests** -- Feature tests (CRUD endpoints) and Unit tests (Service layer) are now generated for every entity
- **Postman collection export** -- `--postman` flag generates a ready-to-import Postman v2.1 JSON collection with all endpoints and sample data
- **Soft Deletes support** -- `--soft-deletes` flag adds the SoftDeletes trait, migration column, restore/forceDelete controller and service methods, and dedicated routes
- **Query parameter filtering** -- All generated `index` endpoints now accept query parameters to filter on any fillable field
- **Complete generator implementations** -- All 9 generator classes (Controller, DTO, Factory, Migration, Policy, Request, Resource, Seeder, Service) are now fully implemented following the AbstractGenerator pattern
- **FeatureTestGenerator** and **UnitTestGenerator** for automatic test scaffolding
- **PostmanExporter** service for collection generation
- **AuthGenerator** service for Sanctum auth scaffolding
- `unique` and `default` field constraints support in FieldDefinition, MigrationGenerator, and RequestGenerator
- New stubs: `test.feature.stub`, `test.unit.stub`, `auth.controller.stub`, `auth.login-request.stub`, `auth.register-request.stub`

### Fixed
- **StubLoader placeholder matching** -- Fixed a bug where `{{placeholder}}` syntax in stubs was not matched correctly (single vs double braces)
- **DTO stub** -- Replaced legacy `{$variable}` syntax with standard `{{placeholder}}` format
- **Policy stub** -- Removed heredoc wrapper and fixed placeholder syntax
- Empty stubs (service, request, factory, migrations, seed) now contain proper templates

### Changed
- **MakeApiCommand** is now the active command (replaces the legacy MakeApi command)
- Command signature updated: `make:fullapi {name?} {--fields=} {--soft-deletes} {--postman} {--auth} {--interactive}`
- ServiceProvider now registers all 12 generators (including test generators) plus AuthGenerator
- Generated controllers now accept `Request $request` in `index()` for filtering
- Generated services now accept `array $filters` in `getAll()` method
- Generated migrations now support `->unique()` and `->default()` modifiers
- Generated validation rules now include `unique` constraint when applicable
- `deleteCompleteApi()` now also cleans up generated test files
- PHPStan configuration cleaned up (removed deprecated options)

## [3.0.1] - 2025-06-28

### 📚 Documentation & Polish

### Updated
- **Documentation Improvements**
  - Completely updated README.md with modern features and architecture examples
  - Added comprehensive usage examples with new syntax
  - Improved installation and quick start guides
  - Added architecture overview with Service Layer and DTO examples
  - Enhanced field types documentation
  - Added configuration and testing sections

### Fixed
- Minor documentation formatting and consistency issues
- Updated examples to reflect current v3.0+ architecture

### Added
- Better code examples showing modern PHP 8.1+ features
- Enhanced Quick Start section with single entity and bulk generation examples
- Comprehensive field types and relationship documentation

## [3.0.0] - 2025-06-28

### 🚀 Major Refactoring - Clean Architecture Implementation

This is a major release that completely refactors the package architecture for better maintainability, extensibility, and professionalism.

### Added
- **Clean Architecture Implementation**
  - Value Objects for domain modeling (EntityDefinition, FieldDefinition, RelationshipDefinition)
  - Service Layer pattern with proper dependency injection
  - Contracts/Interfaces for better testability
  - Professional error handling with custom exceptions

- **Enhanced Generator System**
  - AbstractGenerator base class for extensibility
  - Improved stub system with better placeholder handling
  - Support for complex relationships and inheritance
  - Type-safe field definitions and validation

- **Developer Experience**
  - Comprehensive PHPDoc comments
  - PHPStan level 8 static analysis
  - GitHub Actions CI/CD pipeline
  - Professional contributing guidelines
  - Comprehensive test structure

- **New Features**
  - JSON parser with robust error handling
  - Field parser with validation
  - Stub loader system
  - Professional configuration system

### Changed
- **Architecture**: Complete rewrite using clean architecture principles
- **Type Safety**: Full PHP 8.1+ type declarations with readonly properties
- **Error Handling**: Professional exception handling throughout
- **Code Quality**: SOLID principles compliance
- **Documentation**: Complete rewrite with professional formatting

### Fixed
- **Model Generation**: Fixed issues with relationships and inheritance
- **JSON Parsing**: Better handling of different JSON formats
- **Stub Processing**: Resolved placeholder replacement issues
- **Field Types**: Improved type mapping and validation

### Technical Improvements
- **PHP 8.1+ Features**: Constructor property promotion, readonly classes, match expressions
- **Dependency Injection**: Proper DI container usage throughout
- **Static Analysis**: PHPStan level 8 compliance
- **Code Style**: Laravel Pint formatting
- **Testing**: Comprehensive test structure

### Breaking Changes
⚠️ **This is a major version with breaking changes**
- Namespace changes for better organization
- Service provider restructuring
- Command signature improvements
- Configuration format updates
- 🏗️ **Complete Architecture Refactoring**
  - Value Objects for type-safe domain modeling
  - Service Layer pattern implementation
  - Dependency Injection container integration
  - Clean Architecture principles
  - SOLID principles compliance

- 🔧 **New Features**
  - Professional DTO generation with readonly classes
  - Enhanced JSON parsing with relationship support
  - Configurable field types and validation rules
  - Extensible generator system
  - Custom exceptions and error handling

- 📁 **Improved Project Structure**
  - Contracts/Interfaces for better testability
  - Support classes for utilities
  - Organized generators by responsibility
  - Professional documentation

- 🚀 **Enhanced Code Generation**
  - Type-safe PHP 8.1+ code generation
  - Improved stub system with better templating
  - Relationship handling (One-to-One, One-to-Many, Many-to-Many)
  - Foreign key management
  - Fillable properties automation

- 🧪 **Quality Improvements**
  - PHPStan level 8 compliance
  - Comprehensive test structure
  - GitHub Actions CI/CD pipeline
  - Code style with Laravel Pint
  - Professional documentation

### Changed
- **Breaking**: Refactored entire codebase for clean architecture
- **Breaking**: Updated minimum PHP version to 8.1
- **Breaking**: New namespace structure
- Improved error messages and validation
- Enhanced JSON data parsing logic
- Better relationship detection and handling

### Fixed
- Model generation with proper inheritance handling
- Duplicate import statements
- Foreign key generation issues
- Stub placeholder processing
- Route generation and management

### Removed
- Legacy code patterns
- Outdated stub formats
- Unnecessary dependencies

## [2.0.6] - Previous Version
- Legacy implementation with basic functionality

---

## Migration Guide from 2.x to 3.0

### What's Changed
1. **PHP Version**: Minimum PHP 8.1 required
2. **Architecture**: Complete refactoring to clean architecture
3. **Type Safety**: Full type declarations throughout
4. **Better Error Handling**: Custom exceptions with clear messages

### How to Upgrade
1. Update your PHP version to 8.1+
2. Update the package: `composer update nameless/laravel-api-generator`
3. Clear your cache: `php artisan cache:clear`
4. Re-generate your APIs to benefit from new features

The package maintains backward compatibility for the main commands:
- `php artisan make:fullapi EntityName --fields="field:type"`
- `php artisan make:fullapi` (JSON mode)
