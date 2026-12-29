<?php

/*
| Ce que Donalde peut faire dans chaque application du cabinet reliée par son
| dossier. Seule source : le pont n'accepte que ces demandes, l'outil de Claude les
| décrit, et la page « Applications reliées » de la console les explique.
|
| routes : [méthode, chemin, droit, fonction de la classe d'accès, explication].
| reperes : fichiers qui font reconnaître le dossier de l'application.
*/

$entreprise = 'company_id, ou company (son nom) ; sans précision : l’entreprise du propriétaire';
$rh = [
    ['GET', 'attendance', 'lire', 'pointages', 'Pointages de la semaine qui contient date (AAAA-MM-JJ) : présences, retards, absences, heures d’arrivée et de départ'],
    ['GET', 'overview', 'lire', 'ensemble', 'Vue d’ensemble : nombre d’entreprises, abonnements, employés actifs, demandes de congé en attente'],
    ['GET', 'companies', 'lire', 'entreprises', 'Entreprises : q, page'],
    ['GET', 'companies/{id}', 'lire', 'entreprise', 'Une entreprise : responsable, employés, abonnement'],
    ['GET', 'subscriptions', 'lire', 'abonnements', 'Abonnements : state = expired, soon (30 jours) ou active'],
    ['GET', 'stats', 'lire', 'chiffres', 'Tableau de bord d’une entreprise : year, month ; effectif, masse salariale, cotisations, congés, alertes'],
    ['GET', 'employees', 'lire', 'employes', 'Employés : q, active = 1 ou 0, page ; ni salaire ni compte bancaire'],
    ['GET', 'contracts', 'lire', 'contrats', 'Contrats qui se terminent dans les prochains jours : days (60 par défaut)'],
    ['GET', 'leaves', 'lire', 'conges', 'Demandes de congé : state = pending, approved, refused ou current'],
    ['GET', 'leaves/{id}', 'lire', 'conge', 'Une demande de congé'],
    ['PUT', 'leaves/{id}', 'ecrire', 'deciderConge', 'Accorder ou refuser une demande en attente : decision = approve ou refuse, comment (obligatoire pour un refus)'],
];

return [
    'cellflow' => [
        'nom' => 'SELFLOW',
        'titre' => 'SelFlow',
        'commande' => 'selflow',
        'env' => 'SELFLOW',
        'role' => 'Ventes, clients et abonnements des entreprises',
        'classe' => 'Selflow',
        'reperes' => ['app/Modules/Admin/Modeles/Entreprise.php', 'app/Modules/Admin/Modeles/Vente.php', 'app/Modules/Authentification/Modeles/Utilisateur.php'],
        'entreprise' => $entreprise,
        'routes' => [
            ['GET', 'overview', 'lire', 'ensemble', 'Toute l’application : nombre d’entreprises, abonnements par offre et par état, échéances, paiements à vérifier, factures et total facturé du mois'],
            ['GET', 'companies', 'lire', 'entreprises', 'Entreprises de toute l’application : q, page'],
            ['GET', 'companies/{id}', 'lire', 'entreprise', 'Une entreprise : offre, échéance, points de vente, utilisateurs'],
            ['GET', 'subscriptions', 'lire', 'abonnements', 'Abonnements de toute l’application : state = expired, soon (30 jours), active ou to_pay'],
            ['GET', 'stats', 'lire', 'chiffres', 'Tableau de bord d’une entreprise : year, month (1 à 12) ; ventes, achats, TVA, trésorerie, impayés, stock'],
            ['GET', 'reports', 'lire', 'rapport', 'Rapport : report = analyse-activite, factures-vente, factures-achat ou resultat-par-site ; year, month'],
            ['GET', 'invoices', 'lire', 'factures', 'Factures de vente : q (numéro ou client), state = unpaid, from, to (AAAA-MM-JJ), page'],
            ['GET', 'invoices/{id}', 'lire', 'facture', 'Une facture avec ses lignes et son reste à payer'],
            ['GET', 'customers', 'lire', 'clients', 'Clients d’une entreprise : q, page'],
            ['GET', 'customers/{id}', 'lire', 'client', 'Un client'],
            ['POST', 'customers', 'ecrire', 'creerClient', 'Créer un client : name, type (B2B, B2C, B2G, B2F), phone, email, address, ncc (obligatoire en B2B)'],
            ['PUT', 'customers/{id}', 'ecrire', 'modifierClient', 'Modifier un client : name, phone, email, address'],
            ['DELETE', 'customers/{id}', 'supprimer', 'supprimerClient', 'Supprimer un client qui n’a aucune vente'],
            ['GET', 'drafts', 'lire', 'brouillons', 'Factures en brouillon'],
            ['GET', 'drafts/{id}', 'lire', 'brouillon', 'Un brouillon avec ses lignes'],
            ['POST', 'drafts', 'ecrire', 'creerBrouillon', 'Préparer une facture en brouillon : customer_id, date, lines = [{label, quantity, price (hors taxes), vat (0, 9 ou 18), discount en %}] ; demande la TVA si elle n’est pas dite'],
            ['DELETE', 'drafts/{id}', 'supprimer', 'supprimerBrouillon', 'Supprimer un brouillon'],
        ],
        'resume' => [
            'lire' => ['Pour toute l’application : le nombre d’entreprises et leur nom, les offres, les échéances, les paiements à vérifier, le total facturé du mois', 'Pour les entreprises du compte relié seulement : le tableau de bord, les rapports, les factures, les clients et les brouillons'],
            'ecrire' => ['Créer ou modifier un client', 'Préparer une facture en brouillon'],
            'supprimer' => ['Un brouillon', 'Un client sans aucune vente'],
        ],
        'jamais' => [
            'Transformer un brouillon en facture, ni envoyer une facture à la DGI (FNE) : une facture normalisée ne se reprend pas. Cela se fait dans SelFlow.',
            'Ouvrir les ventes ou les clients d’une entreprise que le compte relié ne gère pas.',
            'Activer, bloquer ou encaisser un abonnement.',
            'Toucher à la liaison CGA, aux clés, aux mots de passe et aux droits des utilisateurs.',
        ],
        'ressources' => [
            'Chiffres et rapports : les calculs que SelFlow fait déjà pour le Hub (DashboardApiController, HubRapportsController). Les montants sont donc les mêmes.',
            'Entreprises, abonnements, factures, clients : les modèles de SelFlow (Entreprise, PaiementAbonnement, Vente, Client).',
            'Brouillons : la table des brouillons de vente de SelFlow (BrouillonVente). Ils s’ouvrent dans Factures vente, Brouillons.',
        ],
    ],

    'contaflow' => [
        'nom' => 'COMPTAFLOW',
        'titre' => 'ComptaFlow',
        'commande' => 'comptaflow',
        'env' => 'COMPTAFLOW',
        'role' => 'Comptabilité des entreprises',
        'classe' => 'Comptaflow',
        'reperes' => ['app/Models/EcritureComptable.php', 'app/Models/PlanTiers.php', 'app/Models/Company.php'],
        'entreprise' => $entreprise,
        'routes' => [
            ['GET', 'overview', 'lire', 'ensemble', 'Vue d’ensemble : nombre d’entreprises et de cabinets, utilisateurs, abonnements par état, écritures du mois'],
            ['GET', 'companies', 'lire', 'entreprises', 'Entreprises : q, page'],
            ['GET', 'companies/{id}', 'lire', 'entreprise', 'Une entreprise : cabinet, exercices, utilisateurs, nombre d’écritures'],
            ['GET', 'subscriptions', 'lire', 'abonnements', 'Abonnements : state = expired, soon (30 jours), active ou blocked'],
            ['GET', 'exercises', 'lire', 'exercices', 'Exercices comptables d’une entreprise'],
            ['GET', 'stats', 'lire', 'chiffres', 'Tableau de bord d’une entreprise : exercise_id ; trésorerie, chiffre d’affaires, charges, résultat, créances, dettes, TVA'],
            ['GET', 'reports', 'lire', 'rapport', 'Rapport : report = balance, balance-tiers, grand-livre, grand-livre-tiers, bilan, compte-resultat, compte-exploitation ou flux-tresorerie ; exercise_id, month, compte, tiers, page'],
            ['GET', 'entries', 'lire', 'ecritures', 'Écritures : q (libellé ou pièce), account (début du compte), journal, from, to, page'],
            ['GET', 'thirdparties', 'lire', 'tiers', 'Clients et fournisseurs (tiers) : q, type = client ou fournisseur, page'],
            ['GET', 'thirdparties/{id}', 'lire', 'untiers', 'Un tiers'],
            ['POST', 'thirdparties', 'ecrire', 'creerTiers', 'Créer un tiers : name, type = client ou fournisseur, phone, email, address, ncc ; son numéro suit ceux de ComptaFlow'],
            ['PUT', 'thirdparties/{id}', 'ecrire', 'modifierTiers', 'Modifier les coordonnées d’un tiers : phone, email, address'],
            ['GET', 'drafts', 'lire', 'brouillons', 'Écritures en brouillon'],
            ['GET', 'drafts/{id}', 'lire', 'brouillon', 'Un brouillon avec ses lignes'],
            ['POST', 'drafts', 'ecrire', 'creerBrouillon', 'Préparer une écriture en brouillon : date, journal (son code), label, reference, lines = [{account, thirdparty_id, debit, credit}] ; débit et crédit égaux'],
            ['DELETE', 'drafts/{id}', 'supprimer', 'supprimerBrouillon', 'Supprimer un brouillon'],
        ],
        'resume' => [
            'lire' => ['Le nombre d’entreprises et de cabinets, les abonnements et leurs échéances', 'Le tableau de bord et les états d’une entreprise : balance, grand livre, bilan, résultat, trésorerie', 'Les écritures, les tiers et les brouillons'],
            'ecrire' => ['Créer un tiers ou modifier ses coordonnées', 'Préparer une écriture équilibrée en brouillon'],
            'supprimer' => ['Un brouillon'],
        ],
        'jamais' => [
            'Valider, modifier ou supprimer une écriture enregistrée, clôturer un exercice. Un brouillon ne compte pas tant qu’il n’est pas repris dans ComptaFlow.',
            'Activer, bloquer ou encaisser un abonnement, supprimer une entreprise.',
            'Toucher à la liaison CGA, à la liaison avec SelFlow, aux clés, aux mots de passe et aux droits des utilisateurs.',
        ],
        'ressources' => [
            'Chiffres et états : les calculs que ComptaFlow fait déjà pour le Hub (DashboardApiController, HubRapportsController). Les montants sont donc les mêmes.',
            'Entreprises, abonnements, exercices : les modèles de ComptaFlow (Company, Cabinet, Abonnement, ExerciceComptable), et sa règle des dossiers visibles par chacun (Rattachements).',
            'Tiers et brouillons : PlanTiers et Brouillon. ComptaFlow note chaque création de tiers dans son journal d’activité.',
        ],
    ],

    'rhflow' => [
        'nom' => 'RH-FLOW',
        'titre' => 'RH Flow',
        'commande' => 'rhflow',
        'env' => 'RHFLOW',
        'role' => 'Employés, contrats, congés et pointages',
        'classe' => 'Rhflow',
        'reperes' => ['Modules/Employees/Models/Employee.php', 'Modules/Leaves/Models/Leave.php', 'app/Models/PaiePeriode.php'],
        'entreprise' => $entreprise,
        'routes' => $rh,
        'resume' => [
            'lire' => ['Les entreprises, les employés actifs et les contrats qui se terminent', 'Les demandes de congé et les personnes absentes', 'Les pointages tenus dans RH Flow', 'Le tableau de bord : effectif et masse salariale totale de l’entreprise'],
            'ecrire' => ['Accorder ou refuser un congé en attente'],
            'supprimer' => [],
        ],
        'jamais' => [
            'Lire un salaire, un compte bancaire ou un numéro CNPS. Seuls les totaux de l’entreprise sortent.',
            'Calculer, valider ou modifier une paie, créer ou retirer un employé.',
            'Toucher aux abonnements, aux mots de passe et aux droits des utilisateurs.',
        ],
        'ressources' => [
            'Chiffres : les calculs que RH Flow fait déjà pour le Hub (DashboardApiController).',
            'Employés, contrats, congés : ses modèles Employee, Contract et Leave.',
            'Pointages : sa table des pointeuses, avec les règles de son écran Rapports (heure limite du lieu de travail, permissions accordées).',
            'Décision sur un congé : le même code que son écran Congés (LeavesController). Comme à l’écran, un congé accordé peut ajouter l’allocation congé à la paie du mois.',
        ],
    ],

    'gpflow' => [
        'nom' => 'GP-FLOW',
        'titre' => 'GP Flow',
        'commande' => 'gpflow',
        'env' => 'GPFLOW',
        'role' => 'Pointages et présences',
        'classe' => 'Gpflow',
        'reperes' => ['Modules/Employees/Models/Employee.php', 'Modules/Time/Models/Pointeuse.php'],
        'entreprise' => $entreprise,
        'routes' => [
            ['GET', 'offsite', 'lire', 'horsSite', 'Pointages faits hors site : state = pending, approved ou refused'],
            ['GET', 'offsite/{id}', 'lire', 'unHorsSite', 'Un pointage hors site'],
            ['PUT', 'offsite/{id}', 'ecrire', 'deciderHorsSite', 'Valider ou refuser un pointage hors site en attente : decision = approve ou refuse, comment (obligatoire pour un refus)'],
            ...$rh,
        ],
        'resume' => [
            'lire' => ['Les pointages de la semaine : arrivées, départs, retards, absences', 'Les pointages faits hors site', 'Les entreprises, les employés, les contrats et les congés'],
            'ecrire' => ['Valider ou refuser un pointage hors site', 'Accorder ou refuser un congé en attente'],
            'supprimer' => [],
        ],
        'jamais' => [
            'Lire un salaire, un compte bancaire, un numéro CNPS ou une position GPS.',
            'Créer, corriger ou effacer un pointage, créer ou retirer un employé, toucher à la paie.',
            'Toucher aux abonnements, aux mots de passe et aux droits des utilisateurs.',
        ],
        'ressources' => [
            'Pointages : le service qui fabrique déjà le rapport hebdomadaire de GP Flow (WeeklyAttendanceReportService) ; si la version installée ne l’a pas, les règles de son écran Rapports. L’écran Équipe et le rapport du vendredi les reprennent.',
            'Pointages hors site : PointageHorsSiteService, qui prévient l’employé de la décision.',
            'Employés, contrats, congés : ses modèles Employee, Contract et Leave ; décision sur un congé par le code de son écran Congés (LeavesController).',
        ],
    ],
];
