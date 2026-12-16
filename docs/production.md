# Mise en production

Le suite-manager tourne sur le VPS OVH, dans `/srv/suite-manager`, derrière le
reverse-proxy : https://suite-manager.david-grosskost.fr. L'image est construite sur le
serveur, avec le code et les fichiers JS et CSS dedans. Les commandes sont les mêmes qu'en
local : `APP_ENV=production` dans le `.env` fait la différence.

## Première installation

Sur le VPS, une fois le code fusionné dans `main` :

```bash
sudo mkdir -p /srv/suite-manager && sudo chown "$USER": /srv/suite-manager
git clone https://github.com/david-grosskost/suite-manager.git /srv/suite-manager
cd /srv/suite-manager
make app@install APP_ENV=production APP_HOST=suite-manager.david-grosskost.fr
```

`app@install` crée le `.env` (mots de passe générés), construit l'image (quelques minutes),
démarre les conteneurs, crée les tables, les rôles et les hébergeurs. Aucun compte n'est
créé : ceux de l'équipe (`make db@seed`) sont réservés au local.

Ensuite, coller le jeton GitHub dans le `.env`, sur la ligne `GITHUB_TOKEN=` (jeton limité
au dépôt `suitecrm-core`, droit Actions en lecture et écriture), puis l'appliquer :

```bash
cd /srv/suite-manager && nano .env
make app@start
```

Le jeton personnel sert en attendant la GitHub App : voir la section suivante.

Puis inviter le premier administrateur. Le lien pour choisir son mot de passe s'affiche :

```bash
make app@artisan ARGS='users:create-administrator prenom.nom@exemple.fr Prénom Nom'
```

Il reste à ajouter le serveur dans **Administration > Serveurs**, ouvert aux démos.

## La GitHub App

Le suite-manager parle à GitHub au nom de la GitHub App `suite-manager-david-grosskost`
(installée sur le compte david-grosskost, tous les dépôts) dès que `GITHUB_APP_ID` est
renseigné dans le `.env` ; sinon il garde le jeton personnel `GITHUB_TOKEN`. Avec l'App,
il signe un jeton court (JWT) avec la clé privée de l'App, l'échange contre un jeton
d'installation valable une heure, et le garde en cache (chiffré) jusqu'à 5 minutes avant
qu'il expire.

**La clé privée** (`github-app.pem`) ne va ni dans Git, ni dans l'image, ni dans une
conversation. Sur le VPS, elle se pose ici :

| | |
|---|---|
| Chemin | `/srv/suite-manager/storage/app/private/github-app.pem` |
| Propriétaire | `33:33` : l'utilisateur `www-data` des conteneurs, qui doit pouvoir la lire |
| Droits | `600` : lisible par ce seul utilisateur |

Le dossier `storage/app/private` est monté en lecture seule dans les conteneurs `app` et
`queue` (`compose.production.yaml`), au même chemin qu'en local. D'abord, mettre le code à
jour sur le VPS (voir « Mettre à jour ») pour que ce montage existe.

1. Depuis le PC (PowerShell ou Git Bash), copier la clé dans le dossier personnel du VPS :

   ```bash
   cd F:/projects/suite-manager
   scp storage/app/private/github-app.pem ubuntu@vps-ovh.david-grosskost.fr:github-app.pem
   ```

2. Sur le VPS, la mettre en place avec le bon propriétaire et les bons droits, puis
   effacer la copie :

   ```bash
   sudo install -o 33 -g 33 -m 600 ~/github-app.pem /srv/suite-manager/storage/app/private/github-app.pem
   rm ~/github-app.pem
   sudo ls -l /srv/suite-manager/storage/app/private/
   ```

   La dernière ligne doit montrer `-rw------- 1 www-data www-data … github-app.pem`.

3. Ajouter ces lignes au `.env` (les deux numéros ne sont pas secrets ; le chemin est
   relatif au dossier du projet), puis appliquer :

   ```bash
   cd /srv/suite-manager && nano .env
   ```

   ```dotenv
   GITHUB_APP_ID=6233861
   GITHUB_APP_INSTALLATION_ID=193282552
   GITHUB_APP_PRIVATE_KEY_PATH=storage/app/private/github-app.pem
   ```

   ```bash
   make app@start
   ```

4. Vérifier : ouvrir une démo en cours ou en créer une. En cas d'erreur, le journal
   (`make app@logs SERVICE=queue`) dit ce qui manque : clé introuvable, illisible
   (propriétaire ou droits) ou invalide, `GITHUB_APP_ID` ou `GITHUB_APP_INSTALLATION_ID`
   vides. Pour revenir au jeton personnel, vider `GITHUB_APP_ID` et relancer
   `make app@start`.

Une fois l'App vérifiée en prod, le jeton personnel sera retiré (pull request suivante),
puis révoqué dans GitHub.

**Changer de clé** : en générer une nouvelle dans les réglages de l'App sur GitHub, la poser
comme ci-dessus, `make app@start`, puis supprimer l'ancienne clé dans GitHub.

## Mettre à jour

```bash
cd /srv/suite-manager && git pull --ff-only && make app@update
```

L'application est coupée quelques secondes, le temps de recréer les conteneurs.

## E-mails

Aucun e-mail ne part pour l'instant : chacun est écrit dans les journaux. Pour transmettre
à la main le lien d'une personne invitée depuis la page Utilisateurs :

```bash
cd /srv/suite-manager && docker logs --since 10m suite-manager-queue 2>&1 | grep 'https://.*/invitation/'
```

Ces liens donnent accès au compte : ne les envoyer qu'à la personne concernée. Pour envoyer
de vrais e-mails plus tard : `MAIL_MAILER=smtp` et les lignes `MAIL_*` du `.env`,
`LOG_LEVEL=info`, `make app@start`, et ouvrir le pare-feu SMTP (dépôt `server`).

## Données et sauvegardes

- **Base** : volume Docker. La sauvegarde de nuit du dépôt `server` l'exporte
  automatiquement, comme celles des instances SuiteCRM.
- **`.env`** : dans `/srv`, donc sauvegardé aussi. Sans sa clé `APP_KEY`, les sessions
  ouvertes et les liens d'invitation ne sont plus valables.
- **Clé de la GitHub App** : dans `/srv`, donc sauvegardée aussi. Si elle est perdue, en
  générer une nouvelle dans les réglages de l'App (voir « La GitHub App »).
- **Logos** : volume Docker, non sauvegardé. Ils ne servent que pendant la création d'une
  démo et sont effacés avec elle.
- **Limites** : ces sauvegardes sont sur le même disque que le serveur, et le suite-manager
  n'est pas copié sur le VPS Hostinger. La commande `make backup@restore` du dépôt `server`
  ne sait restaurer que les instances SuiteCRM : la procédure pour le suite-manager reste à
  écrire et à essayer.

## En cas de problème

```bash
cd /srv/suite-manager
make app@status
make app@logs SERVICE=app      # ou queue
```
