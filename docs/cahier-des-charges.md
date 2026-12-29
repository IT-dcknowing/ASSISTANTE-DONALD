# Donalde, secrétaire générale IA — Cahier des charges et démarche Claude Code

Nov 27, 2026 · @KEYMAN Constant

## 1. Contexte et objectif

L'objectif est de construire, avec Claude Code, une application personnelle nommée Donalde : une secrétaire générale IA unique qui tient l'ensemble de l'agenda et des engagements de KEYMAN Constant, au cabinet DC-KNOWING comme dans la vie familiale, écclesiale, sociale et universitaire.

Donalde n'est pas une personne physique. C'est une application à son nom, disponible sur téléphone, tablette et ordinateur, et joignable sur WhatsApp. Claude tourne en arrière-plan comme moteur ; l'utilisateur n'a pas besoin d'ouvrir Claude pour s'en servir.

Trois résultats attendus :

- **Un seul planning** : toutes les tâches et rendez-vous, tous domaines confondus, au même endroit.
- **Un suivi dynamique** : liste du jour le matin, relances dans la journée, rapport le soir, mise à jour automatique de TaskFlow.
- **Une plume** : courriers, réponses et prises de parole rédigés avec la rigueur d'un financier et d'un juriste.

## 2. Périmètre : les six pôles

L'agent couvre six pôles, chacun avec son propre calendrier et ses propres types de tâches.

| Pôle | Ce que l'agent gère | Source de données |
| --- | --- | --- |
| Cabinet DC-KNOWING | Tes tâches et dossiers clients, suivi des tâches des collaborateurs (faites, en cours, en attente de ta validation), échéances fiscales et sociales | TaskFlow (base du cabinet) + calendrier « Cabinet » |
| Famille | Sorties avec les enfants, scolarité, factures, loyer, rendez-vous | Calendrier « Famille » + liste des paiements récurrents |
| Église | Engagements de responsable, réunions, planification des activités | Calendrier « Église » |
| Études | Cours de licence 3 finance-comptabilité et de master 1 droit privé, examens, mémoire, rapports, temps de révision | Calendrier « Études » |
| Vie sociale | Engagements avec les amis, événements, hobbies | Calendrier « Social » |
| Plume | Courriers, réponses aux clients, reformulations, prises de parole au registre financier et juridique | Base de connaissances (ton historique et tes modèles) |

## 3. Fonctionnalités détaillées

Le projet se construit en deux temps : une version 1 utilisable en quelques semaines, puis les branchements plus lourds en version 2.

| Fonctionnalité | Description | Version |
| --- | --- | --- |
| Saisie libre | Tu dictes ou écris « RDV banque NSIA jeudi 10h » ; l'agent crée la tâche ou l'événement dans le bon pôle | V1 |
| Briefing du matin (7h) | Liste des tâches du jour tous pôles confondus, triée par priorité, avec échéances | V1 |
| Relances dans la journée | Point régulier (par exemple toutes les 2 heures) : « Tu travailles sur quoi ? Besoin de quoi ? », puis mise à jour des tâches | V1 |
| Rapport du soir (18h30) | Tâches non bouclées et proposition de report ; tâches des collaborateurs en retard ou en attente de validation | V1 (toi), V2 (collaborateurs) |
| Agenda unifié | Lecture et écriture dans Google Calendar, un calendrier par pôle | V1 |
| Paiements récurrents | Loyer, factures, scolarité : rappel quelques jours avant l'échéance | V1 |
| Plume financière et juridique | Rédaction et reformulation de courriers, messages et interventions dans ton style | V1 |
| Connexion TaskFlow | Lecture des tâches des collaborateurs, écriture de tes tâches, suivi des validations | V2 |
| Assistant WhatsApp | Numéro WhatsApp Business dédié : tu lui parles ou lui transfères un message client, il propose une réponse | V2 |
| Échanges vocaux | Dans l'application : tu parles, Donalde transcrit, agit et te répond à voix haute, comme une conversation. Sur WhatsApp : elle transcrit tes notes vocales et répond | V1 (application), V2 (WhatsApp) |
| Base de connaissances | Ton historique Claude exporté, tes modèles de courriers et tes dossiers types | V2 |

Règle de prudence : l'agent **propose** puis attend ta validation avant tout envoi à un tiers (client, collaborateur, banque). Il n'envoie seul qu'à toi.

## 4. Architecture technique

Tout passe par un seul serveur : tu parles à Donalde par l'application, WhatsApp ou le mail, et le serveur lit et écrit dans tes outils.

&#91;embedded content: architecture de Donalde · 3 entrées, 1 serveur, 4 connexions\]

Le moteur Claude est appelé par la clé API Anthropic ; le planificateur déclenche seul le briefing, les relances et le rapport, sans que tu ouvres l'application. Technologie retenue : la suite Flow du cabinet est en Laravel chez LWS. Donalde sera un noyau Laravel (MySQL) relié à chaque application Flow par API, avec l'API Claude comme moteur et une application web installable (PWA). Le détail est en section 24.

## 5. Démarche pas à pas avec Claude Code

Tu pilotes, Claude Code écrit le code. Ton rôle est de décrire, valider chaque étape et tester ; avance phase par phase et ne passe à la suivante que quand la précédente marche.

### Étape 0 — Préparer les comptes

- [ ] Ton abonnement Claude, qui donne accès à Claude Code (pour construire).
- [ ] Un compte sur la Console Anthropic avec une clé API : c'est elle qui fera tourner l'agent au quotidien, facturée à l'usage, à part de l'abonnement.
- [ ] Ton compte Google : crée cinq calendriers (Cabinet, Famille, Église, Études, Social).
- [ ] Un petit serveur en ligne (VPS) pour héberger l'application, à louer en phase 4.
- [ ] Pour la V2 : un compte Meta Business et un numéro de téléphone dédié à l'agent, jamais utilisé sur WhatsApp classique.

### Étape 1 — Ouvrir le projet

1. Installe Claude Code sur ton ordinateur, ou utilise-le depuis l'application Claude (web ou desktop).
2. Crée un dossier vide nommé `donalde` et ouvre Claude Code dedans.
3. Demande-lui de créer un fichier `CLAUDE.md` et colle-y ce cahier des charges (sections 1 à 4) : c'est la mémoire permanente du projet, il la relit à chaque session.

### Étape 2 — Faire valider l'architecture

Passe Claude Code en mode plan et colle le prompt n°1 (section 6). Il propose une architecture et un découpage ; tu relis, tu corriges, tu valides. Aucun code n'est écrit avant ton accord.

### Étape 3 — Construire la V1 en quatre phases

1. **Socle et agenda** (prompt n°2) : base de tâches, connexion Google Calendar, saisie libre en français.
2. **Rituels quotidiens** (prompt n°3) : briefing de 7h, relances, rapport de 18h30, envoyés par mail et notification.
3. **Interface** (prompt n°4) : application web installable sur le téléphone (icône sur l'écran d'accueil), aux couleurs du cabinet.
4. **Mise en ligne** (prompt n°5) : déploiement sur le serveur, sauvegardes, accès protégé par mot de passe.

Après chaque phase : tu testes toi-même une journée, tu notes ce qui cloche, tu le donnes à Claude Code.

### Étape 4 — Brancher TaskFlow (V2)

Comme TaskFlow a été développé par le cabinet, Claude Code peut lire son code et écrire le connecteur lui-même (prompt n°6). Il te faut seulement l'accès au dépôt de TaskFlow et une heure d'un développeur de l'équipe pour valider l'accès à la base : lecture seule d'abord, écriture ensuite.

### Étape 5 — Brancher WhatsApp (V2)

Claude Code relie l'agent à l'API WhatsApp Business de Meta (prompt n°7). Tu enregistres le numéro de l'agent comme contact « Donalde » : tu lui écris, tu lui transfères des messages clients, tu lui envoies des vocaux.

### Étape 6 — Nourrir la mémoire (V2)

Exporte tes données depuis les paramètres de Claude, puis demande à Claude Code d'en extraire une base de connaissances (prompt n°8) : dossiers clients, habitudes, style d'écriture. Aucune autorisation d'Anthropic n'est nécessaire : ces données t'appartiennent.

## 6. Prompts prêts à coller dans Claude Code

Colle-les dans l'ordre, un par session de travail. Chaque prompt suppose que le `CLAUDE.md` contient ce cahier des charges.

**Prompt n°1 — Architecture (en mode plan)**

```text
Lis CLAUDE.md. Je ne suis pas développeur : explique tes choix simplement.
Propose l'architecture technique de l'application « Donalde », secrétaire générale IA :
langage, base de données, structure des dossiers, modèle de données
(tâche, événement, pôle, paiement récurrent, collaborateur), et un découpage
en phases. Utilise l'API Claude (avec des outils) et la clé API Anthropic comme moteur.
Respecte la stack du cabinet : Laravel et MySQL sur un VPS LWS (section 24).
N'écris aucun code avant ma validation.
```

**Prompt n°2 — Socle et agenda**

```text
Phase 1. Crée le socle : base des tâches avec les six pôles, connexion à
Google Calendar (un calendrier par pôle), et un outil de saisie libre :
quand j'écris « Remise des notes de Lilia vendredi 15h », l'agent crée
l'événement dans le bon calendrier et me demande confirmation.
Guide-moi pas à pas pour créer les accès Google. Ajoute des tests.
```

**Prompt n°3 — Rituels quotidiens**

```text
Phase 2. Programme trois rituels (fuseau Africa/Abidjan) :
1) 7h00 : briefing du jour, toutes tâches et rendez-vous, triés par priorité.
2) Toutes les 2 heures de 9h à 17h : relance courte « Sur quoi travailles-tu ? » ;
   ma réponse met à jour les tâches.
3) 18h30 : rapport du soir, tâches non bouclées avec proposition de report.
Envoie-les par mail et par notification. Je dois pouvoir changer les heures.
```

**Prompt n°4 — Interface**

```text
Phase 3. Crée l'interface : une application web installable sur téléphone (PWA),
en français, aux couleurs du cabinet DC-KNOWING (noir et or).
Écrans : Aujourd'hui, Agenda par pôle, Discussion avec Donalde (texte et voix : je parle, elle transcrit,
agit et me répond à voix haute, en mode conversation mains libres),
Rapports. Elle doit bien s'afficher sur téléphone, tablette et ordinateur.
```

**Prompt n°5 — Mise en ligne**

```text
Phase 4. Prépare le déploiement sur un serveur VPS : recommande l'offre la plus
simple, guide-moi pas à pas, protège l'accès par mot de passe et HTTPS,
mets en place une sauvegarde quotidienne de la base.
```

**Prompt n°6 — Connecteur TaskFlow**

```text
Voici le dépôt de TaskFlow, l'outil de suivi des tâches du cabinet.
Lis son code et son schéma de base de données, puis écris un connecteur :
- lecture : tâches de chaque collaborateur (faites, en cours, en attente de
  ma validation, en retard) ;
- écriture : création de mes tâches.
Commence en lecture seule. Ajoute au rapport du soir une section
« Collaborateurs ». Liste ce que le développeur de TaskFlow doit autoriser.
```

**Prompt n°7 — WhatsApp**

```text
Branche l'agent sur l'API WhatsApp Business Cloud de Meta avec le numéro dédié.
Je dois pouvoir : lui écrire, lui transférer un message client pour obtenir une
proposition de réponse, lui envoyer un vocal (transcription puis action).
Il ne répond qu'à mon numéro. Pour les relances hors fenêtre de 24h,
crée les modèles de messages à faire approuver par Meta.
```

**Prompt n°8 — Base de connaissances et plume**

```text
Voici l'export de mes données Claude et mes modèles de courriers.
Extrais-en une base de connaissances : clients, dossiers, habitudes, style.
Rédige le prompt système de l'agent : registre financier et juridique,
vocabulaire SYSCOHADA et OHADA, phrases nettes, courtoisie professionnelle
ivoirienne. Il propose toujours avant d'envoyer à un tiers.
```

## 7. Sécurité, coûts, limites et planning

### Sécurité et confidentialité

- Donalde manipule des données de clients du cabinet : hébergement protégé (HTTPS, mot de passe, sauvegardes), accès réservé à toi.
- Clés d'accès (API Anthropic, Google, Meta, TaskFlow) jamais écrites dans le code : demande à Claude Code de les placer dans un fichier de secrets.
- Accès TaskFlow en lecture seule au départ ; l'écriture vient après une semaine de test.
- Fais vérifier la conformité avec la loi ivoirienne sur les données à caractère personnel (autorité : ARTCI) avant de traiter des messages clients sur WhatsApp.

### Coûts à prévoir

- **Construction** : couverte par ton abonnement Claude (Claude Code).
- **Fonctionnement** : la clé API Anthropic est facturée à l'usage, séparément de l'abonnement ; fixe un plafond mensuel dans la Console.
- **Serveur** : un VPS d'entrée de gamme suffit.
- **WhatsApp** : l'API Meta facture certains messages, notamment ceux que Donalde t'envoie hors fenêtre de 24h.

Vérifie les tarifs du moment sur les sites d'Anthropic, de Meta et de l'hébergeur avant de te lancer.

### Limites connues

- WhatsApp ne permet pas de lire un compte WhatsApp personnel classique. La solution est la coexistence décrite en section 12 : ton numéro passe sur l'application WhatsApp Business, et Donalde reçoit les mêmes messages.
- Donalde ne « voit » pas ce que tu fais en continu : elle te relance à heures fixes et se met à jour avec tes réponses.
- Les relances proactives au-delà de 24h sans échange passent par des modèles de messages approuvés par Meta.

### Planning indicatif

| Phase | Contenu | Durée estimée |
| --- | --- | --- |
| 0 | Comptes et calendriers | 1 jour |
| 1 | Architecture validée, socle et agenda | 1 semaine |
| 2 | Briefing, relances, rapport du soir | 1 semaine |
| 3 | Interface téléphone et web | 1 semaine |
| 4 | Mise en ligne et test réel | 1 semaine |
| 5 | TaskFlow, WhatsApp, base de connaissances (V2) | 2 à 3 semaines |

Durées estimées pour quelques heures de travail par semaine ; elles dépendent de ta disponibilité.

## 8. Intégration du plan de match « Réussir ma destinée »

Le fond du plan de match est bon. Il a échoué faute de suivi, ce que dit aussi Jim Rohn : un plan qu'on pose et reprend sans cesse n'a jamais le temps d'agir sur celui qui le porte. Donalde devient l'outil de suivi qui manquait.

### Ce que révèle ton fichier

| Constat | Preuve dans le fichier | Leçon de Jim Rohn |
| --- | --- | --- |
| Ce qui a marché : les habitudes à jour et heure fixes | Natation, basket, prière matinale, rencontre des responsables le lundi, évangélisation le samedi : tous « ok » | La répétition finit par devenir ce que tu es |
| Trop d'actions lancées d'un coup | 8 domaines et une soixantaine d'actions démarrées le 4 novembre 2024 | Un plan trop gros n'est pas ambitieux, il est fragile |
| Un seul débrief | Seul novembre 2024 est débriefé : d'après mon décompte, 19 actions atteintes, 10 partielles, 22 non démarrées sur 51 notées | Ajuster sur des faits, chaque semaine |
| Reports en chaîne | Comptable, salaire mensuel, véhicule et chauffeur : prévus en décembre 2024, reportés à novembre 2025 | Accumuler les « premières semaines » sans jamais atteindre la 50e |
| L'outil plus travaillé que le plan | Gantt, récap, débrief, 8 onglets par domaine, synchronisation Google Agenda en erreur (#REF!) | Travailler sur son enthousiasme pour le plan n'est pas travailler le plan |
| Les projets sans prochaine étape | Les projets (RH Flow, TaskFlow, AGEPE, épargne, terrains de Bonoua) restent « pas encore » ; les colonnes d'avancement sont à 0 % | Un objectif sans action datée reste un souhait |

### Ce que Donalde apporte

| Principe de Jim Rohn | Ce que fait Donalde |
| --- | --- |
| Ne pas mesurer trop tôt | Chaque jour, elle juge l'action faite ou non, jamais le résultat. Le résultat se lit au bilan du mois. |
| Ne pas briser la chaîne | Compteur de jours consécutifs pour chaque habitude. Alerte dès le premier jour manqué, avec une règle : ne jamais manquer deux fois de suite. |
| Faire la chose, pas ce qui l'entoure | Question du soir : « As-tu fait l'action qui produit le résultat, ou seulement de la préparation ? » |
| Une pièce à la fois | Au démarrage, une seule habitude ancre par domaine. Une nouvelle s'ajoute après 30 jours de chaîne tenue. |
| Tenir de petites promesses | Indicateur principal : ta parole tenue, soit les engagements tenus sur les engagements pris dans la semaine. |
| Plateau : changer la méthode, garder l'objectif | Elle prépare ta revue du samedi de 6h à 7h30 (déjà dans ton plan) : valeur ajoutée, contraintes, ajustements. Elle propose de changer le « comment », jamais d'abandonner un objectif sans données. |
| Organiser l'environnement | Rappel à 21h pour préparer le lendemain. Elle protège tes créneaux fixes (lecture biblique, sport, cours de 18h à 21h) contre les rendez-vous. |
| Choisir son entourage | Calendrier partagé avec ton épouse pour les engagements de couple et de famille. |

### Comment le plan entre dans Donalde

1. **Reprise du fichier** : Claude Code importe l'onglet Recap (domaine, objectif, action, périodicité, horaires) dans la base de Donalde. Fini la ressaisie.
2. **Domaines unifiés** : les huit domaines du plan fusionnent avec les pôles de Donalde. Professionnel devient Cabinet, Engagement chrétien devient Église, Éducation devient Études. S'y ajoutent Spirituel, Couple, Santé et Finances personnelles, plus Vie sociale : neuf domaines au total.
3. **Trois types de lignes** : une habitude (quotidienne ou hebdomadaire, avec un horaire) a son compteur de chaîne ; un projet est découpé en prochaine action datée ; une échéance (loyer, engagements financiers mensuels, épargne) déclenche un rappel.
4. **Démarrage léger** : le premier mois, tu choisis avec Donalde une habitude ancre par domaine. Le reste du plan attend son tour.
5. **Quatre rendez-vous fixes** : briefing du matin, bilan du soir, revue du samedi, puis débrief du mois en vert, orange ou rouge (comme ton onglet Débrief) suivi du plan du mois suivant.

Ton plan contient des informations personnelles (couple, santé, finances). Elles restent sur ton serveur et ne sont visibles que de toi.

### Prompt n°9 — Intégrer le plan de match

```text
Voici mon fichier « Plan de match » (Excel). Lis l'onglet Recap et importe
chaque ligne dans la base de Donalde : domaine, objectif, action, périodicité,
horaires, dates. Classe chaque ligne en habitude, projet ou échéance.
- Habitudes : compteur de jours consécutifs, alerte dès le premier jour manqué.
- Projets : demande-moi la prochaine action datée de chacun.
- Échéances : rappel 3 jours avant.
Ajoute : une question du soir « action réelle ou préparation ? », une revue
le samedi à 6h (valeur ajoutée, contraintes, ajustements), un débrief mensuel
vert/orange/rouge et un indicateur « parole tenue » (engagements tenus/pris).
Au départ, n'active qu'une habitude par domaine ; propose la suivante
après 30 jours de chaîne tenue.
```

## 9. Nouveau départ et aiguillage des tâches

Le plan de match date de novembre 2024 : on ne le recopie pas, on le trie. Décembre 2026 sert de mois de préparation pendant que Donalde se construit, et le nouveau plan démarre le lundi Jan 4, 2027.

### Mettre le plan à jour en cinq étapes

1. **Faire le bilan** : Donalde importe les lignes de 2024 et te demande, pour chacune, « fait, toujours voulu ou abandonné ? ». Dix minutes par domaine.
2. **Un objectif 2027 par domaine** : une phrase et un indicateur mesurable (par exemple « épargne : X FCFA par mois, versée le 5 »).
3. **Une habitude ancre par domaine** pour les 30 premiers jours, prise parmi celles qui ont déjà marché.
4. **Chaque projet reçoit sa prochaine action**, datée, avec un destinataire : c'est là qu'intervient l'aiguillage ci-dessous.
5. **Le rituel de suivi** est activé dès le premier jour : matin, soir, samedi, fin de mois.

### Tri des lignes de 2024

| Décision | Lignes concernées | Ce qu'en fait Donalde |
| --- | --- | --- |
| Garder | Natation, basket, prière matinale, rencontre des responsables le lundi, évangélisation le samedi | Habitudes avec compteur de chaîne dès le départ |
| Relancer en petit | Lecture biblique (passer à l'audio), livres sur la prière, prière de couple, étude biblique en famille | Une seule à la fois, ajoutée après 30 jours tenus |
| Réévaluer | Comptable du cabinet, salaire mensuel, véhicule, chauffeur, épargne mensuelle, terrains de Bonoua, assurance du personnel | Pour chacune : toujours d'actualité ? Si oui, prochaine action datée ; sinon, retirée |
| Mettre à jour | Études (licence 3 et master 1 de droit privé au lieu du plan de mémoire 2024), Église (projet CEDARS à Attoban), Cabinet (SellFlow et FNE, projet de formation des jeunes), Patrimoine (plan de richesse 2026-2035) | Remplacent les lignes de 2024 devenues sans objet |
| Clore | Dépôt des plans 2024, projet TPE, achat du réfrigérateur, mariage où tu étais témoin, action sociale de novembre 2024 | Archivées comme réussies |
| Vérifier | Projets logiciels de 2024 (RH Flow, ComptaFlow, GesComFlow, portail DC-Knowing) | Tu indiques leur état actuel ; TaskFlow est déjà en service |

### Règle d'aiguillage

Dès qu'une tâche est saisie, à la voix ou par écrit, Donalde la classe et l'envoie au bon endroit.

&#91;embedded content: aiguillage des tâches · 3 voies\]

**Tâche du cabinet** : Donalde la crée immédiatement dans TaskFlow (titre, client, échéance, priorité). Si un collaborateur doit la faire, elle propose la personne et tu valides d'un geste ; TaskFlow notifie le collaborateur et la tâche remonte dans le rapport du soir.

**Autre tâche avec un interlocuteur** :

1. **Identifier l'interlocuteur** dans tes contacts ; s'il n'y est pas, tu le saisis à la main et Donalde l'enregistre pour la suite.
2. **Choisir le canal** : WhatsApp, SMS, mail ou appel, selon tes habitudes avec cette personne.
3. **Rédiger** le message selon le contexte et la relation (pasteur, client, famille, administration), ou préparer les points à aborder pour un appel.
4. **Planifier** la date et l'heure d'envoi ou d'appel dans l'agenda.
5. **Exécuter avec toi** : à l'heure prévue, le mail part après ta validation ; le WhatsApp ou le SMS s'ouvre déjà rédigé et tu appuies sur Envoyer ; pour un appel, Donalde te rappelle avec un bouton Appeler et ses notes.
6. **Noter le résultat** : réponse reçue, relance à prévoir ou tâche close.

**Tâche personnelle sans interlocuteur** (lecture, sport, démarche seul) : elle va dans l'agenda ou parmi les habitudes.

### Limites à connaître

- **WhatsApp personnel** : sans la coexistence (section 12), Donalde ouvre la conversation avec le message prérempli et tu envoies. Avec la coexistence, elle envoie elle-même après ta validation.
- **Contacts du téléphone** : sur iPhone, une application web ne lit pas directement le répertoire. La solution fiable est de synchroniser tes contacts avec Google Contacts, que Donalde consulte. Sur Android, un sélecteur de contacts est possible en plus.
- **Mail** : envoi par Gmail, toujours après ta validation.

### Prompt n°10 — Aiguillage et nouveau départ

```text
Ajoute un module d'aiguillage. Pour chaque tâche saisie (voix ou texte) :
1) Si elle concerne le cabinet : crée-la tout de suite dans TaskFlow
   (titre, client, échéance, priorité) ; si un collaborateur doit la faire,
   propose-le et assigne-le après ma validation.
2) Sinon, s'il y a un interlocuteur : cherche-le dans Google Contacts, sinon
   demande-moi ses coordonnées et enregistre-les. Propose le canal
   (WhatsApp, SMS, mail, appel), rédige le message selon le contexte ou les
   points d'appel, et planifie l'envoi. À l'heure prévue : mail via Gmail
   après validation, WhatsApp et SMS par lien prérempli, appel par rappel
   avec bouton Appeler. Note ensuite le résultat.
3) Sinon : agenda ou habitude.
Ajoute aussi un assistant de nouveau départ : il reprend les lignes de mon
plan de match 2024 et me demande pour chacune « fait, toujours voulu ou
abandonné ? », puis un objectif 2027 et une habitude ancre par domaine.
```

## 10. Gestion financière

Donalde tient quatre trésoreries, deux budgets et leurs financements, avec une vue par jour, par mois et par an. La règle de base : le cabinet et le perso restent séparés, et tout passage de l'un à l'autre est tracé.

### Trésoreries suivies

| Compte | Périmètre | Ce que Donalde affiche |
| --- | --- | --- |
| Caisse cabinet | Cabinet | Solde d'ouverture, encaissements, décaissements, solde de clôture |
| Banque BOA | Cabinet | Idem, plus le rapprochement avec le relevé |
| Caisse perso | Personnel | Idem |
| Banque perso | Personnel | Idem, plus le rapprochement avec le relevé |

Chaque vue (jour, mois, an) montre les quatre comptes, un total cabinet et un total perso.

Chaque mouvement enregistré porte : la date, le compte, le sens (encaissement ou décaissement), le montant en FCFA, le poste budgétaire, le tiers, la pièce justificative et sa nature (opération, financement interne ou financement externe).

### Budget du cabinet

Le budget est mensuel ; le solde prévisionnel se lit au mois et en cumulé sur l'année. Postes proposés, à ajuster :

| Postes d'encaissements | Postes de décaissements |
| --- | --- |
| Honoraires de tenue comptable | Salaires et charges sociales (CNPS) |
| Missions fiscales et sociales | Loyer du local |
| Créations d'entreprise | Électricité, eau, internet, téléphone |
| États financiers et visas refacturés | Honoraires de visa de l'Expert |
| Formations | Transport et carburant |
| Autres produits | Fournitures et logiciels |
|  | Impôts et taxes |
|  | Remboursement d'emprunt |
|  | Investissements |

**Solde prévisionnel = solde de début + encaissements prévus − décaissements prévus.** Les transferts internes et les financements ne sont pas des postes budgétaires : ils sont suivis à part, pour ne pas gonfler les recettes ni les dépenses.

### Budget familial

Le budget familial se nourrit de l'agenda et du plan de match : un événement ou un projet qui coûte de l'argent crée sa ligne de budget.

| Poste | Lien avec les activités et projets |
| --- | --- |
| Loyer | Échéance récurrente, rappel avant le 5 |
| Scolarité des enfants | Calendrier scolaire (inscriptions, trimestres, fournitures) |
| Marché et alimentation | Marché du mois |
| Transport | Véhicule et déplacements |
| Santé | Rendez-vous et bilans |
| Église | Engagements financiers mensuels |
| Sorties et cadeaux | Sorties en famille, anniversaires, sorties en couple |
| Épargne | Objectif mensuel du plan de match |
| Projets | Terrains de Bonoua, véhicule, autres projets du plan de richesse |
| Études | Frais de scolarité de la licence et du master, livres |

### Financement des trésoreries

&#91;embedded content: flux de financement · 4 comptes, 2 périmètres\]

| Type | Cabinet | Perso | Traitement comptable indicatif (SYSCOHADA) |
| --- | --- | --- | --- |
| Financement interne | Transfert caisse cabinet ↔ banque BOA | Transfert caisse perso ↔ banque perso | Virements de fonds (585) : neutre sur la trésorerie totale |
| Financement externe | Apport de l'associé, emprunt | Tirage sur le cabinet (caisse ou banque), emprunt | Apport : capital ou compte courant d'associé (455) ; emprunt (162) ; tirage : compte courant d'associé (455) en société, ou compte de l'exploitant (104) en entreprise individuelle |

Les numéros de comptes sont à confirmer selon la forme juridique du cabinet.

Quand un solde prévisionnel passe sous un seuil que tu fixes, Donalde propose un financement dans cet ordre :

1. **Financement interne** : transfert entre caisse et banque du même périmètre.
2. **Financement externe** : pour le cabinet, apport ou emprunt ; pour le perso, tirage sur le cabinet, puis emprunt.

Chaque tirage sur le cabinet passe par ta validation. Donalde affiche le cumul des tirages de l'année et t'alerte avant un plafond que tu fixes, pour que la trésorerie du cabinet ne finance pas le perso sans limite.

### Exécution du budget et analyse des écarts

Chaque mois, et en cumulé sur l'année, Donalde compare le prévu et le réalisé par poste.

| Écart sur un poste | Signal | Ce que fait Donalde |
| --- | --- | --- |
| 5 % ou moins | Vert | Rien à signaler |
| De 5 % à 15 % | Orange | Te demande la cause au bilan du mois |
| Plus de 15 % | Rouge | Te demande la cause et propose d'ajuster le budget ou l'action |

Un écart défavorable est un encaissement inférieur ou un décaissement supérieur au prévu. Les seuils sont modifiables.

### Saisie et rituels

- **Saisie à la voix** : « J'ai payé 25 000 de carburant en caisse » ; Donalde propose le compte, le poste et la nature, et tu valides.
- **Relevé BOA** : import du relevé (Excel ou CSV) et rapprochement automatique avec les mouvements saisis. La photo des reçus vient en version 2.
- **Chaque soir** : soldes du jour ; comptage de la caisse comparé au solde théorique.
- **Chaque samedi** : prévision de trésorerie sur quatre semaines, avec les besoins de financement.
- **Chaque fin de mois** : exécution des deux budgets, écarts et rapprochements bancaires.

### Prompt n°11 — Module finances

```text
Ajoute un module Finances, montants en FCFA, vues jour, mois et an.
1) Quatre comptes : caisse cabinet, banque BOA (cabinet), caisse perso,
   banque perso. Pour chacun : solde d'ouverture, encaissements,
   décaissements, solde de clôture ; totaux cabinet et perso.
2) Mouvement : date, compte, sens, montant, poste, tiers, pièce, nature
   (opération, financement interne, financement externe).
3) Budgets mensuels cabinet et famille par poste, solde prévisionnel au
   mois et en cumulé. Les événements et projets qui ont un coût créent
   une ligne de budget familial.
4) Financements : transferts internes (double mouvement, hors budget),
   apports, emprunts, tirages du perso sur le cabinet avec cumul annuel,
   plafond et validation obligatoire.
5) Alerte quand un solde prévisionnel passe sous le seuil, avec une
   proposition : interne d'abord, externe ensuite.
6) Exécution du budget : prévu, réalisé, écart en FCFA et en %, signal
   vert (≤ 5 %), orange (5 à 15 %), rouge (> 15 %).
7) Saisie à la voix, import du relevé BOA et rapprochement bancaire.
```

## 11. Pièces jointes et documents

Toutes les pièces, reçues, à joindre ou à envoyer, sont rangées dans une seule bibliothèque : ton Google Drive, dans un dossier Donalde. Le serveur de Donalde ne garde que la fiche de chaque pièce (nom, date, domaine, tiers, lien vers la tâche ou le mouvement) et son texte, pour la recherche.

&#91;embedded content: circuit des pièces · 4 sources, 1 bibliothèque\]

### Où elles sont rangées

| Dossier du Drive | Ce qu'on y trouve | Relié à |
| --- | --- | --- |
| Cabinet / Clients / nom du client / année | Relevés, factures, états financiers, DSF, courriers | La tâche TaskFlow du client |
| Cabinet / Interne | Contrats du personnel, assurance, bail, factures fournisseurs | La tâche ou le mouvement de trésorerie |
| Finances / Pièces justificatives / année / mois | Reçus de caisse, factures payées, relevés BOA et perso | Le mouvement de trésorerie |
| Famille | Scolarité, quittances de loyer, factures de la maison | L'échéance ou le poste du budget familial |
| Église | Courriers, brochures, rapports de responsable | L'événement de l'agenda |
| Études | Cours, mémoire, rapports, sujets d'examen | La tâche d'étude |

Chaque fichier est renommé selon une seule règle : **date\_domaine\_tiers\_objet** (par exemple 2026-11-30\_Cabinet\_ClientB\_Releves-octobre.pdf).

Si TaskFlow a déjà son propre espace de fichiers pour les dossiers clients, les pièces clients y restent, et Donalde y range les nouvelles pour ne pas créer deux classements. À vérifier avec l'équipe.

### Pièces reçues

| D'où | Ce que fait Donalde |
| --- | --- |
| Mail (Gmail) | Repère les pièces jointes, propose le dossier et le nom, les range après ta validation |
| WhatsApp | Tu transfères la pièce au numéro de Donalde (version 2) ; elle la range |
| Photo ou scan | Depuis l'application : un reçu devient la pièce justificative du mouvement de caisse |
| Fichier du téléphone ou de l'ordinateur | Bouton Ajouter dans l'application |

### Pièces à joindre

Quand une tâche demande un document, Donalde le cherche dans la bibliothèque et te le propose. S'il manque, elle crée une relance : une tâche TaskFlow si c'est au cabinet, ou un message au tiers qui doit le fournir.

Tu peux aussi le demander à la voix : « Retrouve la DSF 2025 du client B ». Elle te donne le fichier et sa fiche.

### Pièces à envoyer

| Canal | Comment la pièce part |
| --- | --- |
| Mail | Jointe au mail Gmail, envoyé après ta validation |
| WhatsApp personnel | Le bouton Partager du téléphone ouvre WhatsApp avec le fichier ; tu choisis le contact et tu envoies |
| WhatsApp Business (version 2) | Envoyée directement depuis le numéro de Donalde, après ta validation |
| Fichier lourd | Lien de partage Drive en lecture seule, avec date d'expiration si besoin |

Chaque envoi est noté sur la fiche de la pièce : à qui, quand, par quel canal.

### Règles de prudence

- Les documents des clients partent par le WhatsApp relié à Donalde (section 12) ou par mail, pour que chaque envoi soit tracé.
- Les liens de partage sont en lecture seule par défaut.
- Drive garde l'historique des versions ; Donalde ne supprime jamais une pièce, elle l'archive.

### Prompt n°12 — Pièces jointes

```text
Ajoute un module Documents qui utilise Google Drive comme seule bibliothèque,
dans un dossier « Donalde » (Cabinet/Clients/<client>/<année>, Cabinet/Interne,
Finances/Pièces justificatives/<année>/<mois>, Famille, Église, Études).
- Entrées : pièces jointes Gmail, fichiers transférés sur WhatsApp, photo,
  import. Propose dossier et nom (date_domaine_tiers_objet), range après
  validation, relie la pièce à sa tâche TaskFlow, son mouvement ou son événement.
- Index : fiche par pièce et texte extrait, recherche en langage naturel.
- Sorties : pièce jointe Gmail, partage du téléphone (Web Share) vers
  WhatsApp, lien Drive en lecture seule. Journal des envois.
- Pièce manquante : relance automatique (TaskFlow ou message au tiers).
- Jamais de suppression, seulement l'archivage.
Vérifie d'abord si TaskFlow stocke déjà les fichiers clients et utilise
son espace pour ceux-là.
```

## 12. WhatsApp avec les clients : Donalde reçoit les mêmes messages

La redirection que tu souhaites existe officiellement chez Meta sous le nom de **coexistence** : ton numéro reste dans l'application sur ton téléphone, et une copie de chaque message arrive à Donalde par l'API WhatsApp Cloud. Tu continues d'écrire normalement ; Donalde lit, propose des réponses et range les pièces.

### Ce qu'il faut faire

1. **Passer ton numéro sur l'application WhatsApp Business** (gratuite). WhatsApp permet de basculer un compte personnel vers Business sur le même téléphone en gardant les discussions ; fais une sauvegarde avant.
2. **Attendre au moins 7 jours d'activité** sur WhatsApp Business (30 recommandés) avant de relier le numéro.
3. **Relier le numéro à Donalde** par l'inscription Meta (compte Meta Business), avec la synchronisation de l'historique activée : jusqu'à 6 mois de discussions individuelles sont repris.
4. **Marquer tes contacts clients** : Donalde ne traite que les conversations des contacts marqués « client ». Les échanges avec la famille et les amis sont ignorés.

### Ce que fait Donalde

- Pour chaque message client reçu, elle t'envoie une proposition de réponse dans l'application. Tu valides, tu modifies ou tu réponds toi-même depuis WhatsApp.
- Chaque pièce reçue ou envoyée est rangée dans le dossier du client sur le Drive du cabinet, avec sa fiche.
- Une demande du client devient une tâche TaskFlow si elle concerne le cabinet.

### Limites

- Les groupes ne sont pas transmis, seulement les discussions individuelles.
- Les messages éphémères, à vue unique et la position en direct ne sont pas pris en charge ; les listes de diffusion passent en lecture seule.
- Les messages tapés depuis WhatsApp pour Windows n'arrivent pas à Donalde : réponds depuis le téléphone ou WhatsApp Web.
- Ouvre l'application au moins une fois tous les 13 jours et ne la désinstalle pas, sinon le lien est coupé.
- Tes messages envoyés depuis l'application restent gratuits ; ceux que Donalde envoie par l'API sont facturés par Meta selon les cas.
- La disponibilité de la coexistence en Côte d'Ivoire est à confirmer au moment de l'inscription.
- Les outils non officiels qui « clonent » WhatsApp sont à écarter : ils enfreignent les conditions de WhatsApp et exposent ton numéro à un blocage.

Sources : [360dialog, WhatsApp Coexistence](https://docs.360dialog.com/docs/hub/embedded-signup/whatsapp-coexistence) ; [Zernio, WhatsApp coexistence](https://zernio.com/blog/whatsapp-coexistence).

## 13. Stockage et remise en ordre des archives

### Deux Drive, deux rôles

| Drive | Rôle | Contenu |
| --- | --- | --- |
| dcknowing@gmail.com | Cabinet | Dossiers clients, gestion interne, finances du cabinet, modèles et procédures, projets du cabinet |
| constant.keyman@gmail.com | Personnel | Famille, Église, Études, finances perso, plan de match et patrimoine, papiers personnels |

Donalde est reliée aux deux comptes. Le domaine d'une pièce décide du Drive : un document du cabinet ne va jamais dans le Drive perso, et l'inverse.

### Arborescence proposée

**Drive du cabinet**

- 01\_Clients / nom du client / année / Comptabilité, Fiscal, Social, Juridique, États financiers, Correspondance
- 02\_Cabinet interne / RH, Locaux, Assurances, Fournisseurs
- 03\_Finances cabinet / Caisse, BOA, Budget / année
- 04\_Modèles et procédures
- 05\_Projets (formation des jeunes, SellFlow, TaskFlow…)
- 99\_Archives : dossiers clos ; les pièces comptables se gardent 10 ans (Acte uniforme OHADA relatif au droit comptable)

**Drive perso**

- 01\_Famille, 02\_Église, 03\_Études, 04\_Finances perso, 05\_Plan de match et patrimoine, 06\_Administratif perso, 99\_Archives

Chaque Drive a aussi un dossier **00\_A\_CLASSER** : c'est la seule boîte d'entrée.

### Le dossier Téléchargements de l'ordinateur

1. Installer Google Drive pour ordinateur avec le compte perso.
2. Régler le navigateur pour enregistrer les téléchargements dans 00\_A\_CLASSER du Drive perso, et non plus dans Téléchargements.
3. Chaque soir, Donalde passe dans 00\_A\_CLASSER, propose un dossier et un nom pour chaque fichier, et range après ta validation ; les pièces du cabinet partent vers le Drive du cabinet.
4. Objectif : 00\_A\_CLASSER vide chaque soir.

### Remettre l'existant en ordre sans tout mélanger

Pour ne pas refaire le mélange du premier rangement, rien ne bouge sans plan validé ni possibilité de retour arrière. Chaque étape attend ton accord :

1. **Inventaire en lecture seule** : liste de tous les fichiers (nom, taille, date, emplacement actuel, doublons probables) dans un tableau. Rien ne bouge.
2. **Plan de classement** : pour chaque fichier, le dossier cible proposé. Tu relis et tu corriges.
3. **Test sur un petit lot** (une cinquantaine de fichiers) ; tu vérifies le résultat.
4. **Déplacement par lots**, jamais de suppression. Les doublons vont dans un dossier « \_doublons à vérifier ».
5. **Journal de chaque déplacement** (ancien chemin, nouveau chemin) pour pouvoir tout annuler.
6. **Ordre de passage** : Drive du cabinet, puis Téléchargements, puis Drive perso.

### Prompt n°13 — Archives

```text
Relie Donalde à deux comptes Google : dcknowing@gmail.com (cabinet) et
constant.keyman@gmail.com (perso). Crée l'arborescence de la section 13 et
un dossier 00_A_CLASSER dans chaque Drive.
Module « Remise en ordre », étape par étape, avec ma validation à chaque fois :
1) inventaire en lecture seule vers un tableau (nom, taille, date, chemin,
   doublons probables par empreinte) ;
2) plan de classement fichier par fichier ;
3) test sur 50 fichiers ;
4) déplacements par lots, jamais de suppression, doublons à part ;
5) journal des déplacements et bouton Annuler le lot.
Ensuite, passage quotidien dans 00_A_CLASSER avec proposition de classement.
```

## 14. Communications du cabinet et alertes sur les clients

Objectif : qu'aucune difficulté d'un client ne reste cachée. Tous les échanges avec les clients passent par des canaux du cabinet que Donalde lit, et toute alerte arrive directement chez toi, sans passer par le filtre du collaborateur.

### 1. Des canaux qui appartiennent au cabinet

| Canal | Organisation proposée |
| --- | --- |
| Numéro WhatsApp du cabinet | Relié à Donalde (coexistence ou API WhatsApp Cloud). Une boîte de réception partagée : chaque collaborateur répond depuis l'application, chaque conversation a un responsable, tout est visible par toi |
| Mails des collaborateurs | Chacun garde son adresse sur l'un des deux noms de domaine du cabinet, hébergés chez LWS. Une copie automatique des mails entrants et sortants de chaque adresse part vers la boîte de Donalde, réglée une seule fois par adresse (section 18) |
| WhatsApp et mails personnels des collaborateurs | Interdits pour les échanges avec les clients. Si un client écrit sur un numéro personnel, le collaborateur transfère le message au numéro du cabinet dans la journée |

Donalde ne peut pas lire les outils personnels des collaborateurs, et ne doit pas le faire. C'est la règle des canaux du cabinet qui ferme cette porte.

### 2. Un fil unique par client

Chaque client a un fil chronologique : mails, messages WhatsApp du cabinet, tâches TaskFlow, pièces reçues ou envoyées, échéances fiscales et sociales. Tu vois en un écran où en est la relation, qui l'a gérée et ce qui a été dit.

### 3. Détection des signaux d'alerte

Donalde lit les messages, les pièces reçues et TaskFlow, et t'alerte immédiatement dès qu'un signal apparaît :

| Signal | Exemples détectés | Alerte |
| --- | --- | --- |
| Administration fiscale | Avis de vérification, notification de redressement, mise en demeure, avis de mise en recouvrement, avis à tiers détenteur, pénalités, relance de la DGI | Rouge, immédiate |
| Administration sociale | Mise en demeure ou contrôle CNPS, pénalités de retard | Rouge, immédiate |
| Échéance manquée | Déclaration non déposée à la date prévue dans TaskFlow | Rouge |
| Insatisfaction du client | « pas satisfait », « résilier », « changer de cabinet », ton qui se durcit, relances répétées sans réponse | Orange ou rouge |
| Silence anormal | Aucun échange avec un client actif depuis plus de 30 jours, ou message client sans réponse depuis 48 heures | Orange |
| Honoraires | Facture impayée au-delà de l'échéance | Orange |

Chaque alerte indique le client, le collaborateur responsable, l'extrait du message ou de la pièce, et propose une action : appeler le client, convoquer le collaborateur, préparer une réponse à l'administration.

### 4. Obligation de déclaration et tableau de santé des clients

- Tout collaborateur déclare une difficulté client dans TaskFlow (type « incident client ») sous 24 heures.
- Si Donalde détecte un signal sans incident déclaré, elle te le signale comme **difficulté non déclarée**.
- Un tableau donne pour chaque client un état vert, orange ou rouge : risque fiscal, risque social, délais, satisfaction, paiement.
- Chaque lundi, Donalde prépare la revue du portefeuille : clients en orange ou rouge, et ce qui a changé depuis la semaine passée.

### 5. Cadre à poser avec l'équipe

- **Charte informatique et de communication** annexée au règlement intérieur : canaux autorisés, interdiction des outils personnels avec les clients, obligation de déclarer les incidents, information que les échanges professionnels sont lus par un outil d'assistance.
- **Information écrite des collaborateurs** avant la mise en service, et clause dans les contrats de travail.
- **Protection des données** : la loi ivoirienne n° 2013-450 encadre ce traitement ; formalité auprès de l'ARTCI à vérifier. Seuls les échanges professionnels sont lus, jamais la vie privée des collaborateurs.

Ce cadre est à faire valider par un juriste en droit du travail avant d'être appliqué.

### Prompt n°14 — Communications et alertes

```text
Ajoute un module Communications cabinet :
1) Boîte partagée pour le numéro WhatsApp du cabinet (API Cloud) : chaque
   conversation a un responsable, je vois tout.
2) Lecture des mails professionnels des collaborateurs (copie LWS des
   deux domaines du cabinet, lue en IMAP).
3) Fil chronologique par client : mails, WhatsApp, tâches TaskFlow, pièces.
4) Détection de signaux : courriers DGI et CNPS (vérification, redressement,
   mise en demeure, AMR, ATD, pénalités), échéances manquées, insatisfaction
   ou volonté de résilier, silence > 30 jours, message sans réponse > 48 h,
   honoraires impayés. Alerte directe au dirigeant avec extrait et action.
5) Type « incident client » obligatoire dans TaskFlow sous 24 h ; signal sans
   incident déclaré = alerte « difficulté non déclarée ».
6) Tableau de santé des clients (vert/orange/rouge) et revue du lundi.
```

## 15. Veille réglementaire et informationnelle

Donalde surveille chaque jour les administrations qui touchent tes clients, transforme chaque nouveauté en échéance, en tâche et en message client, et te remet un bulletin chaque lundi. L'annonce du FDFP sur la prorogation au 10 décembre 2026 est le cas type.

### Sources surveillées

| Organisme | Ce que Donalde surveille | Sources |
| --- | --- | --- |
| DGI | Communiqués, annexe fiscale, notes de service, calendrier fiscal, FNE, e-Impôts | Site de la DGI, [portail e-Impôts](https://www.e-impots.gouv.ci), pages officielles sur les réseaux sociaux |
| CNPS | Taux, plafonds, échéances de déclaration et de paiement, e-CNPS | Site de la CNPS, réseaux officiels |
| FDFP | Plans de formation, taxes FDFP, échéances, FDFP Connect | [fdfp.ci](https://www.fdfp.ci), page Facebook FDFP Côte d'Ivoire Officiel |
| Inspection du travail | Textes du travail, SMIG, conventions collectives, démarches employeur | Ministère de l'Emploi et de la Protection sociale, [servicepublic.gouv.ci](https://www.servicepublic.gouv.ci) |
| CMU (CNAM) | Cotisations employeur et salariés, enrôlement, échéances | Site de la CNAM, servicepublic.gouv.ci |
| OHADA | Actes uniformes, SYSCOHADA, jurisprudence CCJA | Site de l'OHADA |
| Douane | Tarifs, procédures, notes aux opérateurs | Page des [Douanes sur finances.gouv.ci](https://finances.gouv.ci/les-directions-et-services/direction-generale-des-douanes) et site des Douanes |
| Suggestions | Journal officiel, publications du Gouvernement ([gouv.ci](https://www.gouv.ci)), CNCGA, Ordre des experts-comptables | À valider |

Les adresses exactes de chaque site et page officielle sont à confirmer au moment de la mise en place.

### Comment Donalde collecte

- **Sites officiels** : lecture quotidienne des pages « actualités » et « communiqués », détection des nouveaux documents.
- **Presse économique** : recherche quotidienne sur le web des annonces citant ces organismes, pour repérer ce qui n'est pas encore en ligne sur leur site.
- **Réseaux sociaux** : Facebook et LinkedIn n'ouvrent pas la lecture des pages publiques aux outils automatiques de façon fiable. Le complément est simple : tu transfères à Donalde une affiche ou une publication, comme celle du FDFP. Elle lit l'image et traite l'information.
- **Lettres d'information et alertes mail** des organismes : abonnement de l'adresse du cabinet, lues par Donalde.

### Ce que Donalde fait d'une nouveauté

1. **Une fiche de veille** : résumé en trois lignes, date d'effet, échéance, source et lien, document original rangé dans le Drive du cabinet (04\_Modèles et procédures / Veille / année).
2. **Les clients concernés** : elle croise la nouveauté avec la fiche de chaque client (régime d'imposition, secteur, effectif, assujettissement FDFP, CNPS, CMU, activité d'import-export).
3. **L'échéance dans l'agenda** du cabinet, avec rappels à J-7, J-3 et la veille.
4. **Les tâches dans TaskFlow** pour chaque client concerné, assignées au collaborateur responsable.
5. **Le message aux clients**, rédigé et prêt à partir depuis le numéro du cabinet après ta validation.
6. **Le suivi** : un dossier non traité à J-2 passe au rouge et t'est signalé directement.

### Rythme

- **Alerte immédiate** pour toute échéance à moins de 15 jours ou tout changement de taux.
- **Bulletin de veille chaque lundi** : nouveautés de la semaine par organisme, clients concernés, actions en cours. Il peut aussi devenir un contenu pour les clients ou les réseaux du cabinet.

### Prérequis : la fiche client

Pour cibler les bons clients, chaque client doit avoir dans TaskFlow ou dans Donalde : régime d'imposition, secteur, effectif salarié, assujettissements (FDFP, CNPS, CMU), import-export oui ou non, et le collaborateur responsable.

### Prompt n°15 — Veille

```text
Ajoute un module Veille :
1) Liste de sources configurable (DGI, e-Impôts, CNPS, FDFP, ministère de
   l'Emploi, CNAM/CMU, OHADA, Douanes, Journal officiel) : lecture quotidienne
   des pages actualités et communiqués, détection des nouveaux documents.
2) Recherche web quotidienne des annonces citant ces organismes.
3) Lecture des images et publications que je transfère (affiches, captures).
4) Pour chaque nouveauté : fiche (résumé, date d'effet, échéance, source),
   rangement dans le Drive du cabinet, croisement avec les fiches clients,
   échéance dans l'agenda, tâches TaskFlow par client, brouillon de message
   client, alerte rouge à J-2 si non traité.
5) Alerte immédiate si échéance < 15 jours ; bulletin chaque lundi.
```

## 16. Mettre à jour routines, projets et objectifs

Tu mets à jour de deux façons : à tout moment, en parlant à Donalde, et lors de rendez-vous fixes où elle te pose les bonnes questions. Chaque changement est noté avec sa raison, pour distinguer un ajustement d'un abandon.

### Trois éléments, trois cycles de vie

| Élément | Ce qu'il contient | États possibles |
| --- | --- | --- |
| Objectif | Domaine, phrase, indicateur mesurable, échéance | En cours, atteint, révisé, abandonné |
| Projet | Objectif rattaché, prochaine action datée, responsable, budget | Idée, actif, en pause, terminé, abandonné |
| Routine | Domaine, fréquence, créneau horaire, chaîne de jours | En test (30 jours), ancrée, suspendue, arrêtée |

### À tout moment, à la voix ou par écrit

- « Ajoute une routine : natation le mardi de 16h à 18h. »
- « Décale la clôture des terrains de Bonoua à mars. »
- « Mets le projet RH Flow en pause. »
- « La lecture biblique passe de 3h30 à 4h. »

Donalde reformule le changement, demande ta confirmation, puis met à jour d'un coup l'agenda (créneaux protégés), les tâches TaskFlow et la ligne de budget concernées.

### Les rendez-vous de mise à jour

| Quand | Durée | Ce que Donalde te demande |
| --- | --- | --- |
| Chaque soir | 2 minutes | Cocher ce qui est fait, choisir une date pour ce qui est reporté |
| Chaque samedi, 6h | 30 à 90 minutes | Prochaine action de chaque projet actif, état des chaînes, ajustements de méthode |
| Dernier samedi du mois | 1 heure | Débrief vert, orange, rouge ; pour chaque élément en rouge : garder, ajuster ou arrêter ; activer une nouvelle routine si une autre a tenu 30 jours |
| Chaque trimestre | 2 heures | Objectifs : toujours les bons ? Projets à lancer ou à fermer, équilibre entre les domaines |
| Décembre | Une demi-journée | Bilan de l'année et nouveau plan de match |

### Règles qui évitent de retomber dans les travers de 2024

- **Changer de méthode, pas d'objectif** : quand tu modifies un objectif, Donalde demande s'il s'agit de la méthode ou du but, et sur quels faits tu t'appuies. Un abandon sans données est signalé au bilan du mois.
- **Peu de choses en même temps** : au plus trois projets actifs par domaine, et une seule routine en test à la fois. Les créneaux ne se chevauchent jamais et le planning garde au moins 6 heures de sommeil : le plan 2024 superposait des activités entre 12h et 14h et autour de 8h, et laissait des nuits trop courtes. Un nouveau projet attend en « idée » qu'une place se libère.
- **Pas de projet sans prochaine action** : un projet actif sans action datée passe en orange.
- **Tout est historisé** : chaque changement garde la date, l'ancienne valeur, la nouvelle et la raison. Tu peux revoir l'évolution d'un objectif sur l'année.

### Prompt n°16 — Mises à jour

```text
Ajoute la gestion des objectifs, projets et routines :
1) Modèle de données : objectif (domaine, indicateur, échéance, état), projet
   (objectif, prochaine action datée, responsable, budget, état), routine
   (domaine, fréquence, créneau, chaîne, état).
2) Modification à la voix ou par écrit, avec reformulation et confirmation,
   puis mise à jour de l'agenda, de TaskFlow et du budget.
3) Journal des changements : date, ancienne valeur, nouvelle, raison.
4) Rituels guidés : soir, samedi, fin de mois, trimestre, décembre.
5) Règles : 3 projets actifs max par domaine, 1 routine en test à la fois,
   projet actif sans prochaine action = orange, abandon d'objectif sans
   justification = signalé au bilan mensuel.
```

## 17. Personnel du cabinet : présences, salaires, demandes

Donalde fait le point sur l'équipe à partir de GP Flow et de RH Flow, les outils développés par le cabinet. Elle informe, alerte et prépare les réponses ; toute décision RH reste la tienne.

### Données lues

| Thème | Ce que Donalde lit | Source |
| --- | --- | --- |
| Présences | Pointages, retards, absences justifiées ou non, congés posés et soldes, permissions | RH Flow |
| Salaires | Bulletins du mois, éléments variables (heures, primes, retenues, avances), masse salariale, charges CNPS, ITS et FDFP, date de paiement | GP Flow (Donalde lui transmet les éléments variables avant la paie) |
| Demandes des employés | Congés, permissions, avances sur salaire, attestations et certificats, réclamations | RH Flow |
| Dossier du personnel | Contrats, fin de CDD, fin de période d'essai, évaluations | RH Flow |

GP Flow gère la paie ; RH Flow gère les présences, les congés, les dossiers du personnel et les demandes. Après chaque paie validée, les écritures partent dans ComptaFlow et le coût horaire de chaque collaborateur est mis à jour dans TaskFlow (section 20).

### Le point RH dans les rendez-vous de Donalde

| Quand | Ce que Donalde présente |
| --- | --- |
| Briefing du matin | Absents et retards du jour, demandes en attente de ta réponse |
| Bilan du soir | Demandes traitées ou non, absences non justifiées |
| Revue du samedi | Taux de présence de la semaine, retards répétés, charge de travail comparée aux présences (TaskFlow) |
| Avant la paie (5 jours avant) | Éléments variables à valider, contrôle des bulletins par rapport aux présences et aux absences, montant total à décaisser sur la banque BOA |
| Fin de mois | Masse salariale réalisée face au budget du cabinet, échéances des déclarations CNPS et ITS |

### Alertes

| Situation | Alerte |
| --- | --- |
| Absence non justifiée de plus d'une journée | Rouge |
| Demande d'un employé sans réponse depuis plus de 48 heures | Orange |
| Écart entre un bulletin et les présences du mois | Rouge, avant validation de la paie |
| Masse salariale au-dessus du budget de plus de 5 % | Orange (au-delà de 15 % : rouge) |
| Fin de CDD ou de période d'essai dans les 30 jours | Orange, avec la décision à prendre |
| Solde de congés négatif ou congés non pris en fin d'année | Orange |

### Rappels de pointage et motifs d'absence

- Pas de pointage 15 minutes après l'heure prévue : Donalde demande au collaborateur s'il s'agit d'un oubli, d'un retard ou d'une absence.
- Retard : elle demande le motif et l'enregistre dans RH Flow.
- Absence : elle demande le motif et un justificatif sous 48 heures ; sans justificatif, l'absence passe en « non justifiée ».
- Sortie non pointée : rappel en fin de journée.
- Retards ou oublis répétés (par exemple 3 dans le mois) : signalés avec l'historique.
- Chaque matin, tu reçois chaque absence avec son motif et l'état du justificatif (reçu, attendu, non fourni). Les motifs ne sont visibles que de toi ; pour une maladie, Donalde note seulement « maladie » et la réception du certificat.
- Les rappels passent par la bulle TaskFlow ou WhatsApp, sur un ton courtois. Toute sanction relève de toi.

### Les demandes des employés

1. L'employé fait sa demande dans la bulle Donalde de TaskFlow ; elle est enregistrée dans RH Flow. Délai de réponse proposé : 48 heures ouvrées.
2. Donalde la résume, vérifie le solde de congés, la charge de travail de l'équipe à ces dates et les règles du cabinet, puis te propose une réponse.
3. Tu valides, modifies ou refuses ; la réponse part depuis RH Flow.
4. Une attestation ou un certificat de travail est préparé au modèle du cabinet et rangé dans le Drive du cabinet (02\_Cabinet interne / RH).

### Liens avec les autres modules

- **Finances** : les salaires et les charges sociales alimentent le poste « Salaires et CNPS » du budget du cabinet et le décaissement prévu sur la banque BOA.
- **Communications** : une difficulté avec un employé suit la même obligation de déclaration que les incidents clients.
- **Veille** : un changement de SMIG, de taux CNPS ou de barème ITS déclenche une alerte sur la paie.

### Confidentialité

Les salaires et les dossiers du personnel ne sont visibles que de toi. Les collaborateurs sont informés par écrit que leurs données de présence et de paie sont traitées par Donalde, dans le cadre de la charte (section 14) et de la loi n° 2013-450.

### Connexion à GP Flow et RH Flow

Comme pour TaskFlow, ces outils ont été développés par le cabinet : Claude Code peut lire leur code et écrire le connecteur, d'abord en lecture seule. Il te faut l'accès à leurs dépôts et la validation d'un développeur de l'équipe.

### Prompt n°17 — Personnel

```text
Voici les dépôts de GP Flow et de RH Flow, outils RH et paie du cabinet.
Lis leur code et leurs schémas de données, puis écris un connecteur en
lecture seule pour : présences (pointages, retards, absences, congés et
soldes), salaires (bulletins, éléments variables, masse salariale, charges
CNPS, ITS, FDFP), demandes des employés, contrats (fin de CDD, période
d'essai). Ajoute :
1) le point RH au briefing, au bilan, à la revue du samedi ;
2) le contrôle avant paie (J-5) : bulletins comparés aux présences ;
3) les alertes de la section 17 ;
4) pour chaque demande, une proposition de réponse à valider ;
5) le lien avec le budget du cabinet et la banque BOA.
Données de paie visibles par le dirigeant seul.
```

## 18. Supervision des collaborateurs et contrôle qualité

Donalde est la secrétaire générale du cabinet : elle fait le lien entre la direction, le personnel et les clients, suit les tâches de chacun et garantit le standard d'excellence. Tu ne reçois que les alertes et un résumé, jamais la copie de chaque mail.

### Deux portes d'entrée, une seule Donalde

| Porte | Pour qui | Ce qu'on y trouve |
| --- | --- | --- |
| Ton application Donalde | Toi seul | Tout : cabinet, vie personnelle, finances, plan de match |
| La bulle Donalde dans TaskFlow | Chaque collaborateur | Le cabinet uniquement : ses tâches, les consignes, le dépôt des livrables, ses demandes RH |

Les collaborateurs n'installent rien de nouveau : TaskFlow reste leur seul outil. Une bulle avec l'avatar de Donalde, en bas à droite de l'écran, ouvre une discussion écrite ou vocale ; Donalde peut aussi l'ouvrir d'elle-même pour une relance ou une nouvelle tâche. Elle ne révèle jamais à un collaborateur une information tirée de ta partie personnelle.

### L'assistante de chaque collaborateur

1. Le collaborateur ouvre la bulle : Donalde lui explique la tâche, les règles du cabinet qui s'y appliquent et propose un schéma de traitement.
2. Les échanges alimentent le journal du client et TaskFlow, sans saisie en plus.
3. Ce qui demande ton approbation remonte vers toi, puis repart au collaborateur.
4. Une fois la tâche exécutée et validée, Donalde la clôt dans TaskFlow et relance ce qui reste sans suite.

### Suivi des tâches dans TaskFlow

- Point quotidien avec chaque collaborateur sur ses tâches assignées.
- Relance des tâches en retard ; alerte quand un collaborateur n'a rien saisi dans TaskFlow depuis un moment.
- Retour sur chaque tâche terminée et note de réactivité chaque semaine.

### Copie des mails chez LWS

Les deux noms de domaine du cabinet sont hébergés chez LWS. On crée une boîte Donalde sur chaque domaine, puis on active, sur la boîte de chaque collaborateur, la copie automatique des mails entrants et sortants vers Donalde. Le réglage se fait une seule fois par adresse (dix collaborateurs, dix réglages), puis tout est copié sans rien faire de plus ; il faut l'activer pour chaque nouvelle recrue. Chacun garde son adresse, ce qui reste plus clair pour les clients.

### Contrôle des envois aux clients

- Chaque envoi à un client est rapproché d'une tâche TaskFlow : un envoi sans tâche, ou une tâche sans envoi, déclenche une alerte.
- Donalde note le livrable sur le fond et la forme.
- Elle guette la réponse du client ; une demande supplémentaire devient une tâche et le collaborateur est prévenu.

### Circuit qualité et charte d'excellence

1. Le collaborateur part d'un modèle fourni par Donalde.
2. Il lui soumet son travail dans la bulle.
3. Donalde vérifie le fond (CGI, SYSCOHADA, Code du travail, modèles de référence) et la forme (charte du cabinet), et renvoie ses corrections si besoin.
4. Elle prépare le message de transmission au client, que tu valides avant l'envoi.

À construire : la charte d'excellence, c'est-à-dire la liste des livrables types (états financiers, déclarations, lettres RH, rapports mensuels…), avec pour chacun son modèle Word, Excel ou PowerPoint harmonisé et ses points de contrôle, plus le ton des courriers.

### Évaluation du personnel

| Critère | Pondération proposée |
| --- | --- |
| Respect des délais | 25 % |
| Qualité des livrables | 25 % |
| Réactivité | 15 % |
| Satisfaction des clients | 15 % |
| Atteinte des objectifs | 10 % |
| Comportement | 10 % |

| Période | Ce que Donalde produit |
| --- | --- |
| Chaque mois | Une fiche par collaborateur |
| Chaque trimestre | Un bilan et les objectifs du trimestre suivant |
| Chaque semestre | Une auto-évaluation et les besoins de formation |
| Chaque année | Le dossier d'entretien annuel |

Les pondérations sont à valider ; les décisions RH restent les tiennes.

## 19. Relation client : rapport mensuel et satisfaction

### Le dossier unique du client

Chaque client a un dossier qui réunit ses documents administratifs, ses documents de gestion et le journal des travaux réalisés par le cabinet.

### Rapport mensuel au client

Chaque mois, Donalde prépare pour chaque client un rapport des travaux, que tu valides avant l'envoi :

- les travaux réalisés par le cabinet sur le dossier ;
- les pièces manquantes ;
- les risques, à partir de Legal Flow : conformité légale de l'entreprise, comptabilité à jour, facturation bien faite ;
- l'utilisation des applications DC-Knowing par le client.

### Enquête de satisfaction

| Période | Forme |
| --- | --- |
| Chaque mois | 3 questions jointes au rapport mensuel |
| Chaque trimestre | Un questionnaire court |
| Chaque semestre | Une enquête sur les applications DC-Knowing |
| Chaque année | Une enquête complète, avec la note de recommandation |

Une mauvaise note crée une alerte et une tâche à traiter sous 48 heures.

### Pilotage des services

Chaque service du cabinet a une fiche : missions, objectifs, planning. Donalde suit leur exécution, interpelle quand les choses ne sont pas faites correctement et veille à la qualité du travail.

## 20. Rentabilité des tâches, recouvrement et règlements

### Valeur financière des tâches du cabinet (TaskFlow)

Chaque tâche du cabinet indique : son mode de facturation (facturée, comprise dans le forfait, non facturée), ses honoraires repris de SellFlow, le temps passé et son coût (temps × coût horaire du collaborateur, issu de la paie), les frais engagés, la marge et l'état de l'encaissement. Les diligences non facturées sont aussi chiffrées.

Alertes : tâche facturée sans devis, dépassement de temps, impayé, dossier qui perd de l'argent. Les marges et les coûts horaires ne sont visibles que de toi.

### Dépenses des tâches personnelles

Une tâche personnelle (famille, église, social, investissements) peut porter une dépense prévue : montant, date, catégorie. Donalde en tire l'échéancier du mois, te rappelle chaque échéance et compare le prévu au réalisé. Ces données ne vont jamais dans TaskFlow.

Règle entre les deux budgets : aucune dépense personnelle n'est imputée au cabinet. Les seuls liens sont ta rémunération versée par le cabinet et, si besoin, les tirages tracés en compte courant (section 10). Deux points à décider : le coût horaire de chaque collaborateur et le montant de ta rémunération mensuelle.

### État des créances et des dettes (ComptaFlow)

Donalde lit dans ComptaFlow les comptes clients (411), fournisseurs (401), personnel (42), organismes sociaux (43) et État (44), avec le lettrage et la trésorerie. Elle y ajoute seulement les factures fournisseurs reçues par mail et pas encore comptabilisées. Circuit : SellFlow envoie les factures dans ComptaFlow, les relevés bancaires et mobile money y sont rapprochés, et un règlement lettré solde la créance et arrête les relances.

L'état est mis à jour chaque jour : créances par ancienneté (non échues, 1-30, 31-60, 61-90, plus de 90 jours), dettes (salaires, CNPS, ITS, loyer, LWS, internet, partenaires) et prévision de trésorerie à 30, 60 et 90 jours.

### Relances des clients

| Moment | Action |
| --- | --- |
| 3 jours avant l'échéance | Rappel courtois |
| 3 jours après | Première relance |
| 10 jours après | Deuxième relance, avec le relevé de compte |
| 20 jours après | Appel du collaborateur responsable |
| 30 jours après | Lettre formelle, validée par toi |
| 45 jours après | Mise en demeure, validée par toi |

Les relances des clients piliers passent par toi. Une promesse de paiement suspend les relances et Donalde suit la date promise. Scénario à valider.

### Plan de règlement des fournisseurs et partenaires

Chaque lundi, Donalde propose le plan de la semaine selon quatre priorités : personnel et obligations fiscales et sociales, charges de fonctionnement, partenaires stratégiques, autres fournisseurs. Tu valides ; elle te rappelle chaque paiement et archive le reçu, mais ne paie jamais elle-même. Si la trésorerie prévue ne suffit pas, elle t'alerte et propose des solutions.

## 21. Assistance aux réunions

1. **Avant** : une fiche avec l'ordre du jour, l'historique du client, les tâches en cours et le solde de son compte.
2. **Pendant** : l'application enregistre la réunion (téléphone ou ordinateur) ou récupère l'enregistrement de la visio.
3. **Après** : le compte rendu (participants, points abordés, décisions, prochaine réunion) et le plan d'actions (action, personne assignée, date de début, date de fin).
4. **Validation** : tu corriges si besoin, puis tu valides.
5. **Mise à jour** : les tâches partent dans TaskFlow et tes actions dans ton planning ; relances du client programmées, proforma préparée dans SellFlow, compte rendu envoyé aux participants. Les actions d'une réunion personnelle (église, famille) vont uniquement dans ton planning.
6. **Suivi** : Donalde relance chaque responsable et fait le point au début de la réunion suivante.

Enregistrement : annoncé en début de réunion, accord noté dans le compte rendu, pause possible ; audio chiffré, accessible à toi seul, supprimé après validation du compte rendu (par exemple sous 30 jours). Obligations de la loi n° 2013-450 à faire vérifier par un conseil.

## 22. Département formation

Le cabinet a obtenu l'agrément FDFP, mais le département formation manque de structure, de suivi et de planification. Donalde l'organise autour de quatre volets.

| Volet | Fonctionnement | Ce que fait Donalde |
| --- | --- | --- |
| Formations financées par le FDFP | Le cabinet propose et cote des thèmes ; le FDFP les évalue selon sa grille et les cotisations des entreprises, finance une part, l'entreprise complète | Repère les entreprises du portefeuille et hors portefeuille concernées, propose le catalogue, monte et suit les plans de formation et les échéances de dépôt |
| Formations directes | Une entreprise ou un particulier souscrit à un thème, ou demande un thème sur mesure | Trouve le formateur, prépare la cotation et le budget de déploiement, suit l'inscription et le paiement |
| Séminaires interentreprises | Thèmes communs à un secteur | Propose un thème d'actualité chaque mois, organise la prospection et la logistique |
| DCK Academy | Programme de trois mois pour les jeunes : théorie, pratique sur les applications DC-Knowing, immersion en entreprise, payant | Suit les promotions, les paiements, les évaluations et l'insertion |

Ressources à tenir à jour : les domaines d'habilitation FDFP du cabinet, la liste des formateurs (internes et partenaires), le catalogue et ses cotations. La veille (section 15) alimente les thèmes d'actualité.

Urgence en cours : dépôt des plans de formation au FDFP avant le 10 décembre 2026. Il faut les captures des domaines d'habilitation et des formateurs pour cibler les entreprises du portefeuille et monter les plans.

## 23. Évolutions de TaskFlow pour les développeurs

| Phase | Évolutions |
| --- | --- |
| 1. Fondations | API sécurisée pour Donalde ; fiche de tâche enrichie (client, type de diligence, échéance, priorité) ; types de diligence ; responsable principal et contributeurs ; droits par profil ; priorités et délais selon la grille du cabinet ; tâches récurrentes ; cloisonnement des données |
| 2. Circuit de contrôle | Approbation par le dirigeant ; lien avec SellFlow ; journal du client ; notifications au client ; rapprochement des envois et des tâches ; contrôle qualité des livrables ; bulle Donalde |
| 3. Pilotage | Indicateurs de réactivité ; rapports ; évaluation du personnel ; enquête de satisfaction ; valeur financière des tâches (facturation, temps, coût, marge) ; type « incident client » |

Autres applications : ComptaFlow doit donner à Donalde un accès en lecture et produire une balance âgée clients et fournisseurs ; les factures doivent passer automatiquement de SellFlow à ComptaFlow. L'ordre des phases est une proposition, à ajuster selon ce qui existe déjà.

## 24. Architecture technique (suite Flow, Laravel, LWS)

On ne réécrit pas la suite Flow : on ajoute une application Laravel, le noyau Donalde, qui communique avec chaque application par API.

| Brique | Rôle |
| --- | --- |
| Noyau Donalde (Laravel, MySQL) | Reçoit les messages, appelle Claude, exécute les actions, garde un journal d'audit de tout ce qu'il fait |
| API dans chaque application Flow | TaskFlow, SellFlow, ComptaFlow, RH Flow, GP Flow et Legal Flow reçoivent des routes API protégées par Laravel Sanctum, avec des droits limités |
| API Claude avec des outils | Chaque action (créer une tâche, rédiger une relance, lire un solde client…) est un outil ; Claude choisit, Laravel vérifie les droits puis exécute ou met en attente de ta validation |
| Mails | Le noyau lit les boîtes Donalde chez LWS en IMAP toutes les 5 minutes |
| WhatsApp | WhatsApp Business Platform de Meta, avec un webhook vers Laravel ; vérifier si le numéro du cabinet peut y être rattaché, sinon un numéro dédié |
| Voix et réunions | Un service de transcription en français et un service de synthèse vocale |
| Ton application | Application web installable (PWA) sur téléphone, tablette et ordinateur |
| Bulle TaskFlow | Composant JavaScript qui appelle le noyau |

Hébergement : les applications Flow peuvent rester où elles sont. Le noyau a besoin de processus permanents (files d'attente, temps réel, audio) qu'un hébergement mutualisé permet mal : un VPS est recommandé, à vérifier dans l'offre LWS.

### Ordre de réalisation

| Lot | Contenu |
| --- | --- |
| 0 | Socle : serveur, noyau, API TaskFlow, connexion à Claude, journal d'audit |
| 1 | Tâches et mails : relances, bulle TaskFlow, briefing et bilan |
| 2 | Qualité et clients : contrôle des livrables, rapprochement des envois, SellFlow |
| 3 | Finances : ComptaFlow, recouvrement, plan de règlement |
| 4 | Personnel : RH Flow et GP Flow |
| 5 | Voix, réunions et WhatsApp |
| 6 | Pilotage : formation, évaluations, rapports mensuels aux clients |

Au début, Donalde propose sans agir ; elle gagne en autonomie lot par lot. Chaque lot passe par un environnement de test avant la production.

### Travailler avec Claude Code

1. Exporter ce cahier des charges en Markdown et le placer dans le dépôt (par exemple docs/cahier-des-charges.md).
2. Ajouter un fichier CLAUDE.md qui décrit la suite Flow : versions de Laravel et de PHP, organisation des bases de données, conventions de code, hébergement LWS.
3. Donner à Claude Code l'accès au code de TaskFlow, puis des autres applications au fur et à mesure.
4. Demander un seul lot à la fois, en commençant par le lot 0 : faire proposer un plan, le valider, puis laisser coder.
5. Tester, corriger, puis passer au lot suivant.

Restent à faire par l'équipe : ouvrir le VPS, la clé API Claude, la vérification Meta pour WhatsApp, les boîtes Donalde et les copies LWS, le service de transcription ; trancher les choix du cahier ; tester sur de vraies données ; relire la sécurité avant la production.

Informations à fournir pour démarrer : les versions de Laravel et de PHP de TaskFlow, et si les applications Flow partagent une base de données ou en ont chacune une.

Coûts à prévoir : l'API Claude à l'usage, le VPS, les conversations WhatsApp facturées par Meta, le service de transcription.
