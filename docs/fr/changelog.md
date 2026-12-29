---
next: false
---

# Changelog

Les versions récentes du package et de l'extension VS Code. Les historiques complets sont sur GitHub : [CHANGELOG du package](https://github.com/Nameless0l/laravel-api-generator/blob/main/CHANGELOG.md) · [CHANGELOG de l'extension](https://github.com/Nameless0l/laravel-api-generator-vscode/blob/master/CHANGELOG.md).

<!-- VIDEO release (YouTube) : à chaque release majeure, embarquer ici la vidéo « vX.Y main features ». -->

## Package - `nameless/laravel-api-generator`

### 4.6.0 - 29 décembre 2026

- [`--from-database`](/fr/guide/from-database) fonctionne sur les bases qui ne suivent pas les conventions de Laravel : il lit le nom de la table, une clé primaire comme `customer_id` ou un code `CHAR(2)`, et l'absence de timestamps. Leurs modèles répondaient 500.
- Il lit aussi la taille des entiers et les valeurs par défaut des colonnes.
- Un avertissement `table_left_out` nomme les tables qu'Eloquent ne peut pas utiliser, comme celles dont la clé a plusieurs colonnes.
- Les factories générées tirent les entiers dans leurs bornes déclarées. Voir [Après la 4.5](/fr/guide/upgrading#apres-la-4-5).

### 4.5.0 - 29 décembre 2026

- [`--from-database`](/fr/guide/from-database) lit les tailles, les index uniques et les colonnes enum, et prend un `tinyint(1)` de MySQL pour un booléen.
- Un avertissement `field_may_be_absent` nomme un champ que les requêtes peuvent omettre alors que sa colonne est `NOT NULL`.
- Une relation d'une entité avec elle-même est facultative, un `morphTo` suit les clés `uuid` ou texte de ses parents, et les diagrammes Mermaid gardent leurs parents facultatifs.
- Les tests et les factories générés respectent les longueurs et les bornes déclarées. Voir [Après la 4.4](/fr/guide/upgrading#apres-la-4-4).

### 4.4.0 - 28 décembre 2026

- Les réponses donnent la clé étrangère de chaque `belongsTo` : un client relit le `customer_id` qu'il a envoyé. Régénérez la resource d'une entité existante pour l'obtenir. Voir [Clés étrangères dans les réponses](/fr/guide/relationships#cles-etrangeres-dans-les-reponses).

### 4.3.2 - 28 décembre 2026

- Corrigé : une date envoyée dans un `date_format` déclaré, comme `d/m/Y`, est enregistrée au bon jour. Le jour et le mois étaient inversés, ou l'API répondait 500. Régénérez le DTO et vérifiez les dates déjà enregistrées : voir [Après la 4.3.1](/fr/guide/upgrading#apres-la-4-3-1).

### 4.3.1 - 28 décembre 2026

- Corrigé : les clés étrangères et les tables pivot suivent le type exact de la clé référencée, donc les clés primaires `integer`, `bigint` et `id: uuid` se migrent sur MySQL. Voir [Clés primaires personnalisées](/fr/guide/relationships#les-cles-primaires-personnalisees-se-propagent).
- Corrigé : les modèles reçoivent les `foreignKey`, `pivotTable` et `name` de morph que vous déclarez, ainsi que les colonnes que trouve `--from-database`, comme `created_by`. Voir [Noms personnalisés](/fr/guide/relationships#noms-personnalises).

### 4.3.0 - 28 décembre 2026

- `rules` s'ajoute aux règles du type au lieu de les remplacer : `rules: 'min:0'` sur un entier valide `required|integer|min:0`. Voir [Règles de validation](/fr/guide/schema-files#regles-de-validation).
- Un parent peut être facultatif : déclarez sa clé étrangère comme un champ nullable, `customer_id: bigint nullable`, à côté de la relation. `--from-database` et `--openapi` le lisent dans la colonne ou dans la spec. Voir [Parents facultatifs](/fr/guide/schema-files#parents-facultatifs).
- Les colonnes suivent les règles : `max:500` donne un `VARCHAR(500)`, et un `decimal` est dimensionné et borné, donc un prix trop grand pour sa colonne répond 422 au lieu de 500. Les colonnes `float` sont des `DOUBLE`. Voir [Taille des colonnes](/fr/guide/field-types#taille-des-colonnes).
- Corrigé : un `hasOne` déclaré avec le `belongsTo` de son enfant n'ajoute plus de `hasMany`, et un champ nommé comme une colonne d'un `morphTo` ne la crée plus deux fois.
- Régénérer une entité écrite par la 4.2 ou une version antérieure rend ses requests plus strictes et laisse sa table telle quelle. Voir [Après la 4.2](/fr/guide/upgrading#apres-la-4-2).

### 4.2.0 - 11 novembre 2026

- `--mcp` écrit des outils MCP et un serveur pour l'API générée : Claude Code, Cursor ou Copilot peuvent lister, lire, créer, modifier et supprimer des enregistrements en passant par les mêmes services, règles de validation et policies que les endpoints REST. Voir [Outils MCP pour votre API](/fr/guide/mcp-tools).
- `--add-fields` tient ces outils à jour, et `delete:fullapi` les retire du serveur.
- `--fields` et `--add-fields` acceptent `:nullable` et `:unique` en ligne de commande.
- `laravel/mcp` s'installe sans `--dev`, car les outils de votre API en ont besoin en production, et `--mcp` prévient quand il est dans `require-dev`.
- Corrigé : un champ unique ajouté avec `--add-fields` est validé dans les deux requests et sa migration s'annule sur SQLite. Les attributs `float` reviennent en nombres sur MySQL et PostgreSQL. Les valeurs d'enum saisies en ligne de commande gardent leur casse.

### 4.1.1 - 10 novembre 2026

- `--add-fields` met aussi le DTO à jour, donc les champs ajoutés arrivent au service sans retouche manuelle. Voir [Ajouter des champs à une entité existante](/fr/guide/evolving#ajouter-des-champs-a-une-entite-existante).
- Deux champs qui donneraient la même classe enum (`Post.tag_status` et `PostTag.status`) sont refusés au lieu de s'écraser l'un l'autre.
- Le PHPDoc du modèle type les attributs `decimal` en `string`, ce que renvoie le cast `decimal:2`.

### 4.1.0 - 27 octobre 2026

- Régénérez une entité sans retaper ses champs : le manifeste garde la définition à partir de laquelle chaque entité a été générée, et `make:fullapi Post --only=Model,Request` retrouve ses relations, ses valeurs d'enum, ses clés étrangères et ses modificateurs de colonnes. Voir [Régénérer des fichiers précis](/fr/guide/evolving#regenerer-des-fichiers-precis).
- Les champs ajoutés avec `--add-fields` rejoignent cette définition et gardent leur propre migration.

### 4.0.0 - 27 septembre 2026

- Laravel 12 ou 13 est requis. Les projets Laravel 10 et 11 gardent la 3.15, et [Passer à la 4.0](/fr/guide/upgrading) liste tous les changements.
- Les contrôleurs reçoivent le modèle par la liaison de route et interrogent la policy de l'entité avant chaque action. Les policies générées laissent passer tout le monde, invités compris, tant que vous ne les restreignez pas.
- `StorePostRequest` et `UpdatePostRequest` remplacent `PostRequest`, et un PATCH ne modifie que les champs qu'il envoie.
- Les tests générés couvrent les mises à jour partielles, ainsi que la restauration et la suppression définitive des entités avec soft deletes.
- Chaque index est paginé, filtrable et triable (`filter[status]=draft&sort=-created_at&per_page=20`), avec ou sans Spatie QueryBuilder. Voir [Pagination, filtres et tri](/fr/guide/generating#pagination-filtres-et-tri).
- Sur Laravel 13, les modèles générés déclarent leur clé et leurs colonnes fillable avec `#[Table]` et `#[Fillable]`. Les casts passent dans une méthode `casts()`, et les enums portent le nom de l'entité et du champ (`PostStatus`).
- Le code généré passe `pint --test`, et les champs JSON acceptent un objet ou une liste.
- Corrigé : une migration de `--add-fields` ne passe plus avant la table qu'elle modifie quand les deux ont été générées dans la même seconde.
- Retirés : le fichier de config jamais chargé et les deux méthodes du service dépréciées en 3.8.

### 3.15.1 - 27 septembre 2026

- Corrigé : un `belongsTo` vers un modèle à clé primaire personnalisée en texte, comme `country_code`, ne transforme plus la clé en `0` dans le DTO, ce qui faisait échouer la création et la mise à jour.

### 3.15.0 - 27 septembre 2026

- Corrigé : une clé primaire personnalisée est validée comme unique, donc poster une clé qui existe déjà renvoie 422 au lieu de 500.
- Corrigé : un `hasOne` pose sa clé étrangère sur la table liée, là où Eloquent la cherche. Un avertissement `has_one_foreign_key` nomme la colonne à ajouter quand le modèle lié est généré à part.
- Corrigé : les champs `date`, `time` et `datetime` reçoivent des colonnes `DATE`, `TIME` et `DATETIME` au lieu de `TIMESTAMP`, et les champs `time` sont validés comme une heure. Voir [Types de champs](/fr/guide/field-types).
- Corrigé : `--query-builder` trie sur la vraie clé primaire, donc les entités à clé personnalisée ne plantent plus sur leur index.
- `class_data.json` reçoit le côté manquant de ses relations, comme les fichiers de schéma et les diagrammes Mermaid.

### 3.14.0 - 27 septembre 2026

- Le serveur MCP propose un prompt `design-api` : décrivez l'API avec vos mots, l'agent rédige le schéma, vous montre le plan, puis génère une fois votre accord donné. Voir [Serveur MCP](/fr/guide/mcp#demander-une-api).

### 3.13.0 - 27 septembre 2026

- Génération depuis une spec OpenAPI 3.0, 3.1 ou Swagger 2.0 avec `--openapi`, en ligne de commande ou par le serveur MCP. Voir [Specs OpenAPI](/fr/guide/openapi).
- Corrigé : un `hasMany` suit le `belongsTo` d'en face quand celui-ci porte le nom de son rôle, comme `author_id` pour `author: belongsTo User`.

### 3.12.0 - 27 septembre 2026

- Un serveur MCP permet à Claude Code, Copilot, Cursor et aux autres agents de lister, prévisualiser et générer des API, et d'ajouter des champs, sans jamais écraser vos retouches. Voir [Serveur MCP](/fr/guide/mcp).
- Un champ de schéma au type inconnu déclenche maintenant un avertissement `unknown_field_type`.
- `--add-fields` refuse un nom d'entité qui sort de `app/Models`.

### 3.11.0 - 27 septembre 2026

- Régénérer garde les fichiers que vous avez modifiés à la main, et les nomme. `--force` les écrase quand même. Voir [Faire évoluer les entités](/fr/guide/evolving#vos-modifications-survivent-a-la-regeneration).
- Le générateur note ce qu'il écrit dans `.api-generator/manifest.json` : committez ce fichier.
- `delete:fullapi` supprime aussi les migrations ajoutées avec `--add-fields`, nomme les fichiers que vous avez modifiés, et gagne `--dry-run`.

### 3.10.0 - 27 septembre 2026

- Prise en charge de Laravel Boost : des consignes et un skill `laravel-api-generator` apprennent à votre agent de code à générer les API au lieu d'écrire les fichiers à la main. Voir [Outils et agents](/fr/guide/integrations#agents-ia).
- Un JSON Schema des fichiers de schéma apporte l'autocomplétion et la détection des fautes de frappe dans l'éditeur. Voir [Autocomplétion dans l'éditeur](/fr/guide/schema-files#autocompletion-dans-l-editeur).
- `php artisan about` affiche la version installée, le protocole et le fichier de schéma détecté.
- La documentation publie `llms.txt` et `llms-full.txt` pour les agents IA.

### 3.9.0 - 27 septembre 2026

- `--dry-run` montre chaque fichier qu'une commande créerait ou modifierait, sans rien écrire, pour toutes les sources y compris `--add-fields`.
- `--json` affiche un seul document lisible par les machines, pour les scripts, les éditeurs et les agents IA. Voir [Outils et agents](/fr/guide/integrations).
- `--schema=-` lit un schéma sur l'entrée standard.
- `api-generator:serve --stdio` garde un processus d'aperçu ouvert. L'extension VS Code s'en sert : son aperçu en direct montre exactement le code que le package écrit.
- Une génération qui échoue ne laisse plus la moitié des fichiers derrière elle.
- Régénérer la collection Postman conserve son identifiant.
- Corrigé : relancer `--auth` ne retire plus les routes de ressources de `routes/api.php`.

### 3.8.0 - 27 septembre 2026

- Corrigé : un PUT qui conserve une valeur unique ne renvoie plus 422 sur les entités à nom composé (`BlogPost`) ni avec une clé primaire personnalisée.
- Corrigé : le seeder est bien enregistré dans `DatabaseSeeder.php`, même quand le fichier utilise des fins de ligne Windows (CRLF).
- `--auth` limite l'inscription et la connexion à 6 requêtes par minute.
- `json_api: true` est désormais pris en compte dans les fichiers schema.
- `api-generator:install` propose `install:api` et Scramble, et n'écrase plus votre configuration.
- `delete:fullapi` demande confirmation avant de supprimer (`--force` saute la question).
- Suppression de la commande non documentée `make:loic`. Le téléchargement Composer passe d'environ 7 Mo à moins de 0,5 Mo.

### 3.7.1 - 17 juillet 2026

- Correction de l'email de contact du mainteneur (`composer.json` + section sécurité du README).

### 3.7.0 - 17 juillet 2026

- **`--json-api`** : génère des resources conformes à [JSON:API](https://jsonapi.org/) (`JsonApiResource`, Laravel 12.45+) : une liste `$attributes` plus une liste `$relationships` issue des relations de l'entité, l'`id` devenant l'identifiant JSON:API. Les contrôleurs sont inchangés ; le test généré vérifie `data.id`. Repli sur une resource standard sur Laravel < 12.45.

### 3.6.1 - 17 juillet 2026

- **Support de Laravel 13** : la contrainte s'arrêtait à `^12`, donc `composer require` était refusé sur toute application en Laravel 13 (sorti le 17 mars 2026). Elle autorise désormais `^13.0`.
- Corrigé : 55 des 68 tests du package n'étaient silencieusement plus collectés sous PHPUnit 12, qui ne lit plus les annotations `/** @test */`. Les tests utilisent maintenant l'attribut `#[Test]`. **Les stubs générés n'ont jamais été concernés.**
- La CI couvre désormais PHP 8.3/8.4 × Laravel 13.

### 3.6.0 - 16 juillet 2026

- **PHPDoc des modèles** : chaque modèle généré porte un docblock `@property` complet (vrais types PHP, nullabilité, relations, timestamps). Autocomplétion IDE immédiate, sans ide-helper.
- **Champs enum natifs** : `status:enum(draft,published)` génère un backed enum `App\Enums\Status`, le cast du modèle, la validation `Rule::enum()`, une valeur de factory et une vraie colonne `$table->enum()`.
- **`--pest`** : génère des tests Pest (`it(…)`, `expect(…)`) au lieu de classes PHPUnit.
- **Relations inverses automatiques** sur les sources schéma/Mermaid : déclarer un côté suffit ; l'inverse (et sa colonne FK) est synthétisé.
- **Relations polymorphiques** : `morphTo`, `morphOne`, `morphMany` dans les fichiers de schéma ; `--from-database` détecte les paires `*_type`/`*_id`.
- **Évolution d'entités (`--add-fields`)** : ajoute des champs à une entité générée sans toucher aux modifications manuelles : migration incrémentale + patchs en place.
- **Clés primaires personnalisées** : `code:string:primary` remplace `id` partout : modèle, migration, relations entrantes, validation, factories.
- **`api-generator:clean-routes`** : supprime les lignes de route référençant des contrôleurs supprimés (le correctif de la ReflectionException de `route:list`). Supporte `--dry-run`.
- Corrigé : imports de relation auto-référentielle ; import `Collection` manquant dans le PHPDoc.

### 3.5.1 - 16 juillet 2026

- Corrigé : les colonnes uniques généraient une règle `unique` nue et cassée (500 sur chaque store/update) ; désormais `Rule::unique(…)->ignore(…)`.
- Corrigé : les factories des colonnes uniques entraient en collision au seeding ; désormais `fake()->unique()`.
- Corrigé : `--only` était ignoré sur `--from-database` / `--schema` / `--mermaid`.
- Corrigé : import de modèle dupliqué dans les tests des relations auto-référentielles.

### 3.5.0 - 15 juillet 2026

- **`--from-database`** : introspecte la base du projet et génère une API complète par table : les FK deviennent des relations, les tables pivots des `belongsToMany`, `deleted_at` active les soft deletes.
- **Fichier de schéma déclaratif (`--schema=api-schema.yaml`)** : toute l'API dans un fichier YAML/JSON versionnable, auto-détecté à la racine.
- **Import Mermaid (`--mermaid=diagram.mmd`)** : `erDiagram` et `classDiagram` deviennent entités et relations.
- **Intégration Spatie QueryBuilder (`--query-builder`)** : `?filter[field]=value&sort=-created_at` sur chaque endpoint index.
- **Migrations de tables pivots** pour `belongsToMany`, et **ordre de migrations sûr pour les FK** (parents d'abord).

### Versions antérieures

3.3.1 (correctifs strict types), 3.3.0 (routes et seeders auto-enregistrés, validation required par défaut), 3.2.0 (assistant interactif, auth Sanctum, tests générés, export Postman, soft deletes), 3.0.0 (réécriture clean architecture) : détails dans le [changelog complet](https://github.com/Nameless0l/laravel-api-generator/blob/main/CHANGELOG.md).

## Extension VS Code

### 1.7.0 - 29 décembre 2026

- L'import d'une table dans le formulaire récupère les valeurs par défaut de ses colonnes, et sa clé primaire quand la base ne la numérote pas, comme un code `CHAR(2)` ou un UUID. Demande le package 4.6.
- Le skill d'agent fourni indique que les tables hors des conventions de Laravel sont lues, et décrit l'avertissement `table_left_out`.

### 1.6.0 - 29 décembre 2026

- L'import d'une table dans le formulaire récupère ses colonnes uniques et, sur MySQL et MariaDB, ses valeurs d'enum. Demande le package 4.5.
- Le skill d'agent fourni décrit l'avertissement `field_may_be_absent` et indique qu'une relation d'une entité avec elle-même est facultative.

### 1.5.3 - 28 décembre 2026

- Le skill d'agent fourni indique que les réponses donnent les clés étrangères, comme le fait le package 4.4.

### 1.5.2 - 28 décembre 2026

- Le skill d'agent fourni indique qu'une date peut déclarer son `date_format`, que le package 4.3.2 enregistre au bon jour.

### 1.5.1 - 28 décembre 2026

- Corrigé : une entité générée avant le package 4.1 garde les clés étrangères et les tables pivot qui ont leur propre nom quand elle est régénérée.
- Le skill d'agent fourni et la validation des schémas décrivent les [noms personnalisés](/fr/guide/relationships#noms-personnalises) d'une relation.

### 1.5.0 - 28 décembre 2026

- **Parents facultatifs** : avec le package 4.3, un schéma rédigé à partir d'une description peut rendre un parent facultatif, avec sa clé étrangère déclarée comme un champ nullable. Voir [Parents facultatifs](/fr/guide/schema-files#parents-facultatifs).
- Le skill d'agent fourni suit le package 4.3 : règles ajoutées et taille des colonnes.
- Corrigé : le builder affiche la clé étrangère que le package écrit quand une relation a son propre nom, et une entité générée avant le package 4.1 garde ses parents facultatifs et la longueur de ses chaînes quand elle est régénérée avec le package 4.3.

### 1.4.0 - 11 novembre 2026

- **Outils MCP pour l'API générée** : avec le package 4.2, le builder et l'écran de relecture ont une option **Outils MCP** qui écrit un outil par action pour chaque entité et un serveur pour votre application. La génération propose d'installer `laravel/mcp` quand il manque. Voir [Outils MCP pour votre API](/fr/guide/mcp-tools#depuis-l-extension-vs-code).
- Le mode agent de Copilot et Cursor affichent d'eux-mêmes le serveur de votre API, sous le nom `<dossier> API`, et le bloc **Agents** copie la commande qui l'ajoute à Claude Code.
- Les champs ajoutés avec **Modifier l'entité** acceptent **nullable** et **unique** avec le package 4.2, et ceux que vous saisissez sont gardés par entité jusqu'à leur ajout.
- Le bloc **Agents** installe `laravel/mcp` en dépendance normale, et la génération d'outils MCP propose de le sortir de `require-dev`.

### 1.3.0 - 11 novembre 2026

- **Modifier une entité dans le builder** : ses champs et ses relations s'affichent verrouillés, et les champs ajoutés passent par l'écran de relecture avant l'écriture de la migration. Voir [Modifier une entité générée](/fr/guide/extension/builder#modifier-une-entite-generee).
- **Une relecture avant de supprimer** : les fichiers qui partiraient, ceux retouchés à la main signalés, et rien n'est supprimé avant votre confirmation.
- **Décrire une API** accepte des ajustements avec **Ajuster** et garde la description, le modèle et la proposition pour chaque projet. Le builder garde aussi son formulaire en brouillon.
- Un clic droit sur un `api-schema.yaml`, un diagramme `.mmd` ou une spec OpenAPI génère depuis ce fichier, et le package s'installe en une commande depuis la sidebar, la vue des entités ou le walkthrough.
- Corrigé : un double-clic ne confirme plus **Remplir la base**, l'import d'un `class_data.json` passe par l'écran de relecture avant toute écriture, et une génération arrêtée ne s'affiche plus comme un échec.
- Les titres des commandes, les vues, le walkthrough et les réglages suivent la langue d'affichage, français compris.

### 1.2.0 - 27 octobre 2026

- Corrigé : **Regenerate File(s)** ne fait plus perdre à une entité ses relations, ses enums et ses modificateurs de colonnes. La commande ouvre l'écran de relecture avec le diff de chaque fichier, et avec le package 4.1 l'entité revient depuis sa définition enregistrée.
- Cursor reçoit le serveur MCP et le skill de l'agent, sans `mcp.json` à écrire, et un bloc **Agents** dans la sidebar installe `laravel/mcp` quand il manque et copie la commande Claude Code. Voir [Serveur MCP](/fr/guide/mcp#brancher-votre-agent).
- Corrigé : l'écran de relecture tient les gros imports (il échouait au-delà d'environ 50 entités), le `php.bat` de Herd sous Windows fonctionne, et la liste des modèles Copilot suit Copilot pendant son chargement.
- Les vues, les commandes et le raccourci ne s'affichent que dans les projets Laravel, et le walkthrough couvre l'extension actuelle, agents compris.

### 1.1.0 - 28 septembre 2026

- Une interface repensée. L'accueil de la sidebar montre le projet, ses versions de Laravel et de PHP et l'état du package, avec **Nouvelle API**, les sources et les outils du projet. Voir [Diagramme & sidebar](/fr/guide/extension/diagram-and-sidebar#l-accueil-de-la-sidebar).
- **Un seul écran de relecture pour toutes les sources** : une description, la base, un fichier de schéma, un diagramme Mermaid et une spec OpenAPI ouvrent la simulation du package, entité par entité, avant **Générer**. Voir [Sources & relecture](/fr/guide/extension/imports#l-ecran-de-relecture).
- **Décrire avec Copilot dans un panneau** : choisissez le modèle, reliez ou non l'API aux entités existantes, ajustez les entités proposées, puis relisez le plan.
- **Un écran d'API prête** lance sur place les migrations, les tests, le seed, la doc et les stubs, et **Project Actions** l'ouvre à tout moment. Voir [API prête & actions du projet](/fr/guide/extension/quick-actions).
- Le builder prévisualise les vrais fichiers à côté du formulaire, avec **nullable**, **unique** et **défaut** sur chaque champ. Le diagramme d'entités gagne une recherche, une minicarte, un export SVG ou Mermaid et un inspecteur. Les fichiers retouchés à la main sont signalés dans l'arbre des entités.

### 1.0.0 - 27 septembre 2026

- Va avec le package 4.0 : l'arbre des entités, **Go to Related File** et **Regenerate File(s)** lisent le manifest de génération, donc les requests Store et Update, les enums et les migrations de `--add-fields` apparaissent.
- Sur Laravel 10 et 11, l'extension installe la ligne 3.x du package, car la 4.x demande Laravel 12.
- Les erreurs de génération sont lues depuis les codes d'erreur du package, et la vérification des stubs explique pourquoi un stub de la 3.x ne convient plus.

### 0.17.0 - 27 septembre 2026

- **Describe an API with Copilot** : décrivez l'API avec vos mots, relisez l'`api-schema.yaml` rédigé par Copilot, puis prévisualisez-le et générez-le. Voir [Sources & relecture](/fr/guide/extension/imports#decrire-une-api).

### 0.16.0 - 27 septembre 2026

- Génération depuis une spec OpenAPI 3.0, 3.1 ou Swagger 2.0, en JSON ou en YAML, depuis la palette de commandes, la barre latérale ou le bouton **Import OpenAPI** du formulaire. Un essai à blanc montre les entités, les fichiers et les schémas écartés avant toute écriture. Va avec le package 3.13.

### 0.15.0 - 27 septembre 2026

- Avec `laravel/mcp` dans le projet, le mode agent de Copilot affiche le serveur MCP du package, lancé avec votre commande PHP, Sail et Docker compris. Voir [Copilot et fichiers de schéma](/fr/guide/extension/reference#copilot-et-fichiers-de-schema). Va avec le package 3.12.

### 0.14.0 - 27 septembre 2026

- Régénérer depuis le formulaire garde les fichiers modifiés à la main. Une fenêtre les nomme : les écraser, ou garder vos modifications et générer le reste. L'aperçu en direct les marque **gardé**. Va avec le package 3.11.

### 0.13.0 - 27 septembre 2026

- Dans les projets Laravel, GitHub Copilot reçoit le skill `laravel-api-generator` du package et génère les API avec `make:fullapi`.
- Les fichiers `api-schema.yaml`, `.yml` et `.json` gagnent l'autocomplétion et la détection des fautes de frappe grâce au JSON Schema du package.

### 0.12.0 - 27 septembre 2026

- L'aperçu en direct est rendu par le package installé (3.9 ou plus récent) : chaque fichier que le générateur écrit, vos stubs publiés, des badges nouveau, modifié ou identique, et un diff pour les fichiers modifiés.
- La génération envoie le formulaire à `make:fullapi --schema=-`. Plus de `class_data.json` à la racine du projet, et Soft Deletes, Auth et Postman ne sont plus ignorés quand le formulaire a des relations.
- `laravelApiGenerator.phpCommand` lance PHP via Sail ou Docker.

### 0.11.1 - 27 septembre 2026

- Le formulaire du builder propose désormais la mise à jour du paquet en un clic quand la version installée de `nameless/laravel-api-generator` est trop ancienne pour une option, comme le faisaient déjà les commandes d'import.

### 0.11.0 - 21 juillet 2026

- **Accueil dans la barre latérale** : la vue de la barre d'activité s'ouvre sur un panneau avec un bouton Nouvelle API, les trois sources d'import et des raccourcis vers le diagramme, les snippets et la documentation.
- **Canevas infini** : le diagramme des entités se déplace dans toutes les directions sur une grille pointillée, et Ctrl+molette zoome vers le curseur.

### 0.10.1 - 17 juillet 2026

- Bouton Sponsor sur la fiche Marketplace ; correction de l'email de contact du mainteneur.

### 0.10.0 - 17 juillet 2026

- **Resources JSON:API** : une option « JSON:API resources » dans le formulaire du builder et les générateurs de sources passe `--json-api` au package ; l'aperçu en direct rend la forme JSON:API. Se combine avec le package >= 3.7.

### 0.9.0 - 16 juillet 2026

- **Autocomplétion des modèles sur les relations** : les champs de modèle cible suggèrent les modèles de `app/Models`.
- **Clé primaire personnalisée** : une case `PK` par ligne de champ, reflétée dans l'aperçu en direct.
- **Nettoyage des routes orphelines** : propose `api-generator:clean-routes` quand List Routes tombe sur un contrôleur supprimé.
- **Zoom & pan du diagramme** : Ctrl+molette vers le curseur, déplacement du fond, barre −/+/100 %/Fit.
- **Opérations annulables** : cliquer sur un bouton en cours tue le process artisan.

### 0.8.0 - 16 juillet 2026

- Commande **Add Fields to Entity** (avec package ≥ 3.6), migration lançable en un clic ensuite.
- **Option tests Pest** dans le formulaire et les trois commandes sources.
- **Type de champ enum** avec saisie des valeurs, rendu dans l'aperçu.

### 0.7.x - 15 et 16 juillet 2026

- Commandes **Generate APIs from Database / Schema File / Mermaid Diagram** (avec package ≥ 3.5).
- **Option Spatie QueryBuilder** + vérification de dépendance avec `composer require` en un clic.
- **Refonte du diagramme d'entités** : courbes de Bézier, pastilles de cardinalité, surbrillance au survol, liens inverses fusionnés.
- Vue de bienvenue, rafraîchissement automatique, support monorepo, walkthrough, détection de package obsolète.
- Taille du VSIX réduite de 24,5 Mo à moins de 1 Mo.

### Versions antérieures

0.2.0 (spinners, gestion intelligente du serveur, import JSON en masse, aperçu temps réel), 0.1.0 (première version) : détails dans le [changelog complet](https://github.com/Nameless0l/laravel-api-generator-vscode/blob/master/CHANGELOG.md).
