# Field Types & Primary Keys

Fields are declared as `name:type` pairs, comma-separated:

```bash
php artisan make:fullapi Product --fields="name:string,price:decimal,stock:integer,meta:json"
```

## Supported types

| Type | Database column | PHP type | Validation rule |
|------|----------------|----------|-----------------|
| `string` | `VARCHAR(255)` | `string` | `string\|max:255` |
| `text` | `TEXT` | `string` | `string` |
| `integer` / `int` | `INTEGER` | `int` | `integer` |
| `bigint` | `BIGINTEGER` | `int` | `integer` |
| `boolean` / `bool` | `BOOLEAN` | `bool` | `boolean` |
| `float` | `DOUBLE` | `float` | `numeric` |
| `decimal` | `DECIMAL(8,2)` | `float` | `numeric\|between:-999999.99,999999.99` |
| `json` | `JSON` | `array` | `array` |
| `date` | `DATE` | `DateTimeInterface` | `date` |
| `time` | `TIME` | `string` | `date_format:H:i,H:i:s` |
| `datetime` | `DATETIME` | `DateTimeInterface` | `date` |
| `timestamp` | `TIMESTAMP` | `DateTimeInterface` | `date` |
| `uuid` | `UUID` | `string` | `uuid` |
| `enum(a,b,...)` | `ENUM('a','b')` | backed enum + cast | `Rule::enum()` |

Every type flows through the whole stack: migration column, validation rules, model cast, factory value, DTO property type and PHPDoc `@property`.

When your rules compare a `time` with `after`, `before` or `date_equals`, a `regex` of the same two formats replaces `date_format`, because Laravel compares with its first format only.

## Column sizes

In a schema file, the [rules](/guide/schema-files#validation-rules) of a field also size its column, so the database can hold what the request accepts:

| In the schema | Column |
|---------------|--------|
| `address: { type: string, rules: 'max:500' }` | `string('address', 500)` |
| `link: { type: string, unique: true, rules: 'max:2048' }` | `string('link', 768)->unique()`, with `max:768` in the requests |
| `budget: { type: decimal, rules: 'min:0\|max:100000000' }` | `decimal('budget', 11, 2)` |
| `rate: { type: decimal, rules: 'decimal:0,4' }` | `decimal('rate', 10, 4)`, with the `decimal:4` cast |
| `total: { type: integer, rules: 'max:5000000000' }` | `bigInteger('total')` |

- **`string`**: the length of `max`, `between` or `size`, 255 at least. Above 1000 characters the column is a `text`, and above 16383 a `longText`. A `unique` string stops at 768 characters, the most MySQL can index, and a `primary` one at 255, like the foreign keys toward it. A string with a default stops at 1000, because MySQL refuses a literal default on a `text`. The requests get the same `max` when the rules allow more.
- **`text`**: a `longText` when the rules allow more than 16383 characters.
- **`decimal`**: 6 digits before the point and 2 after it, more when the bounds (`min`, `max`, `between`, `size`, `gt`, `gte`, `lt`, `lte`), the number of digits (`digits`, `digits_between`, `max_digits`), the default, `multiple_of` or `decimal:a,b` need them. A side the rules leave open is bounded by the column: `rules: 'min:0'` gives `min:0|max:999999.99`, and a larger value answers 422.
- **`integer`**: a `bigInteger` when these bounds, this number of digits or the default do not fit in 32 bits. No bound is added, so use `bigint` for numbers above 2147483647.
- **`float`**: a `double`, without bounds. It suits coordinates and measurements, and `decimal` suits amounts.

Above 14 digits in all, the DTO holds a `decimal` as a `string`, because a PHP float loses the last ones on its way to the database. A JSON number is exact up to 15 digits: send a longer amount as a string. SQLite has no exact decimal and rounds these amounts when it reads them back.

## Native enum fields

```bash
php artisan make:fullapi Article --fields="title:string,status:enum(draft,published,archived)"
```

One field definition produces the entire chain. Here is the code the command above writes, trimmed to the lines the enum touches:

::: code-group

```php [Enum]
namespace App\Enums;

enum ArticleStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';
}
```

```php [Model]
/**
 * @property int $id
 * @property string $title
 * @property ArticleStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Article extends Model
{
    use HasFactory;

    protected $fillable = ['title', 'status'];

    protected function casts(): array
    {
        return [
            'status' => ArticleStatus::class,
        ];
    }
}
```

```php [Request]
public function rules(): array
{
    return [
        'title' => 'required|string|max:255',
        'status' => ['required', Rule::enum(ArticleStatus::class)],
    ];
}
```

```php [Factory]
public function definition(): array
{
    return [
        'title' => fake()->word(),
        'status' => fake()->randomElement(ArticleStatus::cases()),
    ];
}
```

```php [Migration]
Schema::create('articles', function (Blueprint $table) {
    $table->id();
    $table->string('title');
    $table->enum('status', ['draft', 'published', 'archived']);
    $table->timestamps();
});
```

:::

The enum is named after the entity and the field, `ArticleStatus` here, so two entities can each have their own `status`.

In a schema file:

```yaml
status: enum(draft,published) default=draft
```

## Custom primary keys

Append `:primary` (CLI) or the `primary` modifier (schema file) to make a field the primary key instead of the default auto-increment `id`:

```bash
php artisan make:fullapi Country --fields="code:string:primary,name:string"
```

The whole stack follows automatically:

- Migration: `$table->string('code')->primary()`, no `$table->id()`
- Model: `$primaryKey`, `$incrementing = false`, `$keyType` declared
- **Incoming relations**: the FK is named `country_code`, typed like the key, with `->references('code')` in the migration and `exists:countries,code` in validation
- Generated tests use `getKey()` so they pass with either key style

## Nullable, unique and defaults

On the command line, append `:nullable` or `:unique` to a field:

```bash
php artisan make:fullapi Product --fields="sku:string:unique,description:text:nullable"
```

For defaults, use the [interactive wizard](/guide/generating#interactive-wizard) or a [schema file](/guide/schema-files), which accepts a shorthand or a mapping and takes your own [validation rules](/guide/schema-files#validation-rules):

```yaml
fields:
  title: string
  slug: string unique
  content: text nullable
  views: { type: integer, default: 0 }
```

<!-- VIDEO #2 (YouTube): uncomment and set VIDEO_ID once the video is online, then move it near the top of the page:
<div style="position:relative;padding-bottom:56.25%;height:0;margin:16px 0">
  <iframe src="https://www.youtube-nocookie.com/embed/VIDEO_ID" style="position:absolute;top:0;left:0;width:100%;height:100%;border:0" title="Enums and custom primary keys done right" allowfullscreen loading="lazy"></iframe>
</div>
-->
