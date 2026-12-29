<?php

/*
| Fiche de TASKFLOW pour la page « Applications reliées » : mêmes rubriques que
| suite/catalogue.php. Les demandes acceptées sont dans pont.php et code/.
*/

return [
    'nom' => 'TASKFLOW',
    'titre' => 'TaskFlow',
    'commande' => 'taskflow',
    'env' => 'TASKFLOW',
    'role' => 'Tâches et employés du cabinet',
    'routes' => [],
    'resume' => [
        'lire' => ['Les employés actifs, les tâches et leur avancement', 'Le retard et la charge de chacun, pour l’écran Équipe et le rapport de la semaine'],
        'ecrire' => ['Créer, modifier, confier et terminer une tâche', 'Relancer un employé dans TaskFlow'],
        'supprimer' => ['Une tâche, récupérable avec « remets-la »'],
    ],
    'jamais' => [
        'Lire les factures, les fiches clients et les tâches privées des autres.',
        'Toucher aux mots de passe, aux droits et aux réglages.',
        'Y envoyer une tâche privée (famille, santé, couple) sans un ordre en toutes lettres.',
    ],
    'ressources' => [
        'Employés et tâches : les modèles de TaskFlow et ses propres règles, avec ses notifications.',
        'Tâches des deux côtés : une tâche du cabinet donnée à Donalde existe aussi dans TaskFlow, et un changement fait là-bas revient ici.',
        'Rapport de la semaine : les tâches de TaskFlow et les pointages de GP Flow.',
    ],
];
