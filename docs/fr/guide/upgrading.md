# Passer à la 4.0

La 4.0 est une version majeure. Cette page liste ce qui change quand un projet passe de la 3.x à la 4.0. La [dernière section](#apres-la-4-2) concerne les entités générées par la 4.0, la 4.1 ou la 4.2.

## Laravel 12 ou 13

La 4.0 demande Laravel 12 ou 13. Composer choisit seul la bonne branche : sur un projet Laravel 10 ou 11, la commande d'installation habituelle installe la 3.15, qui contient tous les correctifs du générateur publiés avant la 4.0.

```bash
composer require --dev nameless/laravel-api-generator
```

Une fois le projet passé en Laravel 12 ou 13, mettez le package à jour :

```bash
composer require --dev nameless/laravel-api-generator:^4.0
```

Le serveur MCP demande toujours `laravel/mcp`, qui exige Laravel 12.41 ou plus récent sur la branche 12.x.

## Régénérer vos entités

Mettre le package à jour ne modifie aucun fichier de votre projet. Les changements ci-dessous arrivent sur une entité quand vous la régénérez. Les fichiers modifiés à la main depuis que le générateur les a écrits sont conservés et nommés dans un avertissement `modified_file_kept`. Reportez-y les changements décrits ici, ou régénérez-les avec `--force` puis refaites vos modifications, car le nouveau DTO n'accepte que les nouvelles requests.

## Contrôleurs et routes

Les contrôleurs reçoivent le modèle par la liaison de route (route model binding), donc `show(Post $post)` remplace `show(int|string $id)` et son appel à `find()`. La variable porte le nom du paramètre que déclare `Route::apiResource()`, en général le singulier en minuscules (`$post`, `$blogpost`) et parfois autre chose (`$medium` pour `Media`), car la liaison se fait uniquement par le nom.

Avec `--soft-deletes`, les routes de restauration et de suppression définitive prennent le même paramètre et appellent `withTrashed()`, pour qu'un modèle supprimé en soft delete soit toujours trouvé :

```
POST   /api/posts/{post}/restore
DELETE /api/posts/{post}/force-delete
```

Régénérer l'entité remplace les routes `{id}` écrites par la 3.x. `restore` renvoie maintenant la ressource restaurée au lieu d'un message, et les suppressions répondent `204 No Content`.

## Policies

Chaque action du contrôleur interroge d'abord la policy de l'entité, avec `Gate::authorize()`. Les policies générées acceptent les invités (`?User $user`) et renvoient `true`, donc une API sans `--auth` reste publique tant que vous ne restreignez pas une policy. Si `update()` renvoie `false`, par exemple, `PATCH /api/posts/1` répond 403.

Une policy générée par la 3.x type son premier paramètre en `User $user`, ce que Laravel comprend comme « pas d'invités ». Sur une API sans authentification, chaque requête recevrait un 403. Régénérez la policy, ou rendez ce paramètre nullable.

`store` et `update` valident la requête avant que la policy s'exécute, donc un client refusé par la policy reçoit quand même un 422 si ses données sont invalides. Si cela compte pour votre API, déplacez la vérification dans la méthode `authorize()` de la request.

## Requests Store et Update

`PostRequest` devient `StorePostRequest` et `UpdatePostRequest`. La request de mise à jour préfixe chaque règle par `sometimes`, pour qu'un PATCH puisse n'envoyer que les champs qu'il modifie, et ses règles d'unicité ignorent toujours la ligne en cours. Les champs nullables sont validés avec `nullable` au lieu de `sometimes`, ce qui accepte un `null` explicite.

Après régénération, l'ancien `PostRequest.php` ne sert plus. La génération le signale (`legacy_request`) jusqu'à ce que vous ayez déplacé vos propres règles dans les nouvelles requests et supprimé le fichier. `delete:fullapi` le supprime avec le reste.

## DTO et mises à jour partielles

Le DTO est construit depuis `$request->validated()` et retient les champs envoyés par la requête. Ses propriétés sont nullables avec `null` par défaut, et `toArray()` ne renvoie que les champs envoyés. Les services enregistrent `$dto->toArray()`, donc un PATCH laisse les autres colonnes intactes. Un DTO que vous construisez vous-même, comme le font les tests unitaires générés, enregistre toujours toutes ses propriétés.

Un champ nommé `provided` est refusé, car le DTO garde sous ce nom la liste des champs envoyés.

## Index paginé

L'index est paginé, filtrable et triable sans package supplémentaire. `GET /api/posts?filter[status]=draft&sort=-created_at&page=2&per_page=20` répond `data`, `links` et `meta`, et la méthode du service derrière, `getAll()`, devient `paginate(array $query)`. Les clients qui lisaient toute la liste d'un coup reçoivent maintenant 15 éléments par page, et les filtres simples de la 3.x (`?status=draft`) deviennent `filter[status]=draft`. Avec `--query-builder`, les filtres cherchent une valeur exacte au lieu de la recherche partielle par défaut de Spatie.

La taille de page vient d'un nouveau fichier de config, lu au moment de générer. Publiez-le avec `php artisan vendor:publish --tag=api-generator-config` pour changer la valeur par défaut de 15 ou le plafond de 100.

## Modèles et enums

Sur Laravel 13, le modèle déclare sa clé et ses colonnes fillable avec des attributs de classe. Le générateur lit la version de Laravel à chaque exécution, donc un projet Laravel 12 garde les propriétés `$primaryKey`, `$keyType`, `$incrementing` et `$fillable` :

```php
#[Table(key: 'code', keyType: 'string', incrementing: false)]
#[Fillable(['code', 'name'])]
class Country extends Model
```

`#[Table]` n'apparaît qu'avec une clé primaire personnalisée. Sur les deux versions, les casts passent de la propriété `$casts` à une méthode `casts()`, et `--add-fields` complète celle que le modèle contient.

Les enums portent le nom de l'entité et du champ : `status` sur `Post` donne `App\Enums\PostStatus` au lieu de `App\Enums\Status`, donc deux entités avec un champ `status` n'écrivent plus dans le même enum. L'enum écrit par la 3.x reste en place. La génération le signale par un avertissement `legacy_enum`, et vous le supprimez quand plus aucun code ne s'en sert. `delete:fullapi` supprime les enums de l'entité qu'il efface.

## Code généré

Les fichiers générés passent `pint --test` avec le preset Laravel : imports triés et noms de classe courts, routes comprises. `routes/api.php` importe chaque contrôleur, et régénérer une entité réécrit les références complètes écrites par la 3.x.

Quelques comportements changent au passage :

- Les champs `json` sont validés par `array` au lieu de `json`. Les clients envoient un objet ou une liste, et une chaîne JSON encodée reçoit une 422.
- Le DTO convertit aussi les champs texte, donc une date ou un code envoyé comme nombre, par exemple `20250101`, ne finit plus en erreur 500.
- La resource d'une entité à clé primaire personnalisée ne renvoie plus de clé `id`, qui valait toujours `null`.
- Les colonnes d'une relation `morphTo` acceptent `null` (`nullableMorphs`), car les requests générées ne les remplissent pas. Rattachez le propriétaire par la relation, par exemple `$post->comments()->create([...])`.

## Stubs publiés

Les stubs publiés dans `stubs/vendor/laravel-api-generator` restent prioritaires, alors comparez-les avec les nouveaux. `php artisan api-generator:validate-stubs` signale ce qui manque à un stub de la 3.x :

::: v-pre
- `request.stub` n'est plus lu. Reportez vos changements dans `request.store.stub` et `request.update.stub`, puis supprimez-le.
- `controller.stub` et `controller.query-builder.stub` demandent `{{routeParameter}}`, la variable que la route lie.
- `dto.stub` demande `{{attributesFromValidated}}` à la place de `{{attributesFromRequest}}`.
- `service.stub` et `service.query-builder.stub` doivent enregistrer `$dto->toArray()` au lieu de `get_object_vars($dto)`, sinon un PATCH effacerait les champs qu'il n'envoie pas.
- `policy.stub` demande `{{modelVariable}}`.
- `service.stub` et `service.query-builder.stub` demandent `{{allowedFilters}}`, `{{allowedSorts}}`, `{{perPage}}` et `{{maxPerPage}}`.
- `test.unit.stub` et `test.unit.pest.stub` doivent appeler `paginate()`, car `getAll()` n'existe plus.
- `model.stub` demande `{{members}}`, qui contient les traits, les propriétés, `casts()` et les relations, et `{{classAttributes}}` juste au-dessus de `class`, là où vont les attributs de Laravel 13. Un stub de modèle de la 3.x reçoit toujours `{{traits}}`, `{{fillable}}` et `{{relationships}}`, donc il génère encore un modèle qui fonctionne, avec des propriétés.
- `migrations.stub` demande `{{columns}}` pour tout le corps de la table. Les placeholders de la 3.x restent remplis.
- `request.store.stub` et `request.update.stub` demandent `{{imports}}` après l'import de `FormRequest`, pour `Rule` et les enums qu'utilisent leurs règles.

Les stubs des tests feature gagnent des placeholders facultatifs pour les nouveaux cas : `{{patchFields}}`, `{{patchAssertion}}`, `{{patchedColumns}}`, `{{softDeleteTests}}`, `{{filterField}}`, `{{primaryKey}}` et `{{sortAssertion}}`.
:::

## Retiré

- **`config/laravel-api-generator.php`**. Le générateur ne l'a jamais chargé : ses chemins, namespaces et types de champs restaient sans effet. Si vous l'avez copié dans votre projet, supprimez-le.
- **`generateFromJson()` et `deleteCompleteApi()`** sur `ApiGenerationServiceInterface`, dépréciées depuis la 3.8. Générez avec `php artisan make:fullapi` (un fichier de schéma, `class_data.json` ou toute autre source) et supprimez avec `php artisan delete:fullapi`.

## Après la 4.2

Les versions après la 4.2 écrivent des requests plus strictes et dimensionnent les colonnes. Trois choses à savoir avant de régénérer une entité écrite par la 4.2 ou une version antérieure.

**Ses requests refusent davantage.** Les `rules` déclarées remplaçaient les règles du type, et maintenant elles [s'y ajoutent](/fr/guide/schema-files#regles-de-validation) : `rules: 'min:0'` sur un entier donnait `min:0`, et donne `required|integer|min:0`. Ajoutez `sometimes` à vos règles quand les clients peuvent omettre un champ qui a une valeur par défaut. Les règles d'un champ enum, que la 4.2 ignorait, s'appliquent aussi. Un `decimal` est validé selon [sa colonne](/fr/guide/field-types#taille-des-colonnes) : `price: decimal` répond 422 au-delà de 999999.99. Déclarez un `max` plus grand pour élargir la règle et la colonne.

**Son modèle, sa resource et son DTO peuvent changer.** Un parent qui déclare un `hasOne` perd le `hasMany` que la 4.2 ajoutait pour le même enfant. Une clé étrangère qui était aussi un champ quitte la resource JSON, qui ne liste pas les clés des relations : ajoutez-la dans cette resource si vos clients la lisent. Le DTO garde un `decimal` de [plus de 14 chiffres](/fr/guide/field-types#taille-des-colonnes) sous forme de `string`.

**Sa table reste telle quelle.** Laravel n'exécute une migration qu'une fois, donc les nouvelles tailles d'une migration de création régénérée n'arrivent que dans les nouvelles bases. Modifiez les colonnes d'une table existante dans votre propre migration :

```php
Schema::table('places', function (Blueprint $table) {
    $table->string('address', 500)->change();
    $table->decimal('budget', 11, 2)->change();
    $table->double('latitude')->change();
});
```

`change()` retire les modificateurs qu'il ne répète pas, donc réécrivez `->nullable()` ou `->default(...)` quand la colonne en a un. Un parent qui devient [facultatif](/fr/guide/schema-files#parents-facultatifs) demande aussi de recréer sa contrainte :

```php
Schema::table('invoices', function (Blueprint $table) {
    $table->dropForeign(['customer_id']);
    $table->foreignId('customer_id')->nullable()->change();
    $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
});
```

Avec `--openapi`, un parent devient facultatif de lui-même quand sa propriété d'id est nullable ou absente de `required`. Listez la propriété dans `required` pour que le parent reste obligatoire.

::: v-pre
Dans un `test.feature.stub` ou un `test.feature.pest.stub` publié, `{{requiredFieldsTest}}` peut remplacer le test qui envoie un contenu vide. Il reste vide quand l'entité n'exige rien.
:::

## Après la 4.3.1

Vous êtes concerné si un champ `date`, `datetime` ou `timestamp` déclare un `date_format` qui commence par le jour, comme `d/m/Y`.

Régénérez le DTO de l'entité :

```bash
php artisan make:fullapi Invoice --only=DTO
```

**Les dates déjà enregistrées ne sont pas corrigées.** Quand le jour était inférieur ou égal à 12, le jour et le mois ont été inversés : `05/04/2026` a été enregistré comme `2026-05-04`. Au-delà de 12, l'API répondait 500 et n'enregistrait rien. Comparez les dates enregistrées à leur source avant de les modifier, car celles écrites par un seeder ou par votre propre code sont justes.

## Après la 4.3.2

Une resource générée liste les [clés étrangères](/fr/guide/relationships#cles-etrangeres-dans-les-reponses) de son entité. Les resources existantes ne changent pas d'elles-mêmes. Régénérez celles que vous voulez, ou ajoutez la ligne à la main si vous les avez modifiées :

```bash
php artisan make:fullapi Invoice --only=Resource
```

Cela ne fait qu'ajouter des champs aux réponses. Si une clé doit rester privée, comme le propriétaire d'un enregistrement, retirez sa ligne de la resource.

## Après la 4.4

Régénérer une entité écrite par la 4.4 ou une version antérieure peut changer ces fichiers :

- **Sa relation avec elle-même devient facultative.** La request accepte une ligne sans `parent_id`, alors que la colonne existante est toujours `NOT NULL`. Rendez-la nullable dans une migration à vous, comme montré [plus haut](#apres-la-4-2).
- **Son `morphTo` suit les clés de ses parents.** Seules les nouvelles bases reçoivent la colonne `uuid` ou texte. Sur une table existante, modifiez `commentable_id` vous-même.
- **Depuis une base, ses requests sont plus strictes.** Elles refusent ce que la colonne ne peut pas contenir, et une valeur déjà prise dans une colonne unique. Un `tinyint(1)` de MySQL passe d'entier à booléen : l'API répond `true` au lieu de `1`. Vérifiez les clients qui le lisent.

## Après la 4.5

Les entités générées depuis une base avec `--from-database` changent quand vous les régénérez :

- **Leurs modèles suivent la vraie table.** Son nom, sa clé primaire et ses timestamps absents sont maintenant déclarés. Un `id` que la base ne numérote pas, un UUID par exemple, est demandé dans la request.
- **Leurs requests refusent les entiers que la colonne ne peut pas contenir**, qui répondaient 500 sur MySQL et PostgreSQL.
- **Les tables qu'Eloquent ne peut pas utiliser sont laissées de côté**, avec un avertissement. Leurs anciens fichiers restent en place et n'ont jamais fonctionné : `php artisan delete:fullapi OrderLine` les retire.

Les autres sources donnent le même code, sauf les factories, qui tirent les entiers dans leurs bornes déclarées.
