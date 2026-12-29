# Relier TaskFlow à Donalde : une commande

Donalde et TaskFlow sont sur le même serveur. Donalde ouvre donc TaskFlow depuis son dossier et agit avec le propre code de TaskFlow. Aucun fichier de TaskFlow n'est modifié. Il n'y a ni jeton ni mot de passe à chercher : dans la console, ne remplissez rien pour TASKFLOW.

## 1. Relier

Dans le terminal du serveur, dans le dossier de Donalde, avec l'utilisateur du site et jamais avec root. Remplacez `NUMERO` par le numéro du propriétaire dans TaskFlow (le nombre à la fin de l'adresse de sa fiche employé) :

```
php artisan donalde:taskflow NUMERO --adresse=https://adresse-de-taskflow
```

La commande :

1. trouve seule le dossier de TaskFlow ;
2. affiche le nom qui correspond au numéro ;
3. demande si c'est bien le propriétaire. Répondez `yes` seulement si le nom est le bon ;
4. écrit les réglages dans le `.env` de Donalde, et rien ailleurs.

Elle finit par « La liaison marche. » Ensuite, pour remplir l'écran Équipe :

```
php artisan donalde:equipe
```

Pour vérifier plus tard : `php artisan donalde:taskflow`, sans numéro. L'état se voit aussi dans la console, Connexions, Suite Flow, TASKFLOW.

## 2. Les tâches sont des deux côtés

- Une tâche du cabinet donnée à Donalde (discussion, voix ou écran) est enregistrée dans Donalde et dans TaskFlow. Sans nom, elle est au propriétaire. « Confie-la à Awa » la donne à Awa, avec la notification de TaskFlow.
- Titre, échéance, priorité, état, responsables et suppression restent liés. Un changement fait dans TaskFlow revient dans Donalde en dix minutes environ, de 6 h à 22 h.
- Le privé reste dans Donalde : famille, santé, couple et le reste de la vie personnelle ne vont dans TaskFlow que si le propriétaire le demande en toutes lettres, par exemple « mets-la aussi dans TaskFlow ». « Garde-la pour moi » fait l'inverse.
- Tant que TaskFlow n'est pas relié, les tâches attendent dans Donalde. Elles partent ensuite toutes seules, une seule fois.
- Une tâche effacée dans TaskFlow n'est jamais effacée dans Donalde sans demander : elle apparaît dans « À suivre ».

## 3. Si la commande s'arrête

| Message | Que faire |
| --- | --- |
| TASKFLOW n'est pas dans les dossiers que Donalde peut voir | Ajoutez `--dossier=/chemin/de/TASKFLOW`, le dossier qui contient `artisan` |
| Plusieurs dossiers ressemblent à TASKFLOW | Relancez avec `--dossier=` et le bon chemin de la liste |
| TASKFLOW refuse l'accès | Le numéro doit être celui d'un employé ou d'un administrateur actif, avec une société |
| Donalde n'a pas le droit d'écrire dans storage | Les deux sites n'ont pas le même utilisateur : demandez à l'hébergeur de les mettre sous le même |
| Le serveur interdit proc_open | Demandez à l'hébergeur de l'autoriser pour Donalde, ou utilisez le code dans TaskFlow |
| Un jeton TASKFLOW est enregistré dans la console | Console, Connexions, TASKFLOW, Réglage avancé, « Délier », puis relancez |

Si l'hébergeur interdit proc_open seulement au site, et pas au terminal, les tâches partent quand même : la tâche planifiée de Donalde les envoie dans la minute. L'écran Équipe se remplit alors aussi par le terminal et la tâche planifiée.

En attendant, la [lecture seule par la base](TASKFLOW-LECTURE-DIRECTE.md) reste possible.

## 4. À la main

La commande écrit ces lignes dans le `.env` de Donalde. Vous pouvez aussi les poser vous-même, puis lancer `php artisan optimize:clear` et `php artisan donalde:taskflow` :

```
TASKFLOW_DOSSIER=/home/moncompte/taskflow
TASKFLOW_COMPTE_ID=NUMERO
TASKFLOW_DROITS=lire,ecrire,message,supprimer
TASKFLOW_ADRESSE=https://adresse-de-taskflow
```

## Sécurité

- Donalde passe seulement par cette liste d'actions, même si le propriétaire est administrateur : ni factures, ni fiches clients, ni mots de passe, ni réglages. Pour en retirer une, enlevez son mot de `TASKFLOW_DROITS`.
- Il ne voit que la société du propriétaire, sans les tâches privées des autres.
- Créer, modifier, supprimer ou relancer demande un ordre du propriétaire : écrit ou dit dans la discussion, ou son propre geste à l'écran. Un agent de fond, un mail reçu ou un collaborateur ne met rien dans TaskFlow.
- Une tâche supprimée dans TaskFlow reste récupérable dans sa base, et avec « remets-la » dans Donalde.

## Revenir en arrière

Videz `TASKFLOW_DOSSIER`, puis `php artisan optimize:clear` et `php artisan optimize`. TaskFlow n'a rien à défaire.
