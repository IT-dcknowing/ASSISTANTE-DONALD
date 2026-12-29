# Sécurité des données — Donalde

Donalde concentre la vie professionnelle, personnelle, familiale, religieuse et financière d'une personne. Le niveau d'exigence est celui d'une application bancaire : **chaque donnée est personnelle, chaque action est tracée, rien du serveur ne fuit vers le navigateur**.

## 1. Principes

| Principe | Application concrète |
|---|---|
| Rien du back dans le front | Aucune clé, URL interne, configuration ou trace d'erreur n'est envoyée au navigateur. Les vues ne reçoivent que des valeurs affichables ; les champs sensibles sont `#[Hidden]` sur les modèles (jamais sérialisés). `APP_DEBUG=false` en production. |
| Moindre privilège | Rôles `super_admin` (plateforme), `proprietaire` (usage), `collaborateur` (réservé). L'espace d'administration exige rôle + double authentification + confirmation récente. |
| Défense en profondeur | En-têtes HTTP, CSP à nonce, sessions chiffrées, chiffrement des champs, journal chaîné, limitation de débit, confirmation renforcée. |
| Donalde propose, l'utilisateur valide | L'IA ne peut ni envoyer à un tiers, ni valider un mouvement financier, ni payer. Ses outils créent des propositions (`valide = false`). |
| Traçabilité | Journal d'audit en écriture seule, chaîné par empreintes SHA-256 (`php artisan donalde:audit:verifier`). |

## 2. Ce qui est en place

### Authentification
- Mots de passe hachés (bcrypt, 12 tours) ; règle : 12 caractères, majuscules, minuscules, chiffres, refus des mots de passe présents dans les fuites publiques (Have I Been Pwned, k-anonymat : seuls 5 caractères d'empreinte quittent le serveur).
- Connexion limitée à 5 essais par adresse + IP (blocage 15 min), temps de réponse identique que le compte existe ou non, message générique.
- **Double authentification TOTP** (RFC 6238, applications standard), anti-rejeu (un code ne sert qu'une fois), 8 codes de secours stockés sous forme d'empreintes, affichés une seule fois.
- **Confirmation renforcée** (« step-up ») : mot de passe + code 2FA redemandés, valables 10 min, pour les actions sensibles (sécurité du compte, coordonnées bancaires, administration, futurs paiements).
- Mot de passe oublié sans énumération des comptes, lien valable 60 min, jetons de « rester connecté » renouvelés.
- Comptes désactivables instantanément (déconnexion à la requête suivante) ; « déconnecter les autres appareils ».

### Transport et navigateur
- `Content-Security-Policy` : scripts uniquement depuis le serveur avec nonce par requête, aucun cadre (`frame-ancestors 'none'`), aucun objet, formulaires vers le seul domaine.
- `Strict-Transport-Security`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy` (micro autorisé pour la voix, caméra/géolocalisation/paiement bloqués), `Cross-Origin-Opener-Policy`.
- Pages personnelles en `Cache-Control: no-store` ; à la déconnexion, `Clear-Site-Data` vide le cache et le stockage du navigateur. Le service worker ne met en cache que les fichiers compilés et la page hors ligne, jamais une page de données.
- Cookies chiffrés, `HttpOnly`, `SameSite=Lax`, `Secure` en HTTPS ; session chiffrée côté serveur, expirée après 2 h d'inactivité ; protection CSRF sur tout formulaire.
- Polices et scripts auto-hébergés : aucune ressource tierce chargée (pas de pistage, pas de dépendance à un CDN).

### Données au repos
- Chiffrement AES-256 (clé `APP_KEY`) des champs sensibles : secret 2FA, titulaire et numéro de compte bancaire / Mobile Money. Affichage masqué (`•••• 5678`) partout ailleurs, consultation journalisée.
- Les coordonnées bancaires ne sont **jamais** transmises à l'IA (attribut caché, outils sans accès).
- Secrets d'intégration uniquement dans `.env` (jamais dans le code ni le dépôt).

### Chemins et robots
- Espace super admin et API sous des chemins non standard, réglables par serveur (`DONALDE_CHEMIN_ADMIN`, `DONALDE_CHEMIN_API`) : `/admin`, `/api/v1`, `/superadmin` n'existent pas.
- L'administration répond **404** à quiconque n'est pas super admin connecté : son existence n'est pas révélée.
- Pièges à robots : les chemins sondés (`/wp-admin`, `/.env`, `/phpmyadmin`, `*.php`…) répondent 404 ; au-delà de 8 sondes en 1 h, l'adresse IP est bloquée 1 h et l'événement est journalisé.

### Entrées externes
- Webhook WhatsApp : signature HMAC `X-Hub-Signature-256` vérifiée en temps constant, seuls les messages du numéro propriétaire sont traités, débit limité.
- Contenus tiers (WhatsApp, TaskFlow, e-mails) traités comme des **données**, jamais comme des instructions ; un envoi (SMS, WhatsApp) ou une suppression dans une application Flow exige un ordre du propriétaire, relu par le serveur dans ce qu'il a écrit lui-même. Une suppression Flow montre d'abord l'élément puis attend un « oui » ; l'agent de fond ne peut ni envoyer ni supprimer.
- Applications Flow : chemins `/api/...` simples seulement, en https et sans redirection ; administration, connexion et jetons interdits ; une suppression vise un seul identifiant.
- Application Flow sur le même serveur (`integrations.ponts`) : son dossier et le compte relié se règlent seulement dans `.env`. Un processus PHP à part reçoit la demande par l'entrée standard, sans les réglages de Donalde, et passe par le même contrôle de droits et le même code que l'accès installé. Seuls les chemins `/api/donald/…` sont acceptés. `donalde:taskflow NUMERO` écrit ces réglages lui-même : jamais en root, après un essai et l'accord de la personne, en remplaçant le fichier d'un coup ; chez TaskFlow, il ne lit que l'adresse du site.
- Tâches liées à TaskFlow (`TachesDesDeuxCotes`) : seul un geste du propriétaire y envoie une tâche. Les pôles privés restent dans Donalde, sauf s'il cite lui-même TaskFlow, ce que le serveur relit dans son texte.
- Lecture directe d'une base Flow (`integrations.bases`) : compte MySQL en lecture seule, session ouverte en lecture seule, et tout ce qui n'est pas un `SELECT` refusé par le code. Une seule société est lue, celle du compte relié. Aucune écriture par cette voie.
- Courriels : lus par un appel à Claude **sans aucun outil**, dont la réponse structurée est revalidée champ par champ. Le texte brut n'entre ni dans la discussion ni dans l'introduction des rituels, où des outils sont disponibles. Une proposition issue d'un courriel ne crée rien avant l'accord du propriétaire, une réponse préparée passe par la page Envois, et un message jugé suspect n'en reçoit pas. Les documents joints suivent la même règle : format reconnu au contenu et non au nom, taille, nombre et longueur plafonnés, archives décompressées dans une limite fixe, aucune macro ni lien suivi ; ce qui n'a pas pu être lu est annoncé comme tel. L'explication et le contenu des documents sont chiffrés dans la table des courriels ; l'annonce qui en est tirée reste en clair dans la cloche, réservée au propriétaire. La vraie boîte n'est ouverte qu'en lecture (`EXAMINE`, `BODY.PEEK`) ; des messages envoyés, seuls les en-têtes sont lus.
- Dans les briefings, les rubriques tirées de messages reçus ne sont montrées qu'au propriétaire.
- Validation stricte de chaque formulaire, affectation de masse limitée par `$fillable`, requêtes paramétrées (Eloquent), échappement systématique des vues (aucun `x-html` / `{!! !!}` sur une donnée).
- Limitation de débit sur la connexion, la 2FA, la confirmation, la discussion avec Donalde et la synthèse vocale (maîtrise des coûts API).

### Performance (fluidité)
- Hors production, toute requête N+1 lève une exception (`preventLazyLoading`) : les écrans sont garantis sans requêtes en cascade.
- Préchargement des pages au survol (Speculation Rules) : la navigation paraît instantanée sur Chrome/Edge/Android.
- Réglages mis en cache, assets compilés et versionnés (cache navigateur longue durée), polices préchargées.
- Production : `php artisan optimize`, OPcache, files d'attente pour les appels lents (WhatsApp, e-mails, IA hors écran).

## 3. Plan pour les paiements (phase à venir)

Objectif : permettre à Donalde de **préparer** un paiement (fournisseur, facture, Mobile Money, virement) que l'utilisateur **autorise en un geste sécurisé**.

1. **Aucune donnée de carte stockée.** Les cartes passent par le prestataire (tokenisation, PCI DSS chez lui). Seuls des jetons opaques sont conservés.
2. **Prestataires** : API Mobile Money (Orange Money, MTN MoMo, Moov, Wave) ou agrégateur (CinetPay, PayDunya…), virements via l'API bancaire si la banque en propose. Clés d'API chiffrées, rotation semestrielle.
3. **Bénéficiaires de confiance** : un nouveau bénéficiaire (numéro, RIB) n'est utilisable qu'après validation 2FA **et** un délai de carence de 24 h ; toute modification relance le délai.
4. **Autorisation par paiement** : Donalde crée une *intention de paiement* (montant, bénéficiaire, motif, pièce). L'utilisateur la valide par confirmation renforcée (mot de passe + TOTP, ou passkey WebAuthn à terme). La signature porte sur le montant et le bénéficiaire exacts : toute modification annule l'autorisation.
5. **Plafonds** : par opération, par jour, par mois, par bénéficiaire ; au-delà, double validation (second appareil ou second validateur).
6. **Idempotence** : chaque intention porte une clé unique ; un double clic ou une relance réseau ne paie jamais deux fois.
7. **Notification immédiate** (WhatsApp + e-mail) de chaque paiement et de chaque échec, avec lien d'opposition.
8. **Journal chaîné** de chaque étape (création, validation, envoi, retour prestataire), rapprochement automatique avec la trésorerie.
9. **Isolation** : le module Paiements tourne avec ses propres clés, ses propres files d'attente, et n'expose aucune route sans 2FA ; l'IA n'a qu'un outil « préparer une intention », jamais « exécuter ».
10. **Tests d'intrusion** avant ouverture, puis revue annuelle.

## 4. Chantiers suivants

| Chantier | Pourquoi |
|---|---|
| Alpine en build CSP (`@alpinejs/csp`) | Supprimer `'unsafe-eval'` de la CSP (nécessite de déplacer les expressions des vues dans des composants JS). |
| Passkeys (WebAuthn) | Connexion et validation des paiements sans mot de passe, résistantes à l'hameçonnage. |
| Sauvegardes chiffrées hors site | Base + fichiers, chiffrés (age/GPG), conservés 30 jours, restauration testée chaque trimestre. |
| Rotation de `APP_KEY` | `APP_PREVIOUS_KEYS` permet de changer la clé sans perdre les données chiffrées. |
| Conformité ARTCI | Déclaration du traitement (loi ivoirienne 2013-450), registre des traitements, information des personnes. |
| Minimisation vers l'IA | Pseudonymiser noms et numéros avant envoi à l'API Claude quand ce n'est pas nécessaire à la réponse. |

## 5. Vérifications régulières

```bash
php artisan donalde:audit:verifier
```
```bash
php artisan test --compact
```
```bash
composer audit && npm audit --omit=dev
```

## Alertes sur les appareils

- Notifications web chiffrées de bout en bout (RFC 8291) ; clés VAPID créées par le serveur et gardées chiffrées dans les réglages. Le serveur n'écrit qu'aux services listés dans `core.alertes.services`.
- Par défaut, le navigateur ne reçoit ni nom ni détail. L'application Android masque le détail sur l'écran verrouillé.
- « Déconnecter les autres appareils » (Sécurité) coupe aussi leurs alertes.
