# Guide d’intégration : API de Donalde dans les applications Flow

À remettre aux développeurs de **TASKFLOW**, **SELFLOW**, **COMPTAFLOW**, **LEGALFLOW**, **RH-FLOW** et **GP-FLOW**.

> **Principe :** chaque application publie sous `/api/donald/…` seulement ce dont Donalde a besoin, avec un jeton réservé à Donalde, limité et daté. Jamais de compte super administrateur, jamais tous les champs d’une table.

---

SELFLOW, COMPTAFLOW, RH-FLOW et GP-FLOW installés sur le même serveur que Donalde n’ont rien à publier : une commande les relie par leur dossier ([notice](APPLICATIONS-FLOW.md)). Ce guide ne sert que pour une application installée ailleurs.

## 1. Règles de sécurité, communes à toutes

1. **Jeton propre à chaque application**, long et aléatoire. L’application ne garde que son empreinte SHA-256 et la compare avec `hash_equals`.
2. **Date d’expiration obligatoire**, et adresse IP du serveur de Donalde si elle est fixe.
3. **Droits séparés** : `lire`, `ecrire`, `message`, `supprimer`. Commencer par `lire`, ouvrir le reste ensuite.
4. **Un compte relié** : Donalde agit au nom d’un compte existant, choisi par son numéro, et ne voit que la société de ce compte. Ce numéro n’ouvre rien, c’est le jeton qui ouvre. Même si ce compte est administrateur, seuls passent les droits accordés et les adresses `/api/donald`. Jamais de compte de plateforme sans société.
5. **Champs nommés un par un**, en lecture comme en écriture. Ne jamais utiliser `$request->all()` ou `$request->except(...)`, ni renvoyer un modèle entier. Ne sortent jamais : mots de passe, jetons, rôles, salaires, numéros de compte.
6. **Suppression = corbeille** (`deleted_at`), un élément à la fois.
7. **Journal** de chaque appel et de chaque refus, sans le contenu ni le jeton. Limite de débit (`throttle`).
8. **HTTPS**, sans redirection : Donalde n’en suit aucune.

TASKFLOW a un script qui fait tout cela (partie 2). Pour les autres, fabriquer un jeton sur le serveur de l’application :

```bash
php -r '$t=bin2hex(random_bytes(32)); echo "Jeton, à saisir dans la console de Donalde : $t\nDONALDE_JETON_SHA256=".hash("sha256",$t)."\n";'
```

Le jeton se saisit dans la console de Donalde, jamais dans un message, un dépôt ou un fichier partagé.

---

## 2. TASKFLOW

Trois façons de le relier, dans cet ordre de priorité : l'accès installé chez lui (adresse et jeton), son dossier s'il est sur le même serveur (une commande, [notice](TASKFLOW-PAR-LE-ENV.md)), ou sa base en lecture seule ([secours](TASKFLOW-LECTURE-DIRECTE.md)). Le code de l'accès est dans `Modules/Integrations/taskflow`, et `outils/fabriquer.php` prépare ce qui se remet au développeur.

Pose par un seul script, `installer-donalde.php`, remis à part : `php installer-donalde.php NUMERO_DU_COMPTE` pose les fichiers, ajoute les adresses, fabrique le jeton et contrôle le résultat ; `php installer-donalde.php retirer` remet tout comme avant.

| Méthode | Adresse | Droit | Rôle |
| --- | --- | --- | --- |
| `GET` | `/api/donald/capabilities` | lire | Ce que l’API permet |
| `GET` | `/api/donald/employees` | lire | `id`, `name`, `email`, `department`, `active`, `self` (vrai pour le compte relié) |
| `GET` | `/api/donald/tasks?status=open&q=…` | lire | Tâches ouvertes |
| `GET` | `/api/donald/tasks?completed_from=…&completed_to=…` | lire | Tâches ouvertes, plus celles terminées entre ces dates |
| `GET` | `/api/donald/tasks/{id}` | lire | Une tâche, avec sa description |
| `POST` | `/api/donald/tasks` | ecrire | `title`, `description`, `status`, `priority`, `due_date`, `assignee_ids` |
| `PUT` | `/api/donald/tasks/{id}` | ecrire | Mêmes champs |
| `POST` | `/api/donald/employees/{id}/messages` | message | `message` : note interne à un collaborateur, jamais à un client |
| `DELETE` | `/api/donald/tasks/{id}` | supprimer | Mise à la corbeille |

Une tâche :

```json
{
  "id": 12, "title": "Déclaration TVA", "status": "open", "status_label": "À faire",
  "priority": "high", "start_date": "2026-12-01", "due_date": "2026-12-15",
  "completed_on": null, "created_at": "2026-12-01", "project": "Fiscalité", "client": "SARL Exemple",
  "assignees": [{"id": 4, "name": "Awa Kouassi"}]
}
```

`status` vaut `open`, `in_progress`, `review` (à valider) ou `done`. Les listes sont paginées (`page`, `per_page` jusqu’à 200) et répondent `{"data": […], "meta": {"last_page": 3}}`.

---

## 3. GP-FLOW : pointages, en lecture seule

`GET /api/donald/attendance?date=2026-12-09` renvoie la semaine qui contient cette date :

```json
{"data": [{
  "name": "Awa Kouassi", "email": "awa@exemple.test",
  "present_days": 3, "late_days": 1, "late_minutes": 20,
  "justified_absences": 0, "unjustified_absences": 0, "incomplete_days": 0,
  "days": [{"date": "2026-12-07", "status": "présent", "arrival": "08:20", "departure": "17:00", "late_minutes": 20}]
}]}
```

Donalde rattache un pointage à un collaborateur de TASKFLOW par l’adresse e-mail, sinon par le nom complet. Pour lire les pointages dans RH-FLOW à la place, publier la même adresse et mettre `INTEGRATIONS_POINTAGES=rhflow` dans le `.env` de Donalde.

---

## 4. Autres applications

Même forme : `GET|POST /api/donald/{ressource}`, `GET|PUT|DELETE /api/donald/{ressource}/{id}`, `GET /api/donald/capabilities`. Déclarer d’abord les ressources en lecture.

---

## 5. Dans Donalde

1. Console › Connexions : adresse HTTPS et jeton de chaque application.
2. `php artisan donalde:equipe` : première relève. Ensuite elle passe seule, toutes les heures de 7h à 21h.
3. Écran **Équipe** (propriétaire seul) : tâches et pointages par collaborateur. Le rapport de la semaine part le vendredi à 18h30 (`EQUIPE_RAPPORT_JOUR`, `EQUIPE_RAPPORT_HEURE`) et reste consultable 12 mois (`EQUIPE_CONSERVATION_MOIS`).
