# Plan d’action & État d’avancement — ASSISTANTE-DONALD

Ce document résume **exactement où nous en sommes** et liste les **actions concrètes à exécuter** pour finaliser **WhatsApp**, **l’envoi E-mail SMTP** et le **test Mobile**, afin de pouvoir le confier directement à un autre opérateur ou assistant sécurisé.

---

## 1. État actuel (Ce qui est déjà terminé et fonctionnel)

- **Serveur & Code (`main` sur GitHub)** :
  - Interface web complète (`https://donald.dc-knowing.com`), accueil dynamique de Donalde, pièces jointes `Ctrl+V` / `+` (Excel, Word, PDF, images, audio, vidéo), arrêt vocal instantané.
  - Notifications autonomes toutes les 15 min (`donald:notifications:verifier`).
  - **Google Cloud (`assistante-donald`)** : Google Calendar API, Google Drive API, Gmail API activées ; URI de redirection `https://donald.dc-knowing.com/google/oauth/callback` et `http://127.0.0.1:8006/google/oauth/callback` configurées ; boutons « Connecter en 1 clic » disponibles côté Admin (`/mes-connexions`) et Super Admin (`/console-dck/connexions?section=google`).
  - **E-mails (Réception IMAP)** : Boîte `Mail DCK` (`constant.keyman@dcknowing.com`, `mail.dc-knowing.com:993`, `INBOX`) active, pièces jointes extraites et téléchargeables, filtres par boîte et par date.
  - **SMS (Infobip)** : Solde `6,00 $US`, Base URL `https://grd2me.api.infobip.com`, test réel réussi vers `2250777183932`.
  - **Mobile Android (`mobile/`)** : Application native Kotlin + Jetpack Compose avec animation de bienvenue Concept 2 (Champagne & Onde fluide, sans « IA ») et voix de bienvenue.

---

## 2. Actions restantes à exécuter (Pas à pas)

### Action A — Meta WhatsApp : passer au numéro `+225 01 70 51 89 67`
*Contexte constaté dans WhatsApp Manager (`business_id=1416717743465663`, WABA `dc knowing` `1696334155070994`) :*
- Le numéro **`+225 67 13 19 93`** (ID `1076975468835225`) est déjà présent mais en statut **`Hors ligne`**, et le bouton *Ajouter un numéro de téléphone* est grisé tant que ce numéro occupe le quota.

**Étapes à exécuter :**
1. Ouvrir **WhatsApp Manager › Numéros de téléphone** :
   `https://business.facebook.com/latest/whatsapp_manager/phone_numbers/?asset_id=1696334155070994&business_id=1416717743465663`
2. Supprimer **`+225 67 13 19 93`** (`1076975468835225`) via l’icône poubelle à droite (si Meta bloque la suppression ou si vous préférez garder `67 13 19 93`, l’enregistrer via *Connecter* / `POST /{phone_id}/register` pour le passer de `Hors ligne` à `Connecté`).
3. Cliquer sur **Ajouter un numéro de téléphone** (*Add phone number*) :
   - Pays : **Côte d’Ivoire (`+225`)**
   - Numéro : **`01 70 51 89 67`**
   - Nom d’affichage : **`DC-KNOWING`** (ou **`Donalde DC-KNOWING`**)
   - Demander au propriétaire le **code SMS/appel à 6 chiffres** reçu sur `01 70 51 89 67` et valider.
4. Ouvrir **Meta Developers** (`https://developers.facebook.com/apps/1605814641153096/whatsapp-business/wa-dev-console/`) :
   - Vérifier que le WABA sélectionné est `dc knowing` (`1696334155070994`) avec le nouveau numéro actif.
   - Générer un **Jeton d’accès permanent** (System User Token dans Meta Business Settings) et noter le nouveau **Phone Number ID**.
   - Dans **Webhooks** de l’app Meta (`1605814641153096`) :
     - URL de rappel : `https://donald.dc-knowing.com/passerelle/webhooks/whatsapp`
     - Jeton de vérification : identique à celui de Donalde (`Console Super Admin › Connexions › 5. WhatsApp & SMS`)
     - Abonner le champ **`messages`**.
   - Basculer l’application Meta en mode **Live (Publiée)**.
5. Mettre à jour dans **`https://donald.dc-knowing.com/console-dck/connexions?section=whatsapp&sous=whatsapp`** :
   - `Jeton d’accès`, `Phone number ID`, `Secret de l’application Meta`, `Jeton de vérification du webhook`.
   - Enregistrer.

### Action B — E-mail SMTP (`infos@dc-knowing.com`)
*Constat : `MAIL_VERIFY_PEER=false` a résolu l’erreur SSL, mais `mail.dc-knowing.com:465` renvoie `535 5.7.8 Error: authentication failed` pour `infos@dc-knowing.com`.*
1. Dans l’espace client **LWS (`web41`) › Gestion E-mails**, vérifier ou réinitialiser le mot de passe de **`infos@dc-knowing.com`**.
2. Mettre à jour `MAIL_PASSWORD="..."` dans le `.env` du serveur (ou dans `Console Super Admin › Connexions › 4. E-mails › E-mail (SMTP)`), puis exécuter `php artisan config:clear`.
3. Tester l’envoi d’un e-mail depuis `/donalde` (ou `/envois`) vers `meledjeagnimel17@gmail.com` et vérifier qu’il passe dans **Envoyés**.

### Action C — Tests finaux à valider et rapporter
1. **WhatsApp sortant** : envoyer un message depuis `https://donald.dc-knowing.com/whatsapp` vers `2250777183932` (et vérifier la réception sur le téléphone).
2. **WhatsApp entrant** : répondre depuis le téléphone vers `+225 01 70 51 89 67` et vérifier que le message apparaît dans `/whatsapp` et que Donalde peut le lire.
3. **E-mail sortant** : demander à Donalde d’envoyer un e-mail, confirmer, et vérifier la réception.
4. **Mobile Android** : installer l’APK mis à jour (`app-debug.apk` ou version publiée sur `/console-dck/application-mobile`) et vérifier l’animation d’accueil Concept 2 + connexion + discussions.

---

## 3. Modèle de rapport attendu après exécution
À la fin des manipulations, l’opérateur / IA devra fournir :
- Numéro WhatsApp final actif (`+225 ...`) et son `Phone Number ID`.
- Statut du Webhook Meta (`Validé` / `messages abonné` / `App Live`).
- Résultat du test WhatsApp entrant & sortant (`OK` / erreur exacte).
- Résultat du test E-mail SMTP (`OK` / erreur exacte).
