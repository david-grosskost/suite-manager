# Les utilisateurs

Qui a un compte, ce qu'il peut faire, et ce qui le prévient. Les comptes se gèrent dans
**Administration › Utilisateurs**.

## Les comptes

Pas d'inscription libre : un administrateur **invite** chaque personne. Elle reçoit un e-mail et
choisit son mot de passe ; le lien est valable 7 jours et se renvoie. « Mot de passe oublié ? » envoie
un lien valable 60 minutes.

Un compte se **désactive**, il ne se supprime pas : l'historique garde qui a fait quoi. Une session
ouverte se ferme à la page suivante.

Chacun change son nom et son mot de passe dans « Mon profil ». L'e-mail et le rôle sont changés par un
administrateur. Une personne a un seul rôle.

Le tout premier administrateur se crée [en ligne de commande](production.md#première-installation).

## Les droits

| Droit | Administrateur | Support | Commercial | Consultant |
|---|---|---|---|---|
| Voir toutes les démos | oui | oui | oui | oui |
| Démos : créer, mettre à jour, extensions, nouveau mot de passe du prospect, supprimer | oui | oui | oui | non |
| Voir le mot de passe de la boîte des e-mails d'une démo | oui | oui | oui | non |
| Ouvrir la base d'une démo (phpMyAdmin) | oui | oui | non | non |
| Passer une démo en prod, relancer une étape en échec | oui | oui | oui | non |
| Clients : liste et fiches | oui | oui | oui | oui |
| Clients : déployer, staging, extensions, e-mails, copie de secours, déménager, scanner | oui | oui | non | non |
| Retirer un client, abandonner une opération | oui | non | non | non |
| Installer en local | oui | oui | non | non |
| Surveillance et sauvegardes, en lecture | oui | oui | non | oui |
| Configuration : serveurs, hébergeurs, extensions, dépôts GitHub, fusions automatiques, compte commercial, utilisateurs | oui | non | non | non |
| Notifications des alertes et des failles | oui | non | non | non |

Le menu cache ce qu'un rôle ne peut pas faire, et le serveur le refuse aussi. « Actualiser » est une
lecture : il suit le droit de voir la page.

## Changer un droit

Les rôles sont fixes : ils sont écrits dans `RoleName::permissions()`, sans écran de réglage.

1. Changer la liste, le tableau ci-dessus et les tests.
2. Fusionner, puis `make app@update` : il remet les droits en accord avec le code.

Une permission nouvelle va aux administrateurs seulement, tant que rien d'autre n'est écrit. Trois
tests gardent la règle : `RolePermissionsTest` compare chaque rôle à sa liste, `RouteAccessTest`
essaie chaque adresse avec chaque rôle (une adresse oubliée le fait échouer), `RoleDataTest` vérifie
qu'une donnée interdite ne quitte pas le serveur.

## Les notifications du navigateur

Chacun les active sur **Mon profil**, « Activer sur ce navigateur », dans chaque navigateur où il les
veut. Elles arrivent même si l'onglet est fermé ; un clic ouvre la page concernée.

| Quand | Qui |
|---|---|
| La création d'une démo est finie, réussie ou non | la personne qui l'a créée |
| Des extensions ajoutées, une démo mise à jour, avec ou sans succès | la personne qui l'a demandé |
| Une nouvelle faille critique chez un client | les administrateurs |
| Une alerte critique commence ou se termine | les administrateurs |

« Pas encore configurées sur le Suite Manager » :
[Mise en production, Les notifications push](production.md#les-notifications-push).
