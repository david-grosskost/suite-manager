# Suite Manager

Ce dépôt est **le Suite Manager** des projets de David Grosskost : l'application Laravel
d'où l'équipe pilote la plateforme SuiteCRM (démos, serveurs, puis clients) sans passer
par GitHub. Adresse : `suite-manager.david-grosskost.fr`.

Chantier 7 : le **demo builder** (un commercial crée une démo pour un prospect). Il est la
première brique de la console du chantier 9. Plan : `docs/plan.md`. Plateforme autour :
`docs/contexte.md`. Maquettes : https://claude.ai/artifact/1qTiS6RUnN1yVqzAQRaHaC

## Avec qui tu travailles

David est développeur Laravel (il en a fait il y a un an, pas encore avec toi), débutant
en Linux et en serveurs. Parle en français. Il lance les commandes que tu lui donnes :
donne-les complètes, avec le `cd`. Il teste en local avant de pousser.

## Pile

- Laravel 13 (PHP 8.4, imposé par Pest 5), Inertia 3 et Vue 3 (Composition API,
  `<script setup>`), TypeScript 6.
- AdminLTE 4 en Vue : paquet `@adminlte/vue` (Bootstrap 5.3, sans jQuery). Pas le kit de
  démarrage Vue de Laravel (Tailwind), pas le paquet Blade d'AdminLTE.
- Laratrust 9 : rôles et permissions.
- Saloon 4 (`saloonphp/laravel-plugin` ^5, qui tourne sur Saloon 4) pour les API externes ;
  resources Laravel pour ce qui part vers les pages.
- Wayfinder : routes typées côté Vue.
- Laravel Boost (dev) : règles et skills dans `.ai/`, serveur MCP.
- Docker pour tout : rien d'installé sur la machine à part Docker, Git et make. Image
  FrankenPHP (`.docker/Dockerfile`), MariaDB 11.8, file d'attente en base (conteneur
  `queue`). Servi par le reverse-proxy (Traefik), sans port publié : en local
  https://suite-manager.dev.localhost, Vite sur https://vite-suite-manager.dev.localhost,
  Mailpit sur https://mail-suite-manager.dev.localhost.
- Contrôles : Pest, Pint, Larastan (niveau max), ESLint, Prettier, vue-tsc.

## Règles qui ne se discutent pas

- **Tout passe par une pull request relue par David** : jamais de push sur `main`, jamais
  de merge. Nouvelle branche :
  `git checkout main && git pull --ff-only && git checkout -b <type>/<sujet>`.
- **Commits** : en anglais, Conventional Commits (`feat: …`, `fix: …`), titre de 72
  caractères au plus, attribués à David seul (aucune ligne « Co-Authored-By »).
- **Aucun secret** dans le code, les tests, les commits ou la conversation. Le jeton
  GitHub, les mots de passe et les clés vont dans le `.env` du serveur ou les secrets
  GitHub : c'est David qui les colle.
- **Textes visibles en français**, tous dans `lang/fr/` (jamais en dur dans une page Vue
  ou un contrôleur). Code, commentaires et noms en anglais.
- **Une action par opération métier** (`app/Actions/…`), appelée par le contrôleur : le
  contrôleur valide (Form Request), appelle l'action, répond (Inertia + resource).
- **Les validations restent humaines** : le Suite Manager lance les workflows GitHub,
  mais une approbation (déploiement en prod) est toujours donnée par une personne.
- **Conteneurs nommés** : `container_name` explicite dans chaque service Compose (pas de
  suffixe `-1`).

## Où mettre quoi

| Dossier | Pour |
|---|---|
| `app/Actions/<Domaine>/` | une classe par opération métier (`CreateDemo`, `DeleteDemo`…) |
| `app/Http/Controllers/` | contrôleurs minces : validation, action, réponse |
| `app/Http/Requests/` | validation des formulaires |
| `app/Http/Resources/` | ce que reçoivent les pages Vue |
| `app/Http/Integrations/<Service>/` | connecteurs et requêtes Saloon (GitHub, plus tard OVH…) |
| `resources/js/Pages/<Domaine>/` | pages Inertia |
| `resources/js/Components/` | composants Vue partagés (au-dessus d'AdminLTE) |
| `lang/fr/` | tous les textes |
| `database/seeders/` | rôles, comptes et données de démonstration locales |
| `.ai/` | règles et skills du projet pour Boost |

## Commandes

Organisées comme dans les autres dépôts : `make <domaine>@<action>` (ex. `app@install`,
`app@artisan ARGS="…"`, `db@seed`, `quality@lint`, `quality@stan`, `test@unit`,
`security@deps`). `make` seul les liste. Toutes
passent par Docker. Les contrôles doivent passer avant toute pull request : la CI refait
les mêmes.

===

<laravel-boost-guidelines>
=== .ai/suite-manager rules ===

# Suite Manager conventions

- UI text is French and lives in `lang/fr/*.php` only. Vue pages call `trans('file.key')`
  (laravel-vue-i18n or equivalent); controllers and actions use `__('file.key')`. Never
  hard-code a visible string.
- Code, identifiers and comments are in English.
- One business operation = one action class in `app/Actions/<Domain>/`, with a single
  public `handle()` method, injected into the controller. Actions hold the logic; they are
  unit-tested without HTTP.
- Controllers stay thin: Form Request validation, call the action, return
  `Inertia::render()` with Laravel resources (never raw models).
- Authorization: Laratrust roles (`administrator`, `salesperson`, `consultant`,
  `support`) and permissions, checked in policies and route middleware; the UI hides
  what a role cannot do, the server refuses it anyway.
- External APIs go through Saloon 4 connectors in `app/Http/Integrations/`, tested with
  Saloon's MockClient; no raw HTTP calls elsewhere.
- Frontend: Vue 3 `<script setup lang="ts">`, AdminLTE 4 components from `@adminlte/vue`,
  Bootstrap 5.3 classes, Wayfinder for routes. Left sidebar menu always.
- Every Compose service has an explicit `container_name`.

## Commands run in Docker

- Nothing runs on the host but Docker, Git and make: no PHP, Composer or Node.js there.
  Use the make commands (`make` lists them), or run a command in the app container:
  `docker compose -f compose.yaml -f compose.local.yaml exec app php artisan …`
  (same for `composer`, `npm`, `vendor/bin/pest`). `make app@artisan ARGS="route:list"`
  is the short form for artisan.
- `vendor/` and `node_modules/` live in Docker volumes, not in the project folder: read
  package sources inside the container.
- In local, Vite always runs (container `suite-manager-vite`, https://vite-suite-manager.dev.localhost):
  never run `npm run dev` or `npm run build` to see a change.
- The app is deployed on the OVH VPS behind the reverse proxy (Traefik), not on Laravel Cloud.
- Before a pull request: `make quality@lint`, `make quality@stan`, `make test@unit`,
  `make security@deps`.

=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/Pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== laravel/v13 rules ===

# Laravel 13

- Use `search-docs` for version-specific Laravel documentation and code examples before changes that depend on Laravel APIs or behavior.
- This project uses the streamlined Laravel 11+ structure: register middleware, exceptions, and routing in `bootstrap/app.php` and service providers in `bootstrap/providers.php`. There is no `app/Http/Kernel.php` or `app/Console/Kernel.php`, and commands in `app/Console/Commands/` auto-register.

## Database

- When modifying a column, the migration must include all of the attributes that were previously defined on the column. Otherwise, they will be dropped and lost.

- Laravel allows limiting eagerly loaded records natively, without external packages: `$query->latest()->limit(10);`.

### Models

- Casts can and likely should be set in a `casts()` method on a model rather than the `$casts` property. Follow existing conventions from other models.

=== wayfinder/core rules ===

# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. Import from `@/actions/` (controllers) or `@/routes/` (named routes).

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== inertia-vue/core rules ===

# Inertia + Vue

Vue components must have a single root element.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

</laravel-boost-guidelines>
