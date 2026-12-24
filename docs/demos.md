# Les démos

Une démo est une instance SuiteCRM faite pour un prospect :
`https://demo-<prospect>.david-grosskost.fr`. Le Suite Manager lance les workflows de
[suitecrm-core](https://github.com/david-grosskost/suitecrm-core#démos-pour-un-client) et suit
leur exécution. Qui peut faire quoi : [Utilisateurs](utilisateurs.md#les-droits).

## Créer une démo

**Projets › Démos**, bouton de création. Le formulaire demande :

| Champ | À savoir |
|---|---|
| Le client | son nom donne l'adresse : « Atelier Martin » → `demo-atelier-martin`, 35 caractères au plus après `demo-` |
| Le logo | PNG, JPEG ou GIF, 2 Mo au plus ; en production seulement (GitHub doit pouvoir le télécharger) |
| Le prospect | nom et e-mail : ce sera son compte dans SuiteCRM |
| Le serveur | ceux qui accueillent des démos ; un serveur qui ne répond pas est grisé. Ailleurs que sur le VPS OVH, `suitecrm-core` doit d'abord recevoir les secrets `OVH_*` : sans eux, l'adresse de la démo mène au VPS OVH |
| Les extensions | celles du [catalogue](extensions.md) ; celles « par défaut » sont déjà cochées |
| Les données de démo | des fiches d'exemple, ou une instance vide |

La fiche de la démo suit la création en direct, 45 minutes au plus. Le mot de passe du prospect
s'affiche **une seule fois** : il ne sert qu'à sa première connexion, et le Suite Manager n'en
garde rien. À la fin, la personne qui a créé la démo reçoit une
[notification](utilisateurs.md#les-notifications-du-navigateur).

Une création en échec se relance depuis la fiche, si le serveur répond.

## Agir sur une démo prête

Une seule action à la fois. Les trois premières gardent tout ce que le prospect a saisi.

| Action | Effet | Workflow du core |
|---|---|---|
| Régénérer le mot de passe | un nouveau mot de passe à usage unique pour le prospect, affiché une fois | `configure-demo.yml` |
| Ajouter des extensions | rien d'autre ne change ; refusé en bloc si l'une d'elles manque à l'image de la démo | `add-demo-extensions.yml` |
| Mettre à jour | la dernière version du core ([détail](#mettre-une-démo-à-jour)) | `update-demo.yml` |
| Supprimer | l'instance, ses données et son logo | `delete-demo.yml` |

Si l'une des trois premières échoue, la démo reste prête, telle qu'avant. Ajouter des extensions
et mettre à jour sont refusés dès que le passage en prod a commencé.

### Mettre une démo à jour

La fiche affiche la version de la démo et, s'il en existe une plus récente, le bouton « Mettre à
jour ». La liste porte alors la marque « Mise à jour disponible ». Données, comptes, logo,
extensions et e-mails sont gardés. En cas d'échec, le workflow remet la démo comme avant : ce que le
prospect a saisi pendant la mise à jour est alors perdu.

La dernière version du core est relue toutes les 10 minutes (`demos:read-versions`).

## La boîte des e-mails

Une démo n'envoie aucun e-mail à l'extérieur : tout arrive dans sa boîte d'essai,
`https://mail-<adresse de la démo>`. La fiche donne l'identifiant (`demo`) et le mot de passe, à
transmettre au prospect s'il veut voir les e-mails. Le Suite Manager garde ce mot de passe
chiffré et n'envoie au serveur que son empreinte. Chaque affichage est écrit dans le journal.

« Mot de passe défini sur le serveur » : le Suite Manager ne connaît pas celui de cette démo. Il
est dans `MAILPIT_PASSWORD`, dans le `.env.local` de l'instance.

## Une démo « Introuvable »

Chaque heure, le Suite Manager appelle l'adresse de chaque démo prête. Sans réponse trois fois de
suite, la démo devient « Introuvable » : elle a sans doute été supprimée ailleurs. Elle redevient
« Prête » dès qu'elle répond. « Retirer de la liste » l'oublie, sans rien lancer sur le serveur.

Pour vérifier tout de suite, sur le VPS :

```bash
cd /srv/suite-manager
make app@artisan ARGS='demos:check-presence --dry-run'   # dit ce qui changerait, n'enregistre rien
make app@artisan ARGS='demos:check-presence'             # vérifie et enregistre
```

## Le compte commercial

Chaque nouvelle démo reçoit un compte « commercial », le même partout. Il se règle dans
**Projets › Configuration › Compte commercial des démos** (administrateurs). Un changement vaut
pour les démos créées ensuite.

Le Suite Manager écrit les réglages dans le dépôt `suitecrm-core` : variables
`SALES_FIRST_NAME`, `SALES_LAST_NAME` et `SALES_EMAIL`, secret `SALES_PASSWORD_HASH`. Il n'envoie
que l'empreinte du mot de passe et ne garde pas le mot de passe. Champ laissé vide : le mot de
passe en place reste. Si GitHub refuse un réglage, la page dit lesquels sont déjà enregistrés :
enregistrer de nouveau.

## Ouvrir la base (phpMyAdmin)

Sur une démo prête, onglet **Informations techniques**, « Ouvrir la base » ouvre son phpMyAdmin
déjà connecté (administrateurs et support). Le Suite Manager signe un lien valable une minute et
une seule fois ; la démo le vérifie avec la clé publique. Le mot de passe de la base ne quitte
pas le serveur. Chaque ouverture est écrite dans le journal.

La clé privée est dans la base du Suite Manager (table `signing_keys`), chiffrée avec `APP_KEY` :
il faut les deux pour la relire.

### Créer la paire de clés

Une fois par installation, sur le VPS :

```bash
cd /srv/suite-manager
make app@artisan ARGS='signon:generate-key'               # crée la paire, affiche la clé publique
make app@artisan ARGS='github:sync-repository-settings'   # publie la clé publique dans les dépôts
```

Une démo reçoit la clé publique à son déploiement. Sans elle, le bouton mène à la page de
connexion habituelle de phpMyAdmin.

### Remplacer la paire de clés

Clé perdue, `APP_KEY` changée ou doute sur une fuite : les deux mêmes commandes, la première avec
`--force`, puis redéployer les démos. Les liens de l'ancienne paire sont refusés.

### « Accès refusé : ouvrez la base depuis le suite-manager »

La raison est dans le journal du conteneur phpMyAdmin de la démo :

| Journal | Cause |
|---|---|
| `expired` | l'horloge d'un des serveurs dérive |
| `bad signature` | la démo a une autre clé publique : la redéployer |
| `token already used` | le lien a été rouvert : repartir du bouton |

En secours, `PHPMYADMIN_LOGIN=form` dans le `.env.local` de l'instance rend la page de connexion
habituelle.
