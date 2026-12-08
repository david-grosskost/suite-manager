# Suite-manager

Ce dépôt est **le suite-manager** des projets de David Grosskost : l'application Laravel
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

- Laravel 13 (PHP 8.3+), Inertia et Vue 3 (Composition API, `<script setup>`), TypeScript.
- AdminLTE 4 en Vue : paquet `@adminlte/vue` (Bootstrap 5.3, sans jQuery). Pas le kit de
  démarrage Vue de Laravel (Tailwind), pas le paquet Blade d'AdminLTE.
- Laratrust 9 : rôles et permissions.
- Saloon 4 (`saloonphp/laravel-plugin` ^4) pour les API externes ; resources Laravel pour
  ce qui part vers les pages.
- Wayfinder : routes typées côté Vue.
- Laravel Boost (dev) : règles et skills dans `.ai/`, serveur MCP.
- Docker pour tout : rien d'installé sur la machine à part Docker, Git et make.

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
- **Les validations restent humaines** : le suite-manager lance les workflows GitHub,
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
`db@seed`, `quality@lint`, `quality@stan`, `test@unit`). `make` seul les liste. Toutes
passent par Docker. Les contrôles doivent passer avant toute pull request : la CI refait
les mêmes.
