# Schémas YAML & JSON

Décrivez toute votre API dans un fichier déclaratif et versionnable : committez-le, relisez-le en PR, régénérez à volonté.

## Schéma YAML

Créez `api-schema.yaml` à la racine du projet :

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

Quand `api-schema.yaml` (ou `.yml` / `.json`) existe à la racine du projet, le flag devient même optionnel : un simple `php artisan make:fullapi` le détecte automatiquement.

## Syntaxe des champs

Les champs acceptent un raccourci (`title: string`) ou un mapping complet quand il faut des clés supplémentaires comme `rules` :

```yaml
fields:
  title: string
  slug: string unique
  excerpt: text nullable
  code: string primary
  status: enum(draft,published) default=draft
  views: { type: integer, default: 0, rules: 'min:0' }
```

`unique`, `nullable` et `default=` décorent le raccourci, et `primary` promeut le champ en [clé primaire personnalisée](/fr/guide/field-types).

## Règles de validation

`rules` s'ajoute aux [règles du type](/fr/guide/field-types#types-supportes). Écrivez une chaîne séparée par des `|`, ou une liste avec une règle par élément :

| Dans le schéma | Dans la request de création |
|----------------|-----------------------------|
| `views: { type: integer, default: 0, rules: 'min:0' }` | `required\|integer\|min:0` |
| `email: { type: string, rules: email }` | `required\|string\|max:255\|email` |
| `title: { type: string, rules: 'max:120' }` | `required\|string\|max:120` |
| `phone: { type: string, rules: 'numeric\|digits:9' }` | `required\|numeric\|digits:9` |
| `nickname: { type: string, nullable: true, rules: 'required_if:kind,vip' }` | `nullable\|string\|max:255\|required_if:kind,vip` |

Une règle du type s'efface devant la vôtre quand les deux règlent la même chose :

- `max`, `between` et `size` remplacent `max:255` ;
- une règle d'un autre type, comme `numeric`, `boolean`, `array` ou `mimes`, remplace `string` et `max:255` ;
- `date_format` remplace `date` ;
- `nullable`, `sometimes`, `filled`, `present` et les règles conditionnelles (`required_if`, `prohibited_unless`, `exclude_if`...) remplacent `required`. La colonne reste `NOT NULL` : rendez aussi le champ nullable, ou donnez-lui une valeur par défaut, quand il peut être absent. Un avertissement `field_may_be_absent` nomme les champs concernés.

Vos règles suivent celles du type, et `Rule::enum()` sur un champ enum. Seuls `required` et les exclusions (`exclude_if`, `exclude_unless`...) passent avant, pour qu'une valeur vide ou exclue ne soit pas validée selon le type. La request de mise à jour place `sometimes` devant, comme pour tous les champs.

Une date ou une heure peut arriver dans n'importe quel `date_format` qui contient la valeur entière, comme `d/m/Y` ou `h:i A` : le DTO la réécrit pour la base. L'API répond toujours avec des dates ISO.

Un `|` dans le motif d'un `regex` ou d'un `not_regex` ne le coupe pas, dans une chaîne comme dans une liste :

```yaml
country: { type: string, rules: 'size:2|regex:/^(FR|CM)$/' }
```

La longueur et les bornes que vous déclarez [dimensionnent aussi la colonne](/fr/guide/field-types#taille-des-colonnes).

## Parents facultatifs

Un `belongsTo` est obligatoire par défaut. Pour le rendre facultatif, déclarez sa clé étrangère comme un champ nullable à côté de la relation :

```yaml
Invoice:
  fields:
    number: string
    customer_id: bigint nullable
  relations:
    customer: belongsTo Customer
```

La relation écrit toujours la colonne, sous la forme `foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete()`. L'API accepte alors une facture sans `customer_id` ou avec `null`, et supprimer un client conserve ses factures. Une relation d'une entité avec elle-même, comme `parent: belongsTo Category` sur `Category`, est toujours facultative : la première ligne n'a pas de parent.

Le champ porte le nom de la clé étrangère : celui de la relation suivi de `_id`, ou de la clé du parent quand elle est [personnalisée](/fr/guide/field-types#cles-primaires-personnalisees), comme `branch_uuid`. Seul `nullable` en est retenu. Quand le champ a aussi `unique`, une valeur par défaut, des règles ou des valeurs d'enum, un avertissement `foreign_key_field` indique qu'ils ont été écartés.

## Options

Les options peuvent être globales (sous `options:`) ou par entité :

| Option | Effet |
|--------|-------|
| `soft_deletes: true` | Trait SoftDeletes + endpoints restore/force-delete |
| `query_builder: true` | Filtrage & tri Spatie QueryBuilder sur l'index |
| `pest: true` | Tests Pest au lieu de PHPUnit |
| `json_api: true` | Resources JSON:API (Laravel 12.45+, resources classiques sur les versions antérieures) |
| `mcp: true` | Outils MCP et serveur pour les agents (demande `laravel/mcp`). Voir [Outils MCP pour votre API](/fr/guide/mcp-tools) |

## Autocomplétion dans l'éditeur

Le package fournit un JSON Schema de ce format. Faites-y pointer la première ligne du fichier, et tout éditeur qui fait tourner le serveur de langage YAML complète les clés et les types, et signale les fautes de frappe comme `strng` ou `nulable` avant la génération :

```yaml
# yaml-language-server: $schema=https://nameless0l.github.io/laravel-api-generator/schema/api-schema.json
```

L'[extension VS Code](/fr/guide/extension/) applique d'elle-même le schéma à `api-schema.yaml`, `api-schema.yml` et `api-schema.json`. Hors ligne, le même fichier se trouve dans `vendor/nameless/laravel-api-generator/resources/schema/api-schema.json`.

Hors de l'éditeur, `make:fullapi` génère quand même un champ de type inconnu comme une colonne `string`, et le signale par un avertissement `unknown_field_type` qui nomme le champ.

## Ce que vous obtenez gratuitement

- **Relations inverses synthétisées** : déclarez `posts: hasMany Post` sur `Category`, et `Post` reçoit le `belongsTo` et sa colonne de migration `category_id`. [Détails](/fr/guide/relationships).
- **Ordre sûr pour les clés étrangères** : les entités sont générées parents d'abord, `php artisan migrate` ne trébuche jamais sur une table manquante.
- **Pivots automatiques** : chaque `belongsToMany` crée sa migration pivot.

## Mode JSON en masse (`class_data.json`)

Le format historique de génération en masse, toujours pleinement supporté : créez `class_data.json` à la racine du projet et lancez `php artisan make:fullapi` sans argument. Voir [Relations → Mode JSON](/fr/guide/relationships#mode-json-class-data-json) pour le format, ou [téléchargez le schéma Blog d'exemple](https://github.com/Nameless0l/laravel-api-generator/blob/main/examples/class_data.json).

::: tip Compatible IA
Un fichier YAML unique décrivant toute une API est une cible idéale pour un assistant IA : demandez un schéma à votre modèle préféré, relisez-le, générez. L'assistant ne peut pas halluciner de chemins de fichiers, puisque c'est le générateur qui décide de l'arborescence. Avec Laravel Boost, l'agent apprend ce format grâce au skill du package : voir [Outils et agents](/fr/guide/integrations#agents-ia).
:::
