# API mobile Donalde — v1

Base : `https://<domaine>/<DONALDE_CHEMIN_API>/v1` (par défaut `/passerelle/v1`).
Format JSON ; envoyer `Accept: application/json`. Dates ISO 8601, montants en FCFA entiers, fuseau `Africa/Abidjan`.

## Authentification (jeton d'appareil)

1. `POST /connexion` `{email, password, appareil}`
   - sans double authentification : `201 {jeton, type: "Bearer", expire_le, utilisateur}` ;
   - avec double authentification : `200 {double_auth: true, defi}` puis
     `POST /connexion/double-auth` `{defi, code}` → `201 {jeton, …}` (défi valable 5 min).
2. Ensuite, chaque requête : `Authorization: Bearer dnd_…`.
3. `401` = jeton expiré, révoqué ou compte désactivé → revenir à l'écran de connexion.

Règles : 5 essais de mot de passe par adresse + IP (blocage 15 min, `429`) ; 5 codes 2FA par compte ;
jeton valable 30 jours (`DONALDE_MOBILE_JETON_JOURS`) ; 5 appareils maximum par compte (le plus ancien est déconnecté).
Seule l'empreinte SHA-256 du jeton est stockée : stockez-le côté Android dans l'EncryptedSharedPreferences / Keystore.

## Points d'accès (jeton requis, 120 requêtes/min)

| Méthode | Chemin | Rôle |
|---|---|---|
| GET | `/moi` | Profil |
| POST | `/deconnexion` | Révoque le jeton courant |
| GET / DELETE | `/appareils`, `/appareils/{id}` | Appareils connectés, déconnexion à distance |
| GET | `/aujourdhui` | Salutation, tâches du jour, rendez-vous, échéances clients (7 j), mouvements à valider, notifications non lues |
| GET | `/agenda?du=AAAA-MM-JJ&au=…` | Rendez-vous (2 mois maximum) |
| GET | `/tresorerie` | Soldes du mois par compte et totaux cabinet / perso (aucun numéro de compte) |
| GET | `/tiers?q=&type=client&metier=fiscalite` | Clients, fournisseurs… (paginé) |
| GET | `/tiers/{id}` | Fiche, missions, derniers échanges (coordonnées bancaires masquées) |
| GET | `/missions?metier=&jours=` | Portefeuille de missions ; `jours` = échéances à venir (retards compris) |
| GET | `/rapports` | 10 derniers briefings / rapports |
| GET / POST | `/notifications`, `/notifications/tout-lu` | Notifications |
| GET / POST | `/taches?filtre=jour\|ouvertes\|faites`, `/taches` | Liste, création `{titre, pole, priorite, echeance_at?, description?, interlocuteur?}` |
| GET / PUT / DELETE | `/taches/{id}` | Détail, modification, suppression |
| POST | `/taches/{id}/basculer`, `/taches/{id}/reporter {echeance?}` | Faite / à faire, report |
| POST | `/donalde {texte, conversation_id?}` | Parler à Donalde (20/min) ; renvoie `reponse` et `actions` proposées |

Erreurs de saisie : `422 {message, errors: {champ: [..]}}`.

## Mises à jour de l'application

`GET /version?code_version=<versionCode installé>` (public) →
`{derniere: {version, code_version, notes, obligatoire, taille, sha256, lien}, mise_a_jour, obligatoire}`.
Vérifier la somme SHA-256 avant d'installer.

Le super administrateur dépose l'APK dans la console : *Administration → Application mobile*.
Lien public à partager : `https://<domaine>/application` (fichier : `/application/android`).
Sur le VPS, autoriser l'envoi de gros fichiers : `client_max_body_size 160m;` (Nginx) et
`upload_max_filesize` / `post_max_size` à 160M (PHP).

## Alertes application fermée

`GET /alertes?depuis=<date ISO de la relève précédente>` avec `Authorization: Bearer dna_…`.

Ce jeton est distinct de celui du compte : il est remis à l'application par la page « Alertes » (`POST /alertes/android`, session ouverte), ne donne accès qu'à cette route, se retire depuis la même page et s'éteint après 90 jours sans contact.

- `alertes` : notifications non lues depuis `depuis` (24 h au plus). `silencieux` pendant les heures sans son ; `discret` est le texte de l'écran verrouillé.
- `a_programmer` : rappels des 72 prochaines heures (rendez-vous, tâches à heure fixe, plan du jour), que le téléphone fait sonner lui-même ; `silencieux` comme ci-dessus. Un rappel absent de la réponse suivante est annulé.
- `maintenant` : à renvoyer dans `depuis` à la relève suivante.
