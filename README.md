# Suite Manager

L'application d'où l'équipe pilote la plateforme SuiteCRM (démos, serveurs, puis clients)
sans passer par GitHub : un commercial crée une démo pour un prospect en remplissant un
formulaire, le Suite Manager lance les workflows GitHub de la plateforme et suit leur
exécution.

Laravel 13, Inertia 3 et Vue 3 (TypeScript), AdminLTE 4, Laratrust, Saloon, Wayfinder.
Tout tourne dans Docker, derrière le [reverse-proxy](https://github.com/david-grosskost/reverse-proxy).

| Environnement | Adresse |
|---|---|
| local | https://suite-manager.dev.localhost |
| prod | https://suite-manager.david-grosskost.fr ([mise en production](docs/production.md)) |

## Prérequis

- [Docker](https://docs.docker.com/get-docker/) avec Docker Compose v2 (Docker Desktop sous Windows)
- [Git](https://git-scm.com/downloads), et `make` et `bash` (sous Windows : Git Bash,
  `winget install ezwinports.make`)
- le **reverse-proxy** installé et démarré sur la machine : il fournit le réseau `proxy`,
  HTTPS et le pare-feu applicatif

Rien d'autre : PHP, Composer et Node.js tournent dans l'image du projet.

## Démarrage rapide

```bash
cd /f/projects/reverse-proxy && make app@start
cd /f/projects/suite-manager && make app@install
```

`app@install` crée le `.env` (mots de passe générés), active les hooks Git, construit
l'image, installe les dépendances, démarre les conteneurs et crée les tables. On peut le
relancer sans risque.

| Adresse (local) | Pour |
|---|---|
| https://suite-manager.dev.localhost | l'application |
| https://mail-suite-manager.dev.localhost | Mailpit : tous les e-mails envoyés en local |
| https://vite-suite-manager.dev.localhost | Vite : les fichiers JS et CSS, avec rechargement à chaud (rien à ouvrir) |

## Comptes

Pas d'inscription : un administrateur invite chaque personne depuis **Administration >
Utilisateurs**. La personne reçoit un e-mail et choisit son mot de passe (lien valable
7 jours, qu'on peut renvoyer). Un compte se désactive, il ne se supprime pas.

Quatre rôles : Administrateur, Commercial, Consultant et Support. Pour le moment, chacun donne accès à
tout ; les droits seront affinés plus tard.

En local, `make db@seed` crée les comptes de l'équipe (`database/seeders/UserSeeder.php`),
avec le mot de passe `password` : `david.grosskost@example.com`,
`raul.bethencourt@example.com` et `simon.ait-sadi@example.com` (administrateurs),
`ludovic.godbillot@example.com` (commercial), `olivier.poirson@example.com` et
`lyubka.kapias@example.com` (consultants), `samira.kasem@example.com` (support).

Sur une nouvelle installation, le premier administrateur s'invite en ligne de commande.
Le lien d'invitation s'affiche aussi, au cas où les e-mails ne partent pas encore :

```bash
make app@artisan ARGS='users:create-administrator prenom.nom@exemple.fr Prénom Nom'
```

## Commandes

`make` sans argument les liste toutes. Les principales :

| Commande | Pour |
|---|---|
| `make app@start` / `app@stop` | démarrer, arrêter les conteneurs |
| `make app@logs [SERVICE=queue]` | suivre les journaux |
| `make app@shell` | ouvrir un terminal dans le conteneur (php, composer, npm) |
| `make app@artisan ARGS="route:list"` | lancer une commande artisan |
| `make app@update` | après un `git pull` : image, dépendances, migrations |
| `make db@migrate` / `db@seed` / `db@fresh` | tables, données de démonstration |
| `make quality@lint` / `quality@fix` / `quality@stan` | contrôles du code (la CI refait les mêmes) |
| `make test@unit` | tests (Pest) |
| `make security@deps` | failles connues des dépendances |
| `make security@image` | failles connues de l'image de production (Trivy), à construire d'abord |

## Organisation

| Fichier ou dossier | Contenu |
|---|---|
| `.docker/Dockerfile` | image FrankenPHP (PHP 8.4), étape `dev` avec Composer et Node.js, étape `production` avec le code et les fichiers JS et CSS |
| `compose.yaml`, `compose.local.yaml`, `compose.production.yaml` | conteneurs `app`, `queue`, `db` ; en local `vite` et `mailpit` |
| `.make/` | commandes make : `<domaine>.mk` déclare, `scripts/<domaine>/<action>.sh` fait |
| `.githooks/` | messages de commit, scripts, fichiers sensibles, secrets (gitleaks) |
| `.ai/` | règles et skills du projet pour Laravel Boost (et Claude Code) |
| `docs/` | mise en production, plan du chantier 7 et plateforme SuiteCRM autour |

En local, `vendor/` et `node_modules/` sont dans des volumes Docker, pas dans le dossier
du projet : lus depuis le disque Windows, ils rendaient chaque page lente (6 à 13 s).

## Contribuer

Tout passe par une pull request : jamais de push sur `main`. Messages de commit en
anglais au format [Conventional Commits](https://www.conventionalcommits.org/)
(`feat: …`, `fix: …`), 72 caractères au plus, vérifiés par le hook `commit-msg` et par la CI.
