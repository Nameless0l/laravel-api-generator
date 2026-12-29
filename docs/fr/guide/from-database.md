# Depuis une base existante

Vous travaillez sur un projet legacy ? Pointez le générateur sur la base de données et obtenez une API complète, testée et documentée pour chaque table, sans retaper le moindre schéma.

## Usage

::: code-group

```bash [Toutes les tables]
php artisan make:fullapi --from-database
```

```bash [Certaines tables]
php artisan make:fullapi --from-database --tables=products,orders
```

```bash [Avec migrations]
php artisan make:fullapi --from-database --with-migrations
```

:::

La première forme convertit toutes les tables utilisateur ; les tables système sont ignorées automatiquement. `--tables=` restreint la génération aux tables listées, et `--with-migrations` écrit aussi les fichiers de migration, utile pour versionner une base construite à la main.

## Ce que l'introspection détecte

L'introspection lit bien plus que des noms de colonnes :

- **Les colonnes** avec leurs types et leur nullabilité, converties en règles de validation, casts, factories, types de DTO et PHPDoc du modèle. Un `VARCHAR(255) NOT NULL UNIQUE` devient `required|string|max:255|unique:...` plus une valeur de factory unique.
- **Les clés étrangères** (contraintes réelles, plus la convention de nommage `<table>_id`) deviennent des relations `belongsTo`, facultatives quand la colonne est nullable, avec le `hasMany` inverse sur le modèle parent : les deux côtés typés dans le PHPDoc.
- **Les tables pivot** (deux clés étrangères, rien d'autre) deviennent `belongsToMany` sur les deux modèles, au lieu d'une entité intermédiaire inutile.
- **Les paires polymorphiques** : les colonnes `commentable_type` + `commentable_id` sont détectées comme une vraie relation `morphTo`.
- **Les tailles** : un `VARCHAR(60)` donne `max:60`, et un `DECIMAL(12,4)` ou un `SMALLINT` les bornes qu'il peut contenir. Une colonne `UNSIGNED` refuse les nombres négatifs. SQLite ne limite pas ses entiers, ils n'ont donc pas de bornes.
- **Les valeurs par défaut** vont dans la migration avec `--with-migrations`, `CURRENT_TIMESTAMP` compris. La request demande toujours le champ, comme pour un [fichier de schéma](/fr/guide/schema-files#regles-de-validation).
- **Les clés primaires** : un `customer_id` auto-incrémenté devient la clé du modèle, et les relations, les règles `exists` et les tables pivot le suivent. Une clé que la base ne numérote pas, comme un code `CHAR(2)` ou un UUID, est [demandée dans la request](/fr/guide/field-types#cles-primaires-personnalisees).
- **Les noms de table et les timestamps** : une table nommée `customer` ou `tbl_client` garde son nom dans le modèle. Une table sans `created_at` ou `updated_at` reçoit un modèle qui ne les écrit pas.
- **Les colonnes enum** de MySQL et MariaDB deviennent des backed enums PHP natifs avec cast et validation `Rule::enum()`.
- **`deleted_at`** active les soft deletes (trait, endpoints restore/force-delete).

## Garde-fous par défaut

- Les migrations ne sont **pas** régénérées par défaut : les tables existent déjà. Passez `--with-migrations` quand vous les voulez comme référence versionnée.
- La table `users` est ignorée pour que votre `app/Models/User.php` personnalisé ne soit jamais écrasé. Passez `--tables=users` explicitement si vous y tenez.
- Avec `--with-migrations`, une colonne plus petite que les tailles par défaut, `VARCHAR(255)`, `DECIMAL(8,2)` et `INTEGER`, est écrite avec celles-ci, et la request garde la vraie limite.

## Ce qui est laissé de côté

- **Une table sans clé utilisable par Eloquent** : pas de clé primaire, une clé de plusieurs colonnes, ou une clé qui est aussi une clé étrangère, comme `customer_profile.customer_id`. Un avertissement `table_left_out` la nomme et dit pourquoi. Donnez à la table un `id` auto-incrémenté, ou écrivez cette ressource à la main. Les simples tables pivot ne sont pas concernées.
- **Les colonnes générées**, que la base calcule.
- **Les valeurs par défaut que la base calcule**, comme `UUID()`, et `ON UPDATE CURRENT_TIMESTAMP`. La table existante les garde. Ajoutez-les à la main dans une migration écrite avec `--with-migrations`.
- **Une clé étrangère vers une de ces tables, ou vers une autre colonne que la clé primaire**, reste un simple champ, sans relation. Donnez-lui une valeur existante dans la factory, sinon la contrainte refuse la ligne.

## Inspecter sans générer

La commande `api-generator:introspect` émet le schéma en JSON, pour que n'importe quel outillage puisse construire dessus. Lancée sans argument, elle liste toutes les tables utilisateur (`migrations`, `sessions` et `personal_access_tokens` sont filtrées) ; pointée sur une table, elle en décrit la clé primaire, le flag soft deletes et les colonnes, avec leur type normalisé, leurs règles de taille, leur valeur par défaut, leur unicité et leurs valeurs d'enum :

::: code-group

```bash [Lister les tables]
php artisan api-generator:introspect
```

```bash [Une table]
php artisan api-generator:introspect --table=products
```

:::

C'est ce qui alimente les imports depuis la base de l'[extension VS Code](/fr/guide/extension/imports#depuis-la-base-de-donnees).

## Le gain

Base legacy à 9h00, API REST documentée et testée à 9h15 :

```bash
php artisan make:fullapi --from-database --tables=posts,categories,comments --pest --postman
php artisan test
php artisan serve
```

La suite de tests passe telle quelle, et si [Scramble](/fr/guide/docs-and-postman) est installé la documentation interactive est déjà en ligne sur `/docs/api`.

<!-- VIDEO #4 (YouTube) : décommenter et renseigner VIDEO_ID quand la vidéo est en ligne, puis la placer en haut de page :
<div style="position:relative;padding-bottom:56.25%;height:0;margin:16px 0">
  <iframe src="https://www.youtube-nocookie.com/embed/VIDEO_ID" style="position:absolute;top:0;left:0;width:100%;height:100%;border:0" title="Une base existante devient une API documentée" allowfullscreen loading="lazy"></iframe>
</div>
-->
