<?php

/*
| Catalogue des connexions réglables depuis l'espace d'administration.
| Chaque champ correspond à une clé de configuration ; la valeur saisie est
| chiffrée en base et prime sur le fichier .env. Les secrets ne sont jamais
| réaffichés : seul « configuré » apparaît.
*/
return [
    'name' => 'Administration',

    /*
    | Coffre libre : clés supplémentaires nommées, chiffrées, lues par le code
    | via Coffre::lire('nom'). Elles ne surchargent jamais la configuration.
    */
    'coffre' => [
        'limite' => 100,
    ],

    'catalogue' => [
        'claude' => [
            'libelle' => 'Cerveau Claude (Anthropic)',
            'description' => 'Compréhension, rédaction, appels d’outils. Fixer un plafond de dépense dans la console Anthropic.',
            'icone' => 'donalde',
            'champs' => [
                'assistant.claude.cle_api' => ['libelle' => 'Clé API', 'secret' => true],
                'assistant.claude.modele' => ['libelle' => 'Modèle', 'secret' => false],
            ],
        ],
        'agent' => [
            'libelle' => 'Donalde en mode agent (travaux longs)',
            'description' => 'Claude Managed Agents, avec la clé Claude ci-dessus : analyses de gros fichiers, rapports Word, Excel, PowerPoint, PDF, recherche web. Facturé à l’usage (jetons du modèle, 0,08 $ par heure de session active, 10 $ pour 1 000 recherches web). Saisir oui ou non pour les interrupteurs.',
            'icone' => 'dossier',
            'champs' => [
                'travaux.agent.actif' => ['libelle' => 'Agent actif (oui / non)', 'secret' => false],
                'travaux.agent.recherche_web' => ['libelle' => 'Recherche web (oui / non)', 'secret' => false],
                'travaux.agent.simultanes' => ['libelle' => 'Agents au travail en même temps (1 à 20)', 'secret' => false],
                'travaux.agent.duree_max_minutes' => ['libelle' => 'Durée maximale d’un travail (minutes)', 'secret' => false],
                'travaux.agent.budget_usd' => ['libelle' => 'Plafond de dépense par travail (dollars, 0 = sans plafond)', 'secret' => false],
            ],
        ],
        'voix' => [
            'libelle' => 'Voix de Donalde (ElevenLabs)',
            'description' => 'Voix clonée, avec l’accord écrit de la personne enregistrée.',
            'icone' => 'son',
            'champs' => [
                'assistant.voix.cle_api' => ['libelle' => 'Clé API', 'secret' => true],
                'assistant.voix.voix_id' => ['libelle' => 'Identifiant de la voix', 'secret' => false],
                'assistant.voix.vitesse' => [
                    'libelle' => 'Vitesse de la voix',
                    'secret' => false,
                    'options' => [
                        '0.70' => '0.70 — Très lent',
                        '0.80' => '0.80 — Lent',
                        '0.85' => '0.85 — Posé',
                        '0.90' => '0.90 — Doux',
                        '0.95' => '0.95 — Naturel',
                        '1.00' => '1.00 — Normal (par défaut)',
                        '1.05' => '1.05 — Dynamique',
                        '1.10' => '1.10 — Rapide',
                        '1.20' => '1.20 — Très rapide',
                    ],
                ],
            ],
        ],
        'google' => [
            'libelle' => 'Google Agenda',
            'description' => 'Application Google commune à l’agenda, aux mails et aux Drive. Deux comptes au maximum pour l’agenda ; ils se relient depuis la page Connexions du propriétaire.',
            'icone' => 'agenda',
            'champs' => [
                'agenda.google.client_id' => ['libelle' => 'Client ID', 'secret' => false],
                'agenda.google.client_secret' => ['libelle' => 'Client secret', 'secret' => true],
                'agenda.google.refresh_token' => ['libelle' => 'Refresh token — Compte 1 (principal)', 'secret' => true],
                'agenda.google.refresh_token_2' => ['libelle' => 'Refresh token — Compte 2 (cabinet / secondaire)', 'secret' => true],
            ],
        ],
        'drive' => [
            'libelle' => 'Google Drive (Archives & Pièces jointes)',
            'description' => 'Connecteur vers vos deux Google Drive (cabinet et personnel) pour classer et joindre les documents.',
            'icone' => 'dossier',
            'champs' => [
                'services.google_drive.client_id' => ['libelle' => 'Client ID Google', 'secret' => false],
                'services.google_drive.client_secret' => ['libelle' => 'Client secret Google', 'secret' => true],
                'services.google_drive.refresh_token' => ['libelle' => 'Refresh token — Drive 1 (Cabinet)', 'secret' => true],
                'services.google_drive.dossier_cabinet' => ['libelle' => 'ID du dossier Drive Cabinet', 'secret' => false],
                'services.google_drive.refresh_token_2' => ['libelle' => 'Refresh token — Drive 2 (Personnel)', 'secret' => true],
                'services.google_drive.dossier_perso' => ['libelle' => 'ID du dossier Drive Personnel', 'secret' => false],
            ],
        ],
        'whatsapp' => [
            'libelle' => 'WhatsApp (numéro API de Donalde)',
            'description' => 'Numéro WhatsApp Cloud API de Donalde ; le propriétaire lui écrit depuis son WhatsApp habituel.',
            'icone' => 'message',
            'champs' => [
                'integrations.whatsapp.jeton' => ['libelle' => 'Jeton d’accès', 'secret' => true],
                'integrations.whatsapp.numero_id' => ['libelle' => 'Phone number ID', 'secret' => false],
                'integrations.whatsapp.secret_app' => ['libelle' => 'Secret de l’application Meta', 'secret' => true],
                'integrations.whatsapp.jeton_verification' => ['libelle' => 'Jeton de vérification du webhook', 'secret' => true],
                'integrations.whatsapp.proprietaire' => ['libelle' => 'Numéro WhatsApp du propriétaire (international, ex. 2250700000000)', 'secret' => false],
                'integrations.whatsapp.modele_rituel' => ['libelle' => 'Modèle approuvé pour les rituels (nom)', 'secret' => false],
                'integrations.whatsapp.langue_modele' => ['libelle' => 'Code langue du modèle (ex. fr ou fr_CI)', 'secret' => false],
            ],
        ],
        'taskflow' => [
            'libelle' => 'TASKFLOW',
            'description' => 'Seulement si TaskFlow est sur un autre serveur que Donalde. Le jeton est alors le mot de passe fabriqué par le code installé dans TaskFlow. Sinon, laissez vide.',
            'icone' => 'applications',
            'champs' => [
                'integrations.applications.taskflow.url' => ['libelle' => 'Adresse (https://…)', 'secret' => false],
                'integrations.applications.taskflow.jeton' => ['libelle' => 'Jeton d’accès de Donalde', 'secret' => true],
            ],
        ],
        'cellflow' => [
            'libelle' => 'SELFLOW',
            'description' => 'Seulement si SelFlow est sur un autre serveur que Donalde. Sinon, laissez vide.',
            'icone' => 'applications',
            'champs' => [
                'integrations.applications.cellflow.url' => ['libelle' => 'Adresse (https://…)', 'secret' => false],
                'integrations.applications.cellflow.jeton' => ['libelle' => 'Jeton Sanctum', 'secret' => true],
            ],
        ],
        'contaflow' => [
            'libelle' => 'COMPTAFLOW',
            'description' => 'Seulement si ComptaFlow est sur un autre serveur que Donalde. Sinon, laissez vide.',
            'icone' => 'applications',
            'champs' => [
                'integrations.applications.contaflow.url' => ['libelle' => 'Adresse (https://…)', 'secret' => false],
                'integrations.applications.contaflow.jeton' => ['libelle' => 'Jeton Sanctum', 'secret' => true],
            ],
        ],
        'legalflow' => [
            'libelle' => 'LEGALFLOW',
            'description' => 'Suivi juridique et conformité — accès complet (hors super admin).',
            'icone' => 'applications',
            'champs' => [
                'integrations.applications.legalflow.url' => ['libelle' => 'Adresse (https://…)', 'secret' => false],
                'integrations.applications.legalflow.jeton' => ['libelle' => 'Jeton Sanctum', 'secret' => true],
            ],
        ],
        'rhflow' => [
            'libelle' => 'RH-FLOW',
            'description' => 'Seulement si RH Flow est sur un autre serveur que Donalde. Sinon, laissez vide.',
            'icone' => 'applications',
            'champs' => [
                'integrations.applications.rhflow.url' => ['libelle' => 'Adresse (https://…)', 'secret' => false],
                'integrations.applications.rhflow.jeton' => ['libelle' => 'Jeton Sanctum', 'secret' => true],
            ],
        ],
        'gpflow' => [
            'libelle' => 'GP-FLOW',
            'description' => 'Seulement si GP Flow est sur un autre serveur que Donalde. Sinon, laissez vide.',
            'icone' => 'applications',
            'champs' => [
                'integrations.applications.gpflow.url' => ['libelle' => 'Adresse (https://…)', 'secret' => false],
                'integrations.applications.gpflow.jeton' => ['libelle' => 'Jeton d’accès de Donalde', 'secret' => true],
            ],
        ],
        'sms_infobip' => [
            'libelle' => 'SMS (Infobip)',
            'description' => 'Envoi de SMS via Infobip, manuellement ou à la demande de Donalde.',
            'icone' => 'message',
            'champs' => [
                'services.infobip.url_base' => ['libelle' => 'URL de base API Infobip', 'secret' => false, 'placeholder' => 'https://grd2me.api.infobip.com'],
                'services.infobip.cle_api' => ['libelle' => 'Clé API Infobip', 'secret' => true, 'placeholder' => 'c218fa23...'],
                'services.infobip.expediteur' => ['libelle' => 'Nom ou numéro d’expéditeur', 'secret' => false, 'placeholder' => 'DC-KNOWING ou 2250700000000'],
                'services.infobip.whatsapp_expediteur' => ['libelle' => 'Numéro WhatsApp chez Infobip (secours)', 'secret' => false, 'placeholder' => '22574529052'],
            ],
        ],
        'fcm' => [
            'libelle' => 'Notifications mobiles (Firebase)',
            'description' => 'Notifications push de l’application mobile Android.',
            'icone' => 'cloche',
            'champs' => [
                'services.fcm.projet_id' => ['libelle' => 'ID du projet Firebase', 'secret' => false],
                'services.fcm.compte_service' => ['libelle' => 'Compte de service (JSON)', 'secret' => true],
            ],
        ],
        'boite_mail' => [
            'libelle' => 'Boîte mail du propriétaire (IMAP · .env)',
            'description' => 'Ancien réglage mono-boîte basé sur le fichier .env du serveur (secours). Pour gérer toutes vos boîtes DCK et Google, utilisez l’onglet « Boîtes mail (DCK / Google) ».',
            'icone' => 'mail',
            'champs' => [
                'courriels.imap.serveur' => ['libelle' => 'Serveur IMAP', 'secret' => false, 'placeholder' => 'imap.gmail.com ou mail.dc-knowing.com'],
                'courriels.imap.port' => ['libelle' => 'Port (993, connexion chiffrée)', 'secret' => false, 'placeholder' => '993'],
                'courriels.imap.identifiant' => ['libelle' => 'Adresse e-mail (identifiant)', 'secret' => false, 'placeholder' => 'constant@dc-knowing.com'],
                'courriels.imap.mot_de_passe' => ['libelle' => 'Mot de passe d’application', 'secret' => true],
                'courriels.imap.dossier' => ['libelle' => 'Dossier à lire', 'secret' => false, 'placeholder' => 'INBOX'],
            ],
        ],
        'microsoft' => [
            'libelle' => 'Microsoft (Hotmail, Outlook.com)',
            'description' => 'Application à créer une seule fois dans Microsoft Entra, pour lire les boîtes Hotmail et Outlook.com : Microsoft n’y accepte plus de mot de passe.',
            'icone' => 'mail',
            'champs' => [
                'courriels.microsoft.client_id' => ['libelle' => 'ID d’application (client)', 'secret' => false],
                'courriels.microsoft.client_secret' => ['libelle' => 'Secret client (colonne « Value »)', 'secret' => true],
            ],
        ],
        'code_mail' => [
            'libelle' => 'Code de connexion par mail',
            'description' => 'Boîte qui envoie les codes de connexion. Laissez tout vide pour utiliser la boîte SMTP habituelle de Donalde. Chaque personne active ensuite le code elle-même, page Sécurité, après un essai réussi.',
            'icone' => 'bouclier',
            'champs' => [
                'core.code_mail.serveur' => ['libelle' => 'Serveur d’envoi (SMTP)', 'secret' => false],
                'core.code_mail.port' => ['libelle' => 'Port (465 ou 587)', 'secret' => false],
                'core.code_mail.utilisateur' => ['libelle' => 'Utilisateur (l’adresse, en général)', 'secret' => false],
                'core.code_mail.mot_de_passe' => ['libelle' => 'Mot de passe (mot de passe d’application pour Gmail)', 'secret' => true],
                'core.code_mail.expediteur' => ['libelle' => 'Adresse d’expédition, si différente', 'secret' => false],
            ],
        ],
        'mail' => [
            'libelle' => 'E-mail (SMTP)',
            'description' => 'Utilisateur SMTP = compte technique qui authentifie l’envoi. Adresse d’expédition = adresse visible par le client. Adresse de réponse = boîte où arrivent les réponses du client.',
            'icone' => 'mail',
            'champs' => [
                'mail.mailers.smtp.host' => ['libelle' => 'Serveur SMTP', 'secret' => false, 'placeholder' => 'smtp.gmail.com ou mail.dc-knowing.com'],
                'mail.mailers.smtp.port' => ['libelle' => 'Port SMTP', 'secret' => false, 'placeholder' => '465 ou 587'],
                'mail.mailers.smtp.username' => ['libelle' => 'Utilisateur SMTP (authentification)', 'secret' => false, 'placeholder' => 'it.dcknowing@gmail.com'],
                'mail.mailers.smtp.password' => ['libelle' => 'Mot de passe SMTP (mot de passe d’application)', 'secret' => true],
                'mail.from.address' => ['libelle' => 'Adresse d’expédition (From)', 'secret' => false, 'placeholder' => 'donald@dc-knowing.com'],
                'mail.from.name' => ['libelle' => 'Nom affiché comme expéditeur', 'secret' => false, 'placeholder' => 'Donalde · DC-KNOWING'],
                'messages.repondre_a' => ['libelle' => 'Adresse de réponse (Reply-To — votre adresse personnelle/dirigeant)', 'secret' => false, 'placeholder' => 'constant@dc-knowing.com'],
            ],
        ],
    ],
];
