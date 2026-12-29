<?php

return [
    'name' => 'Courriels',

    /*
    | Boîte mail du propriétaire, lue en IMAP (lecture seule : Donalde ne
    | déplace, ne supprime et ne marque jamais un message comme lu).
    | Réglable depuis la console d'administration (catalogue « Boîte mail »).
    | Gmail / Outlook : activer IMAP et créer un mot de passe d'application.
    */
    'imap' => [
        'serveur' => env('COURRIELS_IMAP_SERVEUR'),
        'port' => env('COURRIELS_IMAP_PORT', 993),
        'identifiant' => env('COURRIELS_IMAP_IDENTIFIANT'),
        'mot_de_passe' => env('COURRIELS_IMAP_MOT_DE_PASSE'),
        'dossier' => env('COURRIELS_IMAP_DOSSIER', 'INBOX'),
        'delai' => (int) env('COURRIELS_IMAP_DELAI', 30),
    ],

    /*
    | Comptes Hotmail, Outlook.com et Live : Microsoft n'accepte plus de mot de
    | passe pour lire une boîte, il faut une application déclarée dans Microsoft
    | Entra. Identifiants réglables dans la console (Connexions › Microsoft).
    */
    'microsoft' => [
        'client_id' => env('MICROSOFT_CLIENT_ID'),
        'client_secret' => env('MICROSOFT_CLIENT_SECRET'),
        'acces' => 'openid email profile offline_access https://outlook.office.com/IMAP.AccessAsUser.All',
    ],

    /*
    | Relève : premier passage limité aux N derniers jours, nombre maximal de
    | messages par relève et taille maximale lue par message, documents joints
    | compris (octets) : au-delà, le dernier document est reçu en partie et
    | signalé comme non lu.
    */
    'releve' => [
        'premiers_jours' => 7,
        'maximum' => 100,
        'taille_max' => (int) env('COURRIELS_TAILLE_MAX', 15_000_000),
    ],

    /*
    | Relecture en arrière d'une boîte (un mois, une seule fois, quand on la relie) :
    | messages reçus relus par boîte à chaque passage de dix minutes, et temps
    | donné à l'ensemble. Ces anciens messages sont lus par groupes, pour en
    | tirer un seul résumé ; « par_jour » est un garde-fou sur le coût.
    | Un ancien envoi en nombre, sans document, est rangé sans être lu par
    | Claude, sauf s'il vient d'un organisme de cette liste (administration, banque).
    */
    'reprise' => [
        'par_passage' => (int) env('COURRIELS_REPRISE_PAR_PASSAGE', 60),
        'secondes' => (int) env('COURRIELS_REPRISE_SECONDES', 150),
        'par_jour' => (int) env('COURRIELS_REPRISE_PAR_JOUR', 1000),
        'toujours_lire' => ['gouv', 'impot', 'dgi', 'cnps', 'fdfp', 'cnam', 'douane', 'tresor', 'banque', 'bank', 'cga', 'oec'],
    ],

    /*
    | Lecture par Claude : un seul appel par message, jamais répété. Les
    | messages reçus il y a plus de N jours ne sont pas analysés, et le nombre
    | d'analyses par jour est plafonné (maîtrise du coût de l'API).
    */
    'analyse' => [
        'jours' => (int) env('COURRIELS_ANALYSE_JOURS', 7),
        'maximum_par_jour' => (int) env('COURRIELS_ANALYSE_MAX_JOUR', 150),
    ],

    /*
    | Documents joints (PDF, images, Word, Excel, PowerPoint, texte), lus avec
    | le message. Les PDF d'un message sont mesurés avant lecture : au-delà du
    | plafond de jetons (environ 40 pages), ils sont annoncés comme non lus.
    */
    'documents' => [
        'maximum_par_message' => 6,
        'maximum_par_jour' => (int) env('COURRIELS_DOCUMENTS_MAX_JOUR', 60),
        'jetons_max' => (int) env('COURRIELS_DOCUMENTS_JETONS_MAX', 150_000),
    ],

    /*
    | Chaque nouveau courriel est annoncé dès sa lecture, entre ces deux heures.
    | Les urgences le sont à toute heure ; le reste attend le matin.
    */
    'annonces' => [
        'de' => (int) env('COURRIELS_ANNONCES_DE', 7),
        'a' => (int) env('COURRIELS_ANNONCES_A', 21),
    ],
];
