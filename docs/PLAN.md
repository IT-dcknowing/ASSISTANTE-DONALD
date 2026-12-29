# Donalde — Plan détaillé de réalisation

Référence : [cahier des charges](cahier-des-charges.md). Ce plan dit ce qui est **livré dans ce dépôt (V1)**, ce qui reste **à brancher** (clés, comptes) et ce qui vient **ensuite (V2, V3)**.

Règle d'or appliquée partout : **Donalde propose, vous validez.** Elle n'écrit jamais d'elle-même à un tiers et n'engage aucune dépense : un message (WhatsApp, SMS, mail) ne part que sur votre ordre ou votre « oui » ; un mouvement d'argent qu'elle saisit reste « à valider ».

---

## 1. Architecture

| Couche | Choix | Pourquoi |
| --- | --- | --- |
| Noyau | Laravel 13, PHP 8.3, modules `nwidart/laravel-modules` | Chaque domaine est un module indépendant ; on ajoute un pôle sans toucher aux autres |
| Base | SQLite en développement, MySQL en production (VPS LWS) | Simple à démarrer, robuste en ligne |
| Cerveau | API Claude (`claude-opus-5-5`), outils appelés par le modèle | Claude choisit l'outil, Laravel vérifie et exécute |
| Voix | Dictée et voix du navigateur (gratuit) ; voix clonée ElevenLabs si clé | Fonctionne tout de suite, s'améliore ensuite |
| Interface | Blade + Tailwind 4 + Alpine, PWA installable | Web et mobile avec un seul code, installable sur téléphone |
| Rituels | Planificateur Laravel (`schedule:run` chaque minute), fuseau Africa/Abidjan | Heures modifiables dans Réglages |
| Canaux | Notifications en base + e-mail ; WhatsApp (webhook) | Le briefing vous trouve où vous êtes |

### Registres du module Core (le cœur de la modularité)

Core ne connaît aucun autre module. Chaque module s'y **inscrit** dans son `ServiceProvider` :

| Registre | Rôle | Exemple |
| --- | --- | --- |
| `Navigation` | Entrées de menu (bureau, mobile) | Finances → `finances.index` |
| `Panneaux` | Cartes de l'écran « Aujourd'hui » | Tâches du jour, Agenda, Échéances |
| `Outils` | Outils que Claude peut appeler | `creer_tache`, `proposer_mouvement`, `preparer_message` |
| `Rubriques` | Sections des briefings et rapports | Tâches, Agenda, Finances, Routines |
| `Veilles` | Points à suivre : ce qui attend le propriétaire, avec la prochaine étape proposée | Tâches en retard, courriels sans réponse, échéances clients |

Désactiver un module dans `modules_statuses.json` retire proprement son menu, ses cartes, ses outils, ses rubriques et ses points à suivre.

### Suivi autonome (« À suivre »)

`Modules\Core\Services\Suivi` lit toutes les sources déclarées dans `Veilles` et décide quand en parler :

- **aussitôt, une seule fois** pour ce qui ne peut pas attendre, vérifié toutes les 5 minutes, chaque minute pour les rendez-vous (rendez-vous dans la demi-heure, courriel urgent, alerte fiscale, sociale ou de paiement) ;
- **en un seul rappel groupé**, à deux heures réglables (10h et 15h), pour ce qui traîne ; trois rappels au plus par point, puis il reste listé sans être répété ;
- jamais pour un point réglé, reporté ou mis de côté.

| Domaine | Ce que Donalde remarque | Prochaine étape proposée |
| --- | --- | --- |
| Mail | Chaque nouveau message, annoncé une fois avec expéditeur, date et heure de réception, échéance et explication (hors infolettres ; entre 7h et 21h, urgences à toute heure) ; échéance rappelée la veille et le jour même (trois jours avant si urgent) ; demande sans échéance restée sans réponse après 48 h (24 h si urgent) ; boîte qui ne se relève plus ; e-mail préparé non envoyé | Tâche, rendez-vous ou réponse prête à relire |
| Tâches | En retard ; « en attente » sans nouvelles depuis 7 jours | Reporter, abandonner, relancer |
| Agenda | Rendez-vous imminent ; chevauchement dans les 7 jours | Ouvrir l'agenda |
| Clients | Échéance à J-3 ou dépassée | En faire une tâche, marquer traitée |
| Finances | Paiement à échéance, mouvements à valider | Ouvrir Finances (aucune action sur l'argent) |
| Réunions | Actions d'un compte rendu non lancées | Créer les tâches |
| WhatsApp | Dernier mot au correspondant depuis 48 h | En faire une tâche |
| Équipe | Tâches en retard ou à valider dans TASKFLOW, relève interrompue | Relancer dans TASKFLOW |
| Plan de match | Projet sans étape datée ou en retard, habitude manquée | En faire une tâche, pointer |

Rien n'est exécuté sans un clic sur l'écran ou un ordre dans la discussion (`points_a_suivre`, `traiter_point_a_suivre`).

---

## 2. Modules livrés (V1)

| Module | Contenu | Outils Donalde |
| --- | --- | --- |
| **Core** | Connexion, écran Aujourd'hui, Réglages (heures des rituels, seuils), notifications, journal d'audit, design or/blanc/noir | — |
| **Taches** | Tâches des 9 pôles, priorités à feux, report, « parole tenue » sur 7 jours | `creer_tache`, `lister_taches`, `mettre_a_jour_tache` |
| **Agenda** | Semaine, créneaux protégés (culte, famille) avec alerte de conflit, synchro Google Agenda (un calendrier par pôle) | `creer_evenement`, `lister_agenda` |
| **Finances** | 4 comptes FCFA (caisse cabinet, BOA, caisse perso, banque perso), mouvements, transferts dans un même périmètre, tirages plafonnés, paiements récurrents, budget avec feux ≤5 % / 5–15 % / >15 % | `proposer_mouvement`, `soldes_tresorerie`, `ajouter_paiement_recurrent` |
| **PlanDeMatch** | Objectifs, projets (max 3 actifs par pôle), routines (1 seule en test, ancrée après 30 jours de chaîne), historique des changements avec raison | `pointer_routine` |
| **Contacts** | Carnet par relation, aiguillage vers WhatsApp/SMS/mail/appel | `preparer_message` (lien pré-rempli, jamais d'envoi) |
| **Courriels** | Relève IMAP en lecture seule toutes les 10 min ; chaque message est lu une fois avec ses documents joints (PDF, images, Word, Excel, PowerPoint, texte) : résumé, explication complète, catégorie, urgence, ce qui est attendu, échéance, signal d'alerte, message suspect ; propositions à accepter ; demandes closes quand la réponse est vue dans les messages envoyés | `lire_courriels`, `lire_contenu_courriel`, `traiter_courriel`, `traiter_proposition_courriel` |
| **Assistant** | Discussion écrite et vocale, mode mains libres, mémoire des conversations, voix clonée, consignes de prudence | Boucle d'outils (20 tours max) |
| **Rituels** | Briefing 7h (fait la veille, réunions et décisions, programme, urgences), relances toutes les 2h de 9h à 17h, rapport 18h30 (fait, réunions, resté ouvert, reporté), préparation 21h ; envoi en notification | — |
| **Integrations** | Webhook WhatsApp (propriétaire uniquement, signature vérifiée, notes vocales transcrites), TaskFlow (tâches, relances), suivi de l’équipe et rapport hebdomadaire (`donalde:equipe`), écran « Connexions » | `consulter_taskflow`, `suivi_equipe` (les tâches du cabinet créées avec `creer_tache` vont aussi dans TaskFlow) |

| **Tiers** | Base clients, fournisseurs, prospects, partenaires (RCCM, NCC, contact, délai de paiement), historique des échanges, coordonnées bancaires chiffrées | `rechercher_tiers` |
| **Administration** | Espace super admin (rôle + 2FA + confirmation) : connexions chiffrées réglables à chaud, utilisateurs par invitation, journal d'audit vérifiable, applications Flow (TaskFlow, CellFlow, RHFlow, ContaFlow) | — |

Interface : barre latérale gauche par groupes (Pilotage, Organisation, Relations, Finances, Système), tiroir sur mobile. Sécurité : voir [SECURITE.md](SECURITE.md). WhatsApp : voir [WHATSAPP.md](WHATSAPP.md). Déploiement VPS : voir [DEPLOIEMENT.md](DEPLOIEMENT.md).

Application installable (PWA) : manifeste, icônes, service worker, page hors ligne, barre d'onglets mobile avec micro central.

Tests : 51 tests de fonctionnalité (accès, sécurité et 2FA, administration, tiers, tâches, conflits d'agenda, trésorerie, routines, assistant avec moteur simulé, rituels, WhatsApp).

---

## 3. Mise en route

```bash
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
php artisan donalde:proprietaire votre@email --nom="KEYMAN Constant"
php artisan serve
```

En production, une seule tâche cron : `* * * * * cd /chemin && php artisan schedule:run`, et un worker : `php artisan queue:work`.

### Ce qu'il faut fournir (fichier `.env`, jamais dans le code)

| Brancher | Variables | Effet |
| --- | --- | --- |
| Cerveau Claude | `ANTHROPIC_API_KEY` | Donalde comprend, range, rédige. Sans clé : saisie manuelle uniquement |
| Voix clonée | `ELEVENLABS_API_KEY` puis `php artisan donalde:voix:cloner` → `ELEVENLABS_VOICE_ID` | La voix de référence est dans `Modules/Assistant/resources/voix/`. **Cloner une voix exige le consentement écrit de la personne enregistrée.** |
| Google Agenda | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REFRESH_TOKEN`, `GOOGLE_CALENDAR_*` | Synchro des rendez-vous par pôle |
| WhatsApp | `WHATSAPP_*` ; webhook `https://votre-domaine/passerelle/webhooks/whatsapp (préfixe DONALDE_CHEMIN_API)` | Parler à Donalde depuis WhatsApp |
| TaskFlow | `TASKFLOW_URL`, `TASKFLOW_TOKEN` (voir GUIDE-API-APPLICATIONS-FLOW.md) | Tâches du cabinet, écran Équipe, rapport du vendredi |
| GP-Flow | `GPFLOW_URL`, `GPFLOW_TOKEN` | Pointages dans le rapport de l’équipe |
| E-mail | `MAIL_*` (SMTP LWS) | Briefings par mail |

L'écran **Connexions** indique ce qui est branché.

---

## 4. Feuille de route

### Phase 0 — Comptes (1 jour)
Clé API Claude avec plafond mensuel, compte ElevenLabs, projet Google Cloud (API Calendar), VPS LWS, nom de domaine HTTPS.

### Phase 1 — Mise en ligne de la V1 (1 semaine)
Déploiement sur le VPS (Nginx, PHP 8.3, MySQL, Supervisor pour la file, cron), sauvegardes quotidiennes de la base, création du compte, saisie des 4 soldes d'ouverture, des routines et des projets actifs.

### Phase 2 — Rodage (2 semaines)
Utilisation réelle, réglage des heures et des consignes, relecture du journal d'audit. Donalde reste en « propose, vous validez ».

### Phase 3 — V2 (2 à 3 semaines)
| Lot | Contenu |
| --- | --- |
| WhatsApp coexistence | Numéro WhatsApp Business relié à l'API (cahier §12), modèles de messages approuvés pour les relances hors 24h |
| Mails | ✅ Comptes Google, Microsoft et à mot de passe reliés depuis Connexions ; lecture IMAP toutes les 10 min, documents joints compris, tri par échéance, explication, annonce de chaque message, rappels et propositions |
| Pièces jointes et archives | Classement Drive (cahier §11, §13), pièces à joindre et à envoyer |
| TaskFlow | Bulle Donalde dans TaskFlow, écriture après une semaine de lecture seule |
| Mémoire | Base de connaissances (procédures, contacts clés, préférences) |

### Phase 4 — V3, le cabinet (lots du cahier §24)
Communications et alertes clients (§14), veille réglementaire (§15), personnel et paie via RH Flow / GP Flow (§17), contrôle qualité (§18), rapport mensuel client (§19), rentabilité et recouvrement (§20), assistance aux réunions avec transcription (§21), formation (§22).

### Application mobile Android
API v1 prête (module Mobile, voir [API-MOBILE.md](API-MOBILE.md)) : jetons d'appareil avec double authentification, journée, tâches, agenda, trésorerie, clients et missions, Donalde. L'APK est déposé par le super administrateur et téléchargeable par lien (`/application`) ; l'application vérifie les mises à jour via `/version`. Notifications push : clés Firebase dans Administration › Connexions. La PWA reste installable depuis le navigateur.

---

## 5. Limites assumées

- **Facebook, TikTok, Instagram** : leurs API ne donnent pas accès aux messages privés d'un compte personnel. Donalde prépare publications et réponses ; vous publiez.
- **WhatsApp personnel** : illisible par API. Donalde lui écrit depuis le numéro API (fenêtre de 24 h, sinon modèle approuvé) ; le numéro Business du cabinet pourra être raccordé par coexistence.
- Donalde ne voit pas ce que vous faites en continu : elle relance à heures fixes et se met à jour avec vos réponses.

## 6. Sécurité et coûts

- Voir [SECURITE.md](SECURITE.md) : 2FA, confirmation renforcée, CSP, chiffrement des données bancaires, journal chaîné, plan paiements.
- Clés : saisies dans la console (Connexions, Coffre de clés), chiffrées en base ; `.env` en repli. Données clients : vérifier la conformité ARTCI avant de traiter des messages clients.
- Coûts de fonctionnement : API Claude à l'usage (fixer un plafond), ElevenLabs (abonnement), VPS, messages WhatsApp facturés par Meta.
