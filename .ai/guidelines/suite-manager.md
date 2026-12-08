# Suite-manager conventions

- UI text is French and lives in `lang/fr/*.php` only. Vue pages call `trans('file.key')`
  (laravel-vue-i18n or equivalent); controllers and actions use `__('file.key')`. Never
  hard-code a visible string.
- Code, identifiers and comments are in English.
- One business operation = one action class in `app/Actions/<Domain>/`, with a single
  public `handle()` method, injected into the controller. Actions hold the logic; they are
  unit-tested without HTTP.
- Controllers stay thin: Form Request validation, call the action, return
  `Inertia::render()` with Laravel resources (never raw models).
- Authorization: Laratrust roles (`administrator`, `developer`, `consultant`,
  `salesperson`) and permissions, checked in policies and route middleware; the UI hides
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
