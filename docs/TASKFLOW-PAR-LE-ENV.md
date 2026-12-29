# Relier TaskFlow par le fichier .env : accès complet

Donalde et TaskFlow sont sur le même serveur. Donalde ouvre donc TaskFlow depuis son dossier et agit avec le propre code de TaskFlow. Aucun fichier de TaskFlow n'est modifié, et il n'y a aucun mot de passe à recopier.

Donalde peut lire les tâches et l'équipe, créer une tâche, la confier, la modifier, la mettre à la corbeille et écrire à un employé. TaskFlow envoie ses notifications et garde son historique, comme si Constant l'avait fait lui-même.

## 1. Trouver deux valeurs

**Le dossier de TaskFlow.** C'est celui qui contient le fichier `artisan`. Dans le terminal du serveur, cette commande donne la liste des dossiers possibles :

```
find ~ -maxdepth 4 -name artisan -not -path "*/vendor/*"
```

Gardez le chemin sans `/artisan` à la fin, par exemple `/home/moncompte/taskflow`.

**Le numéro de Constant.** Ouvrez sa fiche employé dans TaskFlow : c'est le nombre à la fin de l'adresse de la page, par exemple `.../employees/12`.

## 2. Ajouter ces lignes dans le `.env` de Donalde

Dans celui de Donalde, pas dans celui de TaskFlow. Remplacez le chemin et le 12 :

```
TASKFLOW_DOSSIER=/home/moncompte/taskflow
TASKFLOW_COMPTE_ID=12
TASKFLOW_DROITS=lire,ecrire,message,supprimer
```

Dans la console de Donalde, laissez vides l'adresse et le jeton de TASKFLOW.

## 3. Contrôler

Dans le dossier de Donalde, avec l'utilisateur du site et jamais avec root :

```
php artisan optimize:clear
php artisan donalde:taskflow
```

La commande ne modifie rien. Elle affiche le nom du compte, le nombre d'employés et de tâches, et finit par « La liaison marche. » Ensuite :

```
php artisan optimize
php artisan queue:restart
php artisan donalde:equipe
```

L'écran Équipe se remplit. Dans la discussion, essayez : « Crée une tâche de test dans TaskFlow et confie-la-moi », puis « Supprime-la ».

## Si le contrôle échoue

| Message | Que faire |
| --- | --- |
| Le dossier indiqué n'est pas celui de l'application | Vérifiez le chemin : il doit contenir `artisan` |
| Donalde n'a pas le droit d'écrire dans storage | Les deux sites n'ont pas le même utilisateur : demandez à l'hébergeur de les mettre sous le même, ou utilisez le code dans TaskFlow |
| Le serveur interdit proc_open | Demandez à l'hébergeur de l'autoriser pour Donalde, ou utilisez le code dans TaskFlow |
| L'application n'a pas démarré | Ajoutez `TASKFLOW_PHP=` avec le chemin du PHP de TaskFlow, par exemple `/usr/local/bin/php` |
| TASKFLOW refuse l'accès | Le compte doit être un employé ou un administrateur actif, avec une société |

En attendant, la [lecture seule par la base](TASKFLOW-LECTURE-DIRECTE.md) reste possible.

## Sécurité

- Donalde passe seulement par cette liste d'actions, même si Constant est administrateur : ni factures, ni fiches clients, ni mots de passe, ni réglages. Pour en retirer une, enlevez son mot de `TASKFLOW_DROITS`.
- Il ne voit que la société de Constant, sans les tâches privées.
- Créer, modifier, supprimer ou relancer demande votre ordre dans la discussion. Une suppression demande en plus un « oui », et la tâche reste récupérable dans la base.

## Revenir en arrière

Videz `TASKFLOW_DOSSIER`, puis `php artisan optimize:clear && php artisan optimize`. TaskFlow n'a rien à défaire.
