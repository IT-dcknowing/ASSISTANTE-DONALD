# TaskFlow en lecture seule, par sa base

Solution de secours. À utiliser seulement si `php artisan donalde:taskflow` dit que Donalde ne peut pas ouvrir le dossier de TaskFlow. La voie normale, avec l'accès complet, est dans [TASKFLOW-PAR-LE-ENV.md](TASKFLOW-PAR-LE-ENV.md).

Donalde voit les tâches, les retards, l'écran Équipe et le rapport du vendredi. Il ne peut ni créer, ni modifier, ni supprimer, ni relancer. Rien n'est modifié dans TaskFlow.

## 1. Créer un accès en lecture seule

N'utilisez pas l'utilisateur que TaskFlow utilise déjà : il a tous les droits.

### Avec cPanel (hébergement partagé)

1. **Bases de données MySQL**, puis **Ajouter un nouvel utilisateur** : `donalde`, avec le bouton qui génère un mot de passe. cPanel ajoute un préfixe au nom.
2. **Ajouter un utilisateur à une base** : cet utilisateur et la base de TaskFlow.
3. Cochez seulement **SELECT**, puis validez.

À savoir : cPanel ne sait pas limiter plus finement. Cet utilisateur pourrait lire toute la base, factures et mots de passe chiffrés compris, même si Donalde ne lit que les tâches et l'équipe. Gardez donc son mot de passe seulement dans le `.env`.

### Avec un accès administrateur à MySQL (plus sûr)

Cet utilisateur ne voit que les colonnes utiles : ni mots de passe, ni factures, ni salaires. Remplacez `BASE_TASKFLOW` et `MOT_DE_PASSE_LONG`, puis lancez :

```sql
CREATE USER 'donalde_lecture'@'localhost' IDENTIFIED BY 'MOT_DE_PASSE_LONG';
GRANT SELECT (id, company_id, name, email, status) ON `BASE_TASKFLOW`.`users` TO 'donalde_lecture'@'localhost';
GRANT SELECT (id, name) ON `BASE_TASKFLOW`.`roles` TO 'donalde_lecture'@'localhost';
GRANT SELECT (user_id, role_id) ON `BASE_TASKFLOW`.`role_user` TO 'donalde_lecture'@'localhost';
GRANT SELECT (user_id, department_id) ON `BASE_TASKFLOW`.`employee_details` TO 'donalde_lecture'@'localhost';
GRANT SELECT (id, team_name) ON `BASE_TASKFLOW`.`teams` TO 'donalde_lecture'@'localhost';
GRANT SELECT (id, company_id, heading, priority, start_date, due_date, completed_on, created_at, deleted_at, is_private, project_id, board_column_id, responsible_id) ON `BASE_TASKFLOW`.`tasks` TO 'donalde_lecture'@'localhost';
GRANT SELECT (task_id, user_id) ON `BASE_TASKFLOW`.`task_users` TO 'donalde_lecture'@'localhost';
GRANT SELECT (id, company_id, column_name, slug) ON `BASE_TASKFLOW`.`taskboard_columns` TO 'donalde_lecture'@'localhost';
GRANT SELECT (id, project_name, client_id) ON `BASE_TASKFLOW`.`projects` TO 'donalde_lecture'@'localhost';
GRANT SELECT (user_id, company_name) ON `BASE_TASKFLOW`.`client_details` TO 'donalde_lecture'@'localhost';
```

## 2. Ajouter les lignes dans le `.env` de Donalde

```
TASKFLOW_COMPTE_ID=12
TASKFLOW_DB_HOST=localhost
TASKFLOW_DB_PORT=3306
TASKFLOW_DB_DATABASE=nom_de_la_base_taskflow
TASKFLOW_DB_USERNAME=utilisateur_en_lecture_seule
TASKFLOW_DB_PASSWORD="mot_de_passe_de_cet_utilisateur"
```

- `TASKFLOW_COMPTE_ID` : le numéro de Constant, à la fin de l'adresse de sa fiche employé dans TaskFlow. Il fixe la société que Donalde lit.
- `TASKFLOW_DB_DATABASE` : la valeur de `DB_DATABASE` dans le `.env` de TaskFlow.
- `TASKFLOW_DOSSIER`, `TASKFLOW_URL` et `TASKFLOW_TOKEN` restent vides, ici et dans la console : s'ils sont remplis, Donalde passe par l'accès complet.

N'envoyez ces lignes à personne une fois le mot de passe dedans.

## 3. Contrôler

Dans le dossier de Donalde :

```
php artisan optimize:clear
php artisan donalde:taskflow
```

Le contrôle affiche le nom du compte, le nombre d'employés et de tâches, et prévient si l'accès permet plus que lire. Si tout va bien :

```
php artisan optimize
php artisan donalde:equipe
```

L'écran Équipe se remplit, puis se met à jour toutes les heures de 7 h à 21 h.

## Si TaskFlow est sur un autre serveur

1. Chez l'hébergeur de TaskFlow : **MySQL distant**, et ajoutez seulement l'adresse IP du serveur de Donalde. Jamais `%`, qui ouvre la base à tout Internet.
2. Dans le `.env` : `TASKFLOW_DB_HOST` reçoit l'adresse du serveur de TaskFlow. Dans les commandes SQL, remplacez `localhost` par l'adresse IP de Donalde.
3. Demandez à l'hébergeur le certificat de sa base et ajoutez `TASKFLOW_DB_SSL_CA=/chemin/du/certificat.pem`, pour que la liaison soit chiffrée. Sans chiffrement, préférez l'accès installé dans TaskFlow.

## Revenir en arrière

Videz les lignes `TASKFLOW_DB_…` du `.env`, lancez `php artisan optimize:clear`, puis supprimez l'utilisateur MySQL.
