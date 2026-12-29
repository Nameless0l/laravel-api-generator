# Relations

Les relations se déclarent dans les [fichiers de schéma](/fr/guide/schema-files), les [diagrammes Mermaid](/fr/guide/mermaid), `class_data.json`, l'assistant interactif, ou sont détectées automatiquement [depuis votre base](/fr/guide/from-database).

## Déclarez un côté, obtenez les deux

Dans les fichiers de schéma, les diagrammes Mermaid et `class_data.json`, déclarer un seul côté d'un `belongsTo` / `hasOne` / `hasMany` / `belongsToMany` suffit : la relation inverse **et sa colonne FK dans la migration** sont synthétisées automatiquement, exactement comme le fait `--from-database` :

```yaml
entities:
  Category:
    fields:
      name: string unique
    relations:
      posts: hasMany Post
  Post:
    fields:
      title: string
```

Ici, `Post` reçoit le `belongsTo Category` et la colonne `category_id` sans une ligne de plus. Si les deux côtés sont déclarés, ils sont dédupliqués.

## Vocabulaire Eloquent

Les fichiers de schéma utilisent directement les noms de méthodes Eloquent :

| Déclaration | Méthode Eloquent | Clé étrangère |
|-------------|------------------|---------------|
| `author: belongsTo User` | `belongsTo()` | Sur la table courante |
| `posts: hasMany Post` | `hasMany()` | Sur la table liée |
| `profile: hasOne Profile` | `hasOne()` | Sur la table liée |
| `tags: belongsToMany Tag` | `belongsToMany()` | Table pivot, créée automatiquement |

Les entités sont générées **parents d'abord**, pour que les migrations s'exécutent dans un ordre sûr vis-à-vis des clés étrangères, et les migrations pivot sont créées automatiquement pour chaque `belongsToMany`.

Un `belongsTo` est obligatoire, et sa clé étrangère agit en cascade : supprimer le parent supprime ses enfants. Pour le rendre facultatif, déclarez cette clé étrangère comme un champ nullable. Voir [Parents facultatifs](/fr/guide/schema-files#parents-facultatifs).

## Clés étrangères dans les réponses

La resource liste la clé de chaque `belongsTo`, sous le nom que prennent les requests :

```json
{ "data": { "id": 1, "number": "F-001", "customer_id": 7, "created_at": "...", "updated_at": "..." } }
```

Un parent facultatif non renseigné donne `null`. Une [resource JSON:API](/fr/guide/schema-files#options) ne liste pas les clés, car le format les exclut des attributs : lisez le parent avec `?include=customer`. Laravel a besoin d'une resource JSON:API sur le parent aussi, donc activez `json_api` dans les `options` globales.

## Noms personnalisés

Écrivez une relation sous forme de mapping pour choisir le nom de sa clé étrangère, de sa table pivot ou de ses colonnes de morph :

```yaml
Rental:
  relations:
    borrower: { type: belongsTo, model: Reader, foreignKey: reader_id }
Shelf:
  relations:
    stickers: { type: belongsToMany, model: Sticker, pivotTable: shelf_labels }
Remark:
  relations:
    subject: { type: morphTo, name: remarkable }
```

La migration et le modèle l'utilisent tous les deux : `borrower()` renvoie `$this->belongsTo(Reader::class, 'reader_id')`. Un `foreignKey` sur un `hasMany` ou un `hasOne` nomme la colonne de l'enfant.

## Relations polymorphiques

Les fichiers de schéma supportent `morphTo`, `morphOne` et `morphMany` :

```yaml
entities:
  Post:
    fields:
      title: string
    relations:
      comments: morphMany Comment
  Comment:
    fields:
      body: text
    relations:
      commentable: morphTo
```

`morphTo` émet `$table->nullableMorphs('commentable')` dans la migration, ou `nullableUuidMorphs` quand ses parents ont une clé `uuid`, et `morphTo()` sur le modèle ; `morphOne` / `morphMany` pointent en retour avec le bon nom de morph. L'introspection de base détecte automatiquement les paires de colonnes `*_type` / `*_id` comme `morphTo`.

La relation écrit les deux colonnes, donc un champ nommé `commentable_id` ou `commentable_type` quitte l'entité, comme celui d'une [clé étrangère](/fr/guide/schema-files#parents-facultatifs).

## Les clés primaires personnalisées se propagent

Quand une entité liée utilise une [clé primaire personnalisée](/fr/guide/field-types#cles-primaires-personnalisees), chaque relation entrante suit : nom de la FK (`country_code`), type de colonne, `->references('code')` et la règle de validation `exists:countries,code`. La colonne a exactement le type de la clé, comme MySQL l'exige, et une clé nommée `id` (`id: uuid primary`) est suivie aussi. Une table pivot suit les clés des deux côtés.

## Mode JSON (`class_data.json`)

La génération en masse depuis JSON utilise des tableaux de relations explicites :

| Clé JSON | Méthode Eloquent |
|----------|------------------|
| `oneToOneRelationships` | `hasOne()` |
| `oneToManyRelationships` | `hasMany()` |
| `manyToOneRelationships` | `belongsTo()` |
| `manyToManyRelationships` | `belongsToMany()` |

```json
[
  {
    "name": "User",
    "attributes": [{ "name": "name", "_type": "string" }],
    "oneToManyRelationships": [{ "role": "posts", "comodel": "Post" }]
  },
  {
    "name": "Post",
    "attributes": [{ "name": "title", "_type": "string" }],
    "manyToOneRelationships": [{ "role": "user", "comodel": "User" }]
  }
]
```

L'héritage de modèle est aussi supporté via la clé `"parent"`.

## Les relations dans le PHPDoc

Chaque relation atterrit dans le docblock du modèle, donc votre IDE autocomplète `$post->comments` immédiatement :

```php
/**
 * @property-read Category $category
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Comment> $comments
 */
```

<!-- VIDEO #3 (YouTube) : décommenter et renseigner VIDEO_ID quand la vidéo est en ligne, puis la placer en haut de page :
<div style="position:relative;padding-bottom:56.25%;height:0;margin:16px 0">
  <iframe src="https://www.youtube-nocookie.com/embed/VIDEO_ID" style="position:absolute;top:0;left:0;width:100%;height:100%;border:0" title="Les relations sans boilerplate" allowfullscreen loading="lazy"></iframe>
</div>
-->
