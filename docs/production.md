# Mise en production

Installer, mettre à jour et dépanner le Suite Manager. Il tourne sur le VPS OVH, dans
`/srv/suite-manager`, derrière le reverse-proxy : https://suite-manager.david-grosskost.fr. Les
commandes sont les mêmes qu'en local : `APP_ENV=production`, dans le `.env`, fait la différence.

- [Première installation](#première-installation)
- [Mettre à jour](#mettre-à-jour)
- [Le fichier `.env`](#le-fichier-env), dont [la GitHub App](#la-github-app),
  [les e-mails](#e-mails), [les notifications](#les-notifications-push) et
  [la surveillance](#surveillance)
- [Versions et failles](#versions-et-failles)
- [Données et sauvegardes](#données-et-sauvegardes)
- [En cas de problème](#en-cas-de-problème)

## Première installation

Avant : le [reverse-proxy](https://github.com/david-grosskost/reverse-proxy/blob/main/docs/installation.md#serveur)
et le [pare-feu SMTP](https://github.com/david-grosskost/server/blob/main/docs/pare-feu.md)
(`make firewall@install`) sont en place. Sans le réseau `smtp-out` du second, le conteneur `queue` ne
démarre pas.

1. **Installer**, sur le VPS :

   ```bash
   sudo mkdir -p /srv/suite-manager && sudo chown "$USER": /srv/suite-manager
   git clone https://github.com/david-grosskost/suite-manager.git /srv/suite-manager
   cd /srv/suite-manager
   make app@install APP_ENV=production APP_HOST=suite-manager.david-grosskost.fr
   ```

   La commande crée le `.env` (mots de passe générés), construit l'image, démarre les conteneurs et
   crée les tables, les rôles et les hébergeurs. Elle ne crée aucun compte. On peut la relancer.

2. **Poser la clé de [la GitHub App](#la-github-app)** : sans elle, aucune démo ne peut être créée.
3. **Remplir [le `.env`](#le-fichier-env)** : clé OVH, e-mails, notifications, surveillance.
4. **Créer la paire de clés** des liens phpMyAdmin : [Démos](demos.md#créer-la-paire-de-clés).
5. **Inviter le premier administrateur.** Le lien pour choisir son mot de passe s'affiche aussi :

   ```bash
   make app@artisan ARGS='users:create-administrator prenom.nom@exemple.fr Prénom Nom'
   ```

6. **Ajouter les serveurs** : [Serveurs](serveurs.md#ajouter-un-serveur).

## Mettre à jour

```bash
cd /srv/suite-manager && git pull --ff-only && make app@update
```

La commande reconstruit l'image avec les mises à jour de sécurité de Debian, recrée les conteneurs,
passe les migrations et remet les droits des rôles en accord avec le code. L'application est coupée
quelques secondes.

Pour installer une version précise au lieu de `main` : `git checkout v0.3.0 && make app@update`. Revenir
ensuite sur `main` avec `git checkout main`.

## Le fichier `.env`

`/srv/suite-manager/.env` contient tous les réglages et les secrets. Après chaque changement :

```bash
cd /srv/suite-manager
nano .env
make app@start      # recrée les conteneurs avec les nouvelles valeurs
```

| Lignes | Pour |
|---|---|
| `APP_KEY` | chiffrer ce que la base garde de secret. **Ne pas la changer** : la clé des liens phpMyAdmin et les mots de passe des boîtes des démos deviendraient illisibles |
| `DB_*` | la base, générés à l'installation |
| `GITHUB_APP_*` | [la GitHub App](#la-github-app) |
| `GITHUB_PRODUCTION_REVIEWER` | le compte GitHub qui approuve les prods des nouveaux clients ; vide : `GITHUB_OWNER` |
| `OVH_APPLICATION_KEY`, `OVH_APPLICATION_SECRET`, `OVH_CONSUMER_KEY` | la clé OVH limitée au DNS, posée dans chaque nouveau dépôt client ([ses droits](https://github.com/david-grosskost/suitecrm-devkit/blob/main/docs/workflows.md#ladresse-de-linstance-dns)). Sans elle, « Passer en prod » s'arrête à « Régler le dépôt » |
| `MAIL_*` | [les e-mails](#e-mails) |
| `VAPID_*` | [les notifications](#les-notifications-push) |
| `GRAFANA_*` | [la surveillance](#surveillance) |

### La GitHub App

Le Suite Manager parle à GitHub au nom de l'App `suite-manager-david-grosskost`
([ce qu'elle peut faire](github.md)). Sa clé privée ne va ni dans Git, ni dans l'image, ni dans une
conversation. Sur le VPS :

| | |
|---|---|
| Chemin | `/srv/suite-manager/storage/app/private/github-app.pem` |
| Propriétaire | `33:33`, l'utilisateur `www-data` des conteneurs |
| Droits | `600` |

1. Depuis le PC, copier la clé dans le dossier personnel du VPS :

   ```bash
   cd /f/projects/suite-manager
   scp storage/app/private/github-app.pem ubuntu@vps-ovh.david-grosskost.fr:github-app.pem
   ```

2. Sur le VPS, la mettre en place, puis effacer la copie :

   ```bash
   sudo install -o 33 -g 33 -m 600 ~/github-app.pem /srv/suite-manager/storage/app/private/github-app.pem
   rm ~/github-app.pem
   sudo ls -l /srv/suite-manager/storage/app/private/   # -rw------- 1 www-data www-data … github-app.pem
   ```

3. Mettre ces lignes dans le `.env` (les numéros ne sont pas secrets), puis `make app@start` :

   ```dotenv
   GITHUB_APP_ID=6233861
   GITHUB_APP_CLIENT_ID=Iv23lid5jwQAbrWazEUQ
   GITHUB_APP_INSTALLATION_ID=193282552
   GITHUB_APP_PRIVATE_KEY_PATH=storage/app/private/github-app.pem
   ```

4. Vérifier, sans rien écrire :

   ```bash
   make app@artisan ARGS='github:sync-repository-settings --dry-run'
   ```

   En cas d'erreur, le message dit ce qui manque : clé introuvable, illisible (propriétaire ou droits)
   ou invalide, numéro vide.

#### Changer la clé de l'App

1. Dans GitHub, réglages de l'App, en générer une nouvelle.
2. La poser comme ci-dessus, puis `make app@start`.
3. La donner aux dépôts : `make app@artisan ARGS='github:sync-repository-settings'`.
4. Seulement ensuite, supprimer l'ancienne dans GitHub.

### E-mails

Le Suite Manager envoie deux e-mails : l'invitation et le mot de passe oublié. Seul le conteneur
`suite-manager-queue` les envoie : c'est le seul que le pare-feu SMTP laisse sortir (réseau `smtp-out`).

| Ligne | Valeur |
|---|---|
| `MAIL_MAILER` | `smtp` ; `log` tant qu'aucun compte n'est prêt : les e-mails vont dans les journaux |
| `MAIL_SCHEME` | `smtps` pour le port 465 ; `null` pour le port 587 (STARTTLS) |
| `MAIL_HOST`, `MAIL_PORT` | le serveur d'envoi du fournisseur, `587` ou `465` |
| `MAIL_USERNAME`, `MAIL_PASSWORD` | le compte d'envoi |
| `MAIL_FROM_ADDRESS` | une adresse que le fournisseur autorise (SPF, DKIM) |
| `MAIL_FROM_NAME` | `"Suite Manager"`, avec les guillemets |

**Essai** : se déconnecter, « Mot de passe oublié ? », donner son adresse. L'e-mail arrive en une
minute ; le mot de passe ne change que si on suit le lien. S'il n'arrive pas,
`make app@logs SERVICE=queue` :

| Erreur | Cause |
|---|---|
| Connexion refusée | pare-feu ou réseau `smtp-out` : `make -C /srv/server firewall@status` |
| `535` | identifiants du compte d'envoi |

Avec `MAIL_MAILER=log`, le lien d'une invitation se lit dans les journaux. Il donne accès au compte : ne
l'envoyer qu'à la personne concernée.

```bash
docker logs --since 10m suite-manager-queue 2>&1 | grep 'https://.*/invitation/'
```

### Les notifications push

Les [notifications du navigateur](utilisateurs.md#les-notifications-du-navigateur) demandent une paire
de clés, à générer **une seule fois** : en changer désabonne tous les navigateurs.

```bash
docker exec suite-manager-app php artisan webpush:vapid --show   # affiche les deux lignes à coller
```

Coller `VAPID_PUBLIC_KEY` et `VAPID_PRIVATE_KEY` (secrète) dans le `.env`, puis `make app@start`.

### Surveillance

La page [Surveillance](surveillance.md) lit Grafana. Une fois celui-ci installé
([server](https://github.com/david-grosskost/server/blob/main/docs/surveillance.md#installation)) :

```bash
cd /srv/server && make monitoring@token     # crée le jeton et affiche les trois lignes à coller
```

| Ligne | Valeur |
|---|---|
| `GRAFANA_URL` | `https://monitoring.david-grosskost.fr` |
| `GRAFANA_TOKEN` | le jeton en lecture seule : secret |
| `GRAFANA_WEBHOOK_SECRET` | ce que Grafana envoie pour prouver que l'appel vient de lui : secret |

Sans les deux premières, la page dit que la surveillance n'est pas configurée. Sans la troisième, les
alertes n'envoient pas de notification.

## Versions et failles

**Versions** : release-please tient à jour une pull request de version à partir des fusions sur `main`.
La fusionner crée le tag et la version GitHub. **Rien n'est déployé** : le VPS se met à jour à la main.
La version s'affiche dans le pied de page, à droite.

**Scan de l'image** (Trivy) : à chaque pull request, et chaque lundi sur la dernière version. Seule une
faille **critique du système, avec un correctif**, fait échouer ; GitHub prévient par e-mail. Les autres
sont affichées dans le résumé.

| Faille | Correction |
|---|---|
| Du système (Debian) | `make app@update` sur le VPS : l'image reprend les mises à jour, une fois par jour au plus |
| De l'image de base (FrankenPHP) | la pull request de Dependabot |
| D'une bibliothèque PHP ou JavaScript | la pull request de Dependabot ; `make security@deps` les liste |

Pour scanner à la main, sur un PC :

```bash
docker build -f .docker/Dockerfile --target production -t suite-manager:production .
make security@image
```

## Données et sauvegardes

| Donnée | Où | Sauvegardée chaque nuit |
|---|---|---|
| La base | volume Docker | oui, exportée par le dépôt `server` |
| `.env` et clé de la GitHub App | `/srv/suite-manager` | oui |
| Clé des liens phpMyAdmin | dans la base, chiffrée avec `APP_KEY` | oui |
| Logos des démos | volume Docker | non : ils ne servent qu'à la création d'une démo |

**Deux limites.** Le Suite Manager n'est pas copié sur un autre serveur : si le VPS est perdu, ses
sauvegardes le sont aussi. Et `make backup@restore` ne restaure que les instances SuiteCRM : il n'y a pas
de procédure essayée pour le Suite Manager. Tout ce qu'il pilote reste faisable dans GitHub, et la liste
des clients se relit seule ; les comptes, les démos et l'historique seraient à refaire.

## En cas de problème

```bash
cd /srv/suite-manager
make app@status
make app@logs SERVICE=app      # ou queue, scheduler, db
```

| Problème | Regarder |
|---|---|
| Le site ne répond pas | `make app@status`, puis le [reverse-proxy](https://github.com/david-grosskost/reverse-proxy/blob/main/docs/depannage.md) |
| Une démo ou une action reste « en cours » | `SERVICE=queue` : c'est ce conteneur qui suit GitHub |
| `queue` ne démarre pas | le réseau `smtp-out` : `docker network ls --filter name=smtp-out`, puis `make -C /srv/server firewall@install` s'il manque |
| Une liste ne se met plus à jour | `SERVICE=scheduler` : il lance les [tâches planifiées](github.md#les-tâches-planifiées) |
| La surveillance est « inconnue » | [Surveillance, Dépannage](surveillance.md#dépannage) |
| Aucun e-mail ne part | [E-mails](#e-mails) |
