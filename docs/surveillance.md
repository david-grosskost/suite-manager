# La surveillance et les sauvegardes

**Hébergement › Surveillance** montre l'état des serveurs, des prods et de leurs sauvegardes, et les
alertes en cours. Le Suite Manager affiche ce que Grafana sait : l'installation et les réglages de la
surveillance sont dans
[server, Surveillance](https://github.com/david-grosskost/server/blob/main/docs/surveillance.md).
Qui peut voir la page : [Utilisateurs](utilisateurs.md#les-droits).

## Lire la page

Quatre états : tout va bien, attention, problème, inconnu. Le même voyant est sur la fiche du serveur
ou du client.

La lecture se fait chaque minute (toutes les 5 minutes pour les sauvegardes), et par « Actualiser ».
**Tout devient « inconnu »** quand Grafana ne répond plus ou que la dernière lecture a plus de
5 minutes : la page ne montre jamais un vieil état comme s'il était bon.

## Réagir à une alerte

1. **Ouvrir Grafana**, https://monitoring.david-grosskost.fr, pour voir la mesure et son histoire.
   L'e-mail d'alerte et la page Surveillance disent de quel serveur ou de quel site il s'agit.
2. **Chercher l'alerte** dans
   [server, Les alertes](https://github.com/david-grosskost/server/blob/main/docs/surveillance.md#les-alertes) :
   chacune y est expliquée.
3. **Le serveur entier est en panne** : décider d'une
   [bascule](https://github.com/david-grosskost/server/blob/main/docs/secours.md#basculer) sur son
   secours.

Une alerte **critique** envoie aussi une
[notification](utilisateurs.md#les-notifications-du-navigateur) à son début et à sa fin.

## Relier un serveur

Un serveur est reconnu par son adresse. Celle de **Hébergement › Serveurs** doit être la même que
`MONITORING_SERVER` dans `/srv/server/.env` sur ce serveur : le nom complet, pas l'IP. Sinon il
apparaît deux fois, dont une en « inconnu ». Un client est reconnu par le nom de son instance. Ce que
Grafana seul connaît est affiché sans lien.

## Les sauvegardes

L'onglet « Sauvegardes » d'un serveur ou d'un client liste ses sauvegardes de nuit et ses copies de
secours, à l'heure de Paris. **C'est une consultation** : on ne lance, ne restaure ni n'efface rien
d'ici. Restaurer :
[server, Restaurer une instance](https://github.com/david-grosskost/server/blob/main/docs/sauvegardes.md#restaurer-une-instance).

| Voyant | Sauvegarde de nuit | Copie de secours |
|---|---|---|
| À jour | moins de 26 heures | dans les temps |
| À venir | la prod est arrivée depuis moins de 26 heures | pareil |
| En retard | plus de 26 heures | plus de deux fois sa fréquence, plus 30 minutes |
| Absente | aucune trouvée | aucune trouvée |
| Pas de copie | | désactivée pour ce client, ou prod arrêtée |
| Inconnu | surveillance muette, ou liste relevée il y a plus de 26 heures | pareil |

Un serveur devenu muet garde ses dernières dates 30 jours. Après un déménagement, les voyants suivent
le nouveau serveur, et la liste montre les deux. La fréquence des copies se règle
[par client](clients.md#la-copie-de-secours-dun-client).

## Dépannage

| Problème | Que faire |
|---|---|
| « La surveillance n'est pas configurée » | [Mise en production, Surveillance](production.md#surveillance) |
| Tout est « inconnu » | la page dit pourquoi. « refuse le jeton » : `make monitoring@token RENEW=1` dans `/srv/server`, puis recoller le jeton. « ne répond pas » : `make monitoring@status` dans `/srv/server` |
| « Le dernier relevé a plus de 5 minutes » | `make app@logs SERVICE=scheduler` dans `/srv/suite-manager` |
| Sauvegardes « inconnu » alors que les sites vont bien | sur le serveur concerné, `cd /srv/server && make monitoring@backups FORCE=1`, puis « Actualiser » |
| Pas de notification | `cd /srv/server && make monitoring@test`, puis `make app@logs SERVICE=queue` dans `/srv/suite-manager` |
