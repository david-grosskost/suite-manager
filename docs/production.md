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

Puis inviter le premier administrateur. Le lien pour choisir son mot de passe s'affiche :

```bash
make app@artisan ARGS='users:create-administrator prenom.nom@exemple.fr Prénom Nom'
```

Il reste à ajouter le serveur dans **Administration > Serveurs**, ouvert aux démos.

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
