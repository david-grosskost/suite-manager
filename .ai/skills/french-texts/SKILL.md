---
name: french-texts
description: "Use whenever a visible text is added or changed in the suite-manager (pages, flash messages, validation, e-mails): French only, all in lang/fr, shared with Vue."
---

# French texts

- Files: `lang/fr/<domain>.php` (`demos.php`, `servers.php`, `users.php`, `common.php`),
  plus Laravel's own `lang/fr/validation.php`, `auth.php`, `passwords.php`,
  `pagination.php` translated. Keys in English, dotted by screen and role:
  `demos.create.title`, `demos.status.ready`.
- Vue: `trans('demos.create.title')` through the shared translations (laravel-vue-i18n or
  equivalent wired in `app.ts`); never a French string in a `.vue` file.
- Style: vouvoiement; a space before `:`, `?`, `!` and `;`; French typographic apostrophe
  or escaped `'`; business words, no jargon ("serveur", "démo", "prospect", not
  "instance", "workflow", "run").
- Dates `d/m/Y H:i`, numbers with a comma and a non-breaking thin space (`1 234,56`).
