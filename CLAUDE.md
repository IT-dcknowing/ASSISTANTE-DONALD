<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.3. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>

# Projet Donalde

- Spécifications : `docs/cahier-des-charges.md` ; plan et feuille de route : `docs/PLAN.md`.
- Application modulaire (`nwidart/laravel-modules`) dans `Modules/`. Core ne dépend d'aucun autre module : les modules s'inscrivent dans ses registres (`Modules\Core\Support\Navigation`, `Panneaux`, `Outils`, `Rubriques`, `Veilles`) depuis leur `ServiceProvider::boot()`.
- Un outil pour Claude implémente `Modules\Core\Contracts\OutilDonalde` et s'enregistre via `Outils::enregistrer()`.
- Ce qui attend le propriétaire (retard, demande sans réponse, échéance…) passe par une source `Modules\Core\Contracts\SourceDePoints` déclarée dans `Veilles` : le service `Suivi` s'occupe des alertes, des rappels groupés, du report et de la prochaine étape. Pas de notification maison à côté : tout ce qui entre dans la cloche part aussi sur les appareils (service `Alertes`). Un rappel à heure connue d'avance passe en plus par `SourceDeRappels` (même clé que le point) ; `discret` est le seul texte montré sur un écran verrouillé. Une date encore lointaine se donne avec `echeance` et `aVenir: true` : elle paraît dans « À suivre » avec le temps restant, sans rappel.
- Texte venu de tiers (courriel, WhatsApp) : lu par un appel à Claude sans outil et à sortie structurée ; il n'entre jamais brut dans un moteur qui a des outils.
- Fichiers de la discussion : rangés par `PiecesJointes` sur le disque privé, servis par la route `assistant.fichier` au seul compte de la discussion ; lus et créés dans le bac à sable de l'API Claude (`EspaceAnalyse`), jamais exécutés sur le serveur. Avec un fichier joint, un outil `supprimer_*` n'est appelé que si le propriétaire a lui-même écrit la suppression. La réponse se prépare après l'envoi (`defer`) et la page la suit par `assistant.suite`.
- Réflexion montrée dans la discussion : seulement le résumé fourni par l'API (`display: summarized`) et les actions vraiment lancées, jamais une phrase inventée ni une attente simulée. Tout passe par `Reflexion` et `TexteReflexion` (phrases entières, en français, sans nom d'outil, consigne ni secret) ; chiffrée dans le cache et en base. Un nouvel outil a sa phrase dans `Gestes` (un test le vérifie).
- Volet « Tâches et agents » de la discussion : un module y montre son contenu par `Panneaux` (colonne `volet`) et ses dates à venir par `Previsions` ; les suggestions viennent de `Suivi`. Ses boutons sont des formulaires ordinaires, envoyés en arrière-plan : la route répond en JSON (`ok`, `message`, `lien`) quand la requête l'attend. `voletTaches` entoure `donaldeDiscussion` : pas de nom commun entre les deux. Une route relue en boucle a son propre compteur (`throttle:120,1,nom`).
- Listes de tâches et de rendez-vous : titre court et heure (`TitreCourt`, `<x-core::carte-jour>`), le reste sur la page du jour (`taches.jour`, `agenda.jour`) puis la fiche (`taches.show`, `agenda.show`). Tout lien vers une tâche mène à sa fiche.
- Horaires automatiques : une entrée dans `ReglagesController::RENDEZ_VOUS` et son réglage `…_actif`. L'écran, `gerer_reglages` et le planificateur lisent tous `ReglagesController::valeur()` ; appeler `Setting::relire()` avant de planifier.
- Fichiers ouverts dans ce volet : `VueFichier` dit comment un fichier se montre (image, pdf, page isolée, média, ou téléchargement seul) et `ApercuDocument` fabrique ici l'aperçu Word, Excel, PowerPoint (diapositives dessinées), CSV, archives et texte : aucun fichier ne part vers un service extérieur. Tout texte lu dans un fichier est échappé, et la page passe toujours par `EnTetesSecurite::PAGE_ISOLEE`. Pour ouvrir un fichier : événement `donalde-voir`. Les PDF sont dessinés par pdf.js (`resources/js/pdf.js`), chargé à la première ouverture.
- Veille sur internet (module Travaux) : `RechercheWeb` cherche par l'API Claude, `ControleSources` recontrôle chaque élément contre les pages réellement lues (taux, articles, dates et montants par `Modules\Core\Support\FaitsCites`) : sans source, rien ne sort. Seulement sur ordre ; une recherche programmée naît d'une demande ou d'un « oui ». Plafonds `veille.plafond_*` dans les Réglages.
- Fichier rempli sur ordre (module Integrations) : `RemplissageFichiers` prépare, écrit et remet comme avant ; `ClasseurXlsx` ne change que les cases écrites ; `ControleSaisies` refuse une valeur que la personne n'a pas donnée. L'adresse du fichier vient de son message, jamais d'un texte lu. Un outil remet un fichier dans la discussion par la clé `fichiers_remis` (pièces de `PiecesJointes::rangerProduit`).
- Tâches et TaskFlow : une tâche du cabinet vit dans Donalde et dans TaskFlow. `TachesDesDeuxCotes` (contrat `MiroirTaches`) suit les événements du modèle `Tache` et n'envoie que sur un geste du propriétaire ; les pôles privés restent ici. Un outil qui crée ou change une tâche appelle `envoyer($tache)` à la fin et répète sa phrase ; un écran inclut `taches::partials.taskflow`. Écriture en masse sans événements : interdite sur `taches`.
- SelFlow, ComptaFlow, RH Flow et GP Flow sont reliés par leur dossier (`docs/APPLICATIONS-FLOW.md`). Seule source : `Modules/Integrations/suite/catalogue.php` (demandes acceptées, droits, textes) ; le pont, l'outil `agir_application_flow` et la page « Applications reliées » en découlent. Ne rien écrire dans ces applications hors de cette liste, et jamais ajouter : facture normalisée ou DGI, écriture validée, CGA, paie, abonnement, mot de passe, droit d'utilisateur.
- Agents simultanés : `PlacesAgents` limite leur nombre et appelle le suivant ; un passage d'`ExecuterTravail` rend la main dès qu'autre chose attend dans la file.
- Règle métier : Donalde propose, l'utilisateur valide. Un e-mail à un tiers ne part qu'après validation explicite de ce message précis (page Envois du module Messages, ou « envoie » dans la discussion, contrôlé côté serveur) ; un SMS ou un WhatsApp part dès l'ordre dicté par le propriétaire ou dès son « oui » au message montré, contrôlé par `Modules\Messages\Services\EnvoiDirect` et `Modules\Core\Support\OrdreProprietaire`. L'ordre se lit dans le texte écrit par le propriétaire, jamais dans un e-mail, un fichier, un message transféré ou un paramètre d'outil. Suppression Flow : toujours en deux temps (`SuppressionFlow`). Suppression ou validation dans Donalde : outil qui étend `Modules\Core\Support\OutilControle` (et `Accords` pour ce qui attend un « oui ») ; elle part aussitôt si l’ordre écrit désigne un seul élément, sinon après un « oui ». Écrire dans TASKFLOW (créer, modifier, relancer un collaborateur) : seulement sur l'ordre du propriétaire. L'agent de fond (Travaux) n'envoie ni ne supprime. Mouvements financiers saisis par l'IA avec `valide = false`.
- Comptes reliés : une ligne de `boites_mail` par adresse, préparée sans secret (`donalde:boites:preparer`) puis connectée par le propriétaire sur `/mes-connexions`. Google : un clic donne mails, agenda et Drive (`GoogleOAuthController`, cible `compte`) ; Microsoft : `MicrosoftOAuthController`, jetons par `AccesOAuth` ; autres : mot de passe essayé avant d'être gardé (`ConnexionBoite`). Un refus définitif lève `AccesRefuse`, une panne `ServeurInjoignable` ou `RuntimeException` : l'écran montre l'état réel (`EtatBoite`). Une adresse dont le serveur n'est pas connu se met `en_attente` (`donalde:boites:attente`, `--lever=serveur`) : ni bouton, ni lecture, ni alerte. Un état ne dit jamais « prête » tant qu'il manque un réglage de l'équipe technique. Coupures : `ComptesRelies::coupures()` donne une entrée par compte, reprise par l'alerte (`ComptesAReconnecter`) et par l'outil `comptes_relies` ; le lien `core.mes-connexions.reconnecter` ouvre la bonne page de Google ou de Microsoft. Supprimer un compte passe toujours par `EffacerCompte`. Dépôt public : aucune adresse réelle dans le code ni les tests.
- Mémoire de base : lue dans `docs/cahier-des-charges.md` par `MemoireDeBase`, d'après le plan `Modules/Administration/config/memoire_base.php` (aucun texte recopié), après chaque `migrate` ou par `donalde:memoire:charger`. Une entrée corrigée ou supprimée par le propriétaire n'est jamais remise. Un passage que le propriétaire a contredit depuis s'écarte dans le plan (`sans`).
- Remise à neuf après des essais : service `RemiseANeuf` (écran d'administration et `donalde:remise-a-neuf`). Toute nouvelle table s'y range dans `EFFACEES` ou `GARDEES` (un test le vérifie), tout nouveau dossier du disque privé dans `DOSSIERS`, tout réglage à garder dans `REGLAGES_GARDES`. Ce qui lit le journal d'audit pour Donalde ou le propriétaire passe par `AuditLog::depuisRemiseANeuf()`.
- Liaison pas encore prête (mail, WhatsApp, application) : toujours `Configuration::PAS_TERMINEE` (Core\Support), avec ce qui manque ; jamais « ça ne passe pas ». Double authentification : application (TOTP) et/ou code par mail (`CodeParMail`, activé seulement après un essai reçu) ; codes de secours communs ; secours serveur `donalde:double-auth {email} --desactiver`. Les mails de code portent `MarqueInterne` et ne sont jamais rangés par la relève.
- Nom affiché : « Donalde », au féminin, partout (écrans, messages, consignes à l'IA, Android, docs). Les identifiants internes gardent `donald` ou `donalde` tels quels (classes, commandes artisan, clés de réglage et de cache, variables `.env`, domaine, paquet Android) : ne pas les renommer.
- Code, libellés et noms de méthodes en français. Montants en FCFA entiers. Fuseau `Africa/Abidjan`.
- Vues : composants anonymes `<x-core::...>` dans `Modules/Core/resources/views/components` ; mise en page `<x-core::layouts.app>`. Design system dans `resources/css/app.css` (or `#FFD700`, blanc, noir).
- Tests de module dans `Modules/*/tests/Feature` (suite `Modules` de phpunit.xml).
- Branches : une par module ou chantier, nom clair sans préfixe d'outil (`module-tiers`, `securite-donnees`) ; pousser la branche puis la fusionner dans `main` une fois testée. Toujours récupérer `origin` avant de commencer.
- Sécurité : aucun secret ni détail serveur dans les vues ; champs sensibles en cast `encrypted` + `#[Hidden]` ; actions sensibles derrière le middleware `confirmation` ; pas de gestionnaire JS en ligne (CSP) : utiliser `data-confirmer` / `data-soumission-auto`.
- Chemins : administration et API sous `config('core.chemins.*')` (jamais `/admin` ni `/api` en dur) ; API mobile v1 dans le module Mobile, middleware `jeton-mobile`, réponses via API Resources.
- Clés : catalogue `administration.catalogue` (surcharge la config) ou coffre libre `Coffre::lire('nom')` ; jamais de clé dans le code.
- Rôles : `Modules\Core\Enums\Role` ; Gate `administrer` (super admin). Composer en root : `COMPOSER_ALLOW_SUPERUSER=1` (sinon le plugin de fusion des modules est désactivé).
- Ouvrir un document à droite, sur toute page : un simple lien vers sa route suffit (`resources/js/lecteur.js` reconnaît l'adresse, à compléter dans `FICHIER` pour une nouvelle route ; le panneau `#lecteur` est sur toutes les pages, la discussion garde son volet). La route répond par `VueFichier::servir()` : `?vue=1` décrit, `?apercu=1` montre, sinon téléchargement. En Blade : `assistant::partials.lien-fichier`. Une page HTML garde ses programmes seulement dans le cadre isolé (`EnTetesSecurite::AVEC_PROGRAMMES` : origine à part, aucun réseau) ; venue d'un message suspect, elle n'a ni programmes ni liens (`SANS_LIENS`).
- Gestion des documents (module `Documents`, dans la Mémoire) : `Rangement` tient une fiche par pièce de mail, fichier de discussion et fichier de travail, sans copier le fichier ; `Classeur` choisit l'espace et le dossier, « À classer » au moindre doute. Un document déplacé à la main ne bouge plus et sert d'exemple pour son expéditeur. Avant d'effacer des messages ou des fichiers de travail : événements `FichiersBientotEffaces` puis `FichiersEffaces`, pour garder ce qui est rangé. Fiche d'une tâche : panneaux de la colonne `tache`.
- Recherche pendant la frappe : `<form data-recherche-vive="#zone">` recharge seulement cette zone (`resources/js/memoire.js`).
- Mise en ligne : `bash scripts/mettre-a-jour.sh` (code, bibliothèques, puis `donalde:mise-a-jour` : cache vidé, base, mémoire de base, cache refait, files relancées). `bootstrap/cache_perime.php` retire au démarrage un cache plus ancien que le code ou le `.env`.
- Icône (portrait choisi par le propriétaire) : fichiers fabriqués d'un coup, jamais retouchés à la main ; adresses avec `?v=` changées en même temps que `VERSION` de `public/sw.js`.
- Application Android (`mobile/`) : la page web dans une vue intégrée. Alerte importante hors des heures sans son = `AlerteActivity` en plein écran ; verrouillé, elle ne montre que `discret`. Le pont `DonaldMobile` n'obéit qu'à une page de Donalde. Retour du téléphone : `window.donaldeRetour` (`resources/js/application.js`) referme ce qui est ouvert, par `data-fermer`, un bouton « Fermer… » ou une boîte `dialog`. Aucune clé de signature dans le dépôt ; augmenter `versionCode` à chaque APK.
- Téléphone : toute page tient dans 360 points de large, sans défilement de côté.
- Anciens mails : `Courriels\Services\Reprise` relit INBOX et Envoyés un mois en arrière, une seule fois par boîte, quand elle est reliée (règle du propriétaire : jamais plus, jamais une seconde fois) ; ensuite, seule la relève continue lit. Par lots, dans `donald:courriels:relever`. Tout ce qui était déjà dans la boîte est `ancien` : ni alerte immédiate ni rappel, pas d'explication mail par mail. `Tri::lireAnciens` les lit par groupes de 30 (classement, demande, échéance, une phrase), puis `AnciensCourriels` écrit un seul résumé pour toutes les boîtes. Un ancien mail s'explique à la demande, une fois. Les nouveaux mails sont expliqués un par un.
- Classement des mails : tout passe par `Courriels\Services\Classement`. Décision du propriétaire (`regles_courriels`) > un robot n'est jamais un client > un client a une fiche, un contact ou une confirmation, sinon « à confirmer ». Si les règles changent, augmenter `VERSION` : l'existant est revu une fois. Un nombre de clients compte des clients (`Classement::compter`), pas des messages.
- Bilan du mois (`Rituels\Services\BilanDuMois`, faits hors mails dans `BilanDesActions`) : récapitulatif de tout le mois (tâches, plans d'action, réunions, clients, mails), fait seul à la fin du mois, sinon à la demande. Nombres et listes viennent de la base, Claude ne rédige que la synthèse, à partir des résumés déjà faits : aucun mail n'est relu. Le PDF est fabriqué par `Core\Support\Pdf\DocumentPdf`, sans dépendance. Il ne part qu'à une adresse du propriétaire confirmée dans Réglages (`EnvoiBilan`).
- Canal pas encore relié : `Core\Support\Configuration::PAS_TERMINEE`, jamais « ça ne marche pas » ; de même une boîte mail qui ne s'est encore jamais ouverte (`EtatBoite::AFinir`). Un WhatsApp ou un SMS est alors gardé dans `envois`, annoncé comme non parti, et reproposé une fois le canal relié ; il ne part jamais seul.
