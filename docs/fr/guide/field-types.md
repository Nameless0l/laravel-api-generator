# Types de champs & clés primaires

Les champs se déclarent en paires `nom:type`, séparées par des virgules :

```bash
php artisan make:fullapi Product --fields="name:string,price:decimal,stock:integer,meta:json"
```

## Types supportés

| Type | Colonne BDD | Type PHP | Règle de validation |
|------|-------------|----------|---------------------|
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

Chaque type se propage dans toute la pile : colonne de migration, règles de validation, cast du modèle, valeur de factory, type de propriété du DTO et `@property` du PHPDoc.

Quand vos règles comparent un `time` avec `after`, `before` ou `date_equals`, un `regex` des deux mêmes formats remplace `date_format`, car Laravel ne compare qu'avec son premier format.

## Taille des colonnes

Dans un fichier de schéma, les [règles](/fr/guide/schema-files#regles-de-validation) d'un champ dimensionnent aussi sa colonne, pour que la base puisse contenir ce que la request accepte :

| Dans le schéma | Colonne |
|----------------|---------|
| `address: { type: string, rules: 'max:500' }` | `string('address', 500)` |
| `link: { type: string, unique: true, rules: 'max:2048' }` | `string('link', 768)->unique()`, avec `max:768` dans les requests |
| `budget: { type: decimal, rules: 'min:0\|max:100000000' }` | `decimal('budget', 11, 2)` |
| `rate: { type: decimal, rules: 'decimal:0,4' }` | `decimal('rate', 10, 4)`, avec le cast `decimal:4` |
| `total: { type: integer, rules: 'max:5000000000' }` | `bigInteger('total')` |

- **`string`** : la longueur de `max`, `between` ou `size`, 255 au minimum. Au-delà de 1000 caractères, la colonne est un `text`, et au-delà de 16383 un `longText`. Une chaîne `unique` s'arrête à 768 caractères, le maximum que MySQL peut indexer, et une chaîne `primary` à 255, comme les clés étrangères qui la visent. Une chaîne avec une valeur par défaut s'arrête à 1000, car MySQL refuse une valeur par défaut littérale sur un `text`. Les requests reçoivent le même `max` quand les règles permettent plus.
- **`text`** : un `longText` quand les règles permettent plus de 16383 caractères.
- **`decimal`** : 6 chiffres avant la virgule et 2 après, davantage quand les bornes (`min`, `max`, `between`, `size`, `gt`, `gte`, `lt`, `lte`), le nombre de chiffres (`digits`, `digits_between`, `max_digits`), la valeur par défaut, `multiple_of` ou `decimal:a,b` en demandent plus. Un côté que les règles laissent ouvert est borné par la colonne : `rules: 'min:0'` donne `min:0|max:999999.99`, et une valeur plus grande reçoit un 422.
- **`integer`** : un `bigInteger` quand ces bornes, ce nombre de chiffres ou la valeur par défaut ne tiennent pas sur 32 bits. Aucune borne n'est ajoutée, donc prenez `bigint` pour les nombres au-delà de 2147483647.
- **`float`** : un `double`, sans bornes. Il convient aux coordonnées et aux mesures, et `decimal` convient aux montants.

Au-delà de 14 chiffres en tout, le DTO garde un `decimal` sous forme de `string`, car un float PHP perd les derniers en route vers la base. Un nombre JSON est exact jusqu'à 15 chiffres : envoyez un montant plus long sous forme de chaîne. SQLite n'a pas de décimal exact et arrondit ces montants à la lecture.

## Champs enum natifs

```bash
php artisan make:fullapi Article --fields="title:string,status:enum(draft,published,archived)"
```

Une seule définition de champ produit toute la chaîne. Voici le code qu'écrit la commande ci-dessus, réduit aux lignes qui concernent l'enum :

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

```php [Modèle]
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

L'enum porte le nom de l'entité et du champ, `ArticleStatus` ici, si bien que deux entités peuvent avoir chacune leur `status`.

Dans un fichier de schéma :

```yaml
status: enum(draft,published) default=draft
```

## Clés primaires personnalisées

Ajoutez `:primary` (CLI) ou le modificateur `primary` (fichier de schéma) pour faire d'un champ la clé primaire à la place de l'`id` auto-incrémenté :

```bash
php artisan make:fullapi Country --fields="code:string:primary,name:string"
```

Toute la pile suit automatiquement :

- Migration : `$table->string('code')->primary()`, pas de `$table->id()`
- Modèle : `$primaryKey`, `$incrementing = false`, `$keyType` déclarés
- **Relations entrantes** : la FK est nommée `country_code`, typée comme la clé, avec `->references('code')` dans la migration et `exists:countries,code` en validation
- Les tests générés utilisent `getKey()` pour passer avec les deux styles de clé

## Nullable, unique et valeurs par défaut

En ligne de commande, ajoutez `:nullable` ou `:unique` à un champ :

```bash
php artisan make:fullapi Product --fields="sku:string:unique,description:text:nullable"
```

Pour les valeurs par défaut, utilisez l'[assistant interactif](/fr/guide/generating#assistant-interactif) ou un [fichier de schéma](/fr/guide/schema-files), qui accepte un raccourci ou un mapping et prend vos propres [règles de validation](/fr/guide/schema-files#regles-de-validation) :

```yaml
fields:
  title: string
  slug: string unique
  content: text nullable
  views: { type: integer, default: 0 }
```

<!-- VIDEO #2 (YouTube) : décommenter et renseigner VIDEO_ID quand la vidéo est en ligne, puis la placer en haut de page :
<div style="position:relative;padding-bottom:56.25%;height:0;margin:16px 0">
  <iframe src="https://www.youtube-nocookie.com/embed/VIDEO_ID" style="position:absolute;top:0;left:0;width:100%;height:100%;border:0" title="Enums et clés primaires personnalisées" allowfullscreen loading="lazy"></iframe>
</div>
-->
