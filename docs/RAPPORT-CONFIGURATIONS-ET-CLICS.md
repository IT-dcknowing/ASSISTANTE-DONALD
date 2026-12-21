# Rapport des configurations effectuées (Google Cloud, Donald & Infobip)

## 1. Google Cloud Console (`assistante-donald`)
URL ouverte : `https://console.cloud.google.com/auth/audience?project=assistante-donald`

### A. Audience (Écran de consentement OAuth)
- **Statut** : `Test` (Externe).
- **Clics effectués** :
  1. Ouverture de la section **Audience**.
  2. Clic sur **Add users** (Utilisateurs tests).
  3. Saisie et enregistrement de `it.dcknowing@gmail.com`.
- **Utilisateurs tests présents (4)** :
  - `dcknowing@gmail.com`
  - `it.dcknowing@gmail.com`
  - `meledjeabrahamagnimel@gmail.com` *(à supprimer après vos tests)*
  - `meledjeagnimel17@gmail.com` *(à supprimer après vos tests)*
- **Note** : `constant.keyman@dcknowing.com` a été refusé par Google car cette adresse n’est pas un compte Google (elle utilise **Mail DCK / IMAP**).

### B. Client OAuth (`MAIL-DC-KNOWING`)
URL ouverte : `https://console.cloud.google.com/auth/clients?project=assistante-donald`
- **Client** : `1005290622232-••••••••.apps.googleusercontent.com` (masqué pour sécurité Git)
- **URI de redirection autorisés** :
  - `https://donald.dc-knowing.com/google/oauth/callback`
  - `http://127.0.0.1:8006/google/oauth/callback`
  - `https://developers.google.com/oauthplayground`

### C. APIs et services activés
- **Google Calendar API** : Activée
- **Google Drive API** : Activée
- **Gmail API** : Activée (activée lors de l’intervention dans *Bibliothèque / APIs & Services*)

---

## 2. Plateforme Donald (`https://donald.dc-knowing.com`)

### A. Clés et connexions › 3. Google (`?section=google`)
- **Google Agenda** :
  - `Client ID` : `1005290622232-••••••••.apps.googleusercontent.com` (enregistré chiffré en base).
  - `Client secret` : `GOCSPX-••••••••` (enregistré chiffré en base).
  - *(Nouveau bouton « Connecter un Google Agenda en 1 clic » disponible après `git pull` + `php artisan view:clear` sur le serveur, et aussi côté Admin dans `/mes-connexions`.)*
- **Google Drive** (`/console-dck/drives`) :
  - 1 Drive connecté et actif : `Drive · Meledje Agnimel` (`meledjeagnimel17@gmail.com`) *(à supprimer après vos tests)*.

### B. Clés et connexions › 4. E-mails › Boîtes mail (`?section=mail&sous=boites`)
- **Boîte ajoutée (clic sur `Enregistrer cette boîte` dans `Mail DCK / Autre IMAP`)** :
  - Nom : `Mail DCK`
  - Serveur IMAP : `mail.dc-knowing.com`
  - Port : `993`
  - Adresse e-mail : `constant.keyman@dcknowing.com`
  - Dossier : `INBOX`
  - Statut : **Active**
- **Boîte Google déjà présente** :
  - `Google · Meledje Agnimel` (`meledjeagnimel17@gmail.com` · `imap.gmail.com:993`) *(à supprimer après vos tests)*.

### C. État des services (`/connexions`)
- **Cerveau Claude** : Connecté
- **Voix de Donald (ElevenLabs)** : Connecté
- **WhatsApp** : Connecté
- **E-mail** : Connecté
- **Google Agenda** : En attente du clic sur « Connecter un Google Agenda en 1 clic » après `git pull` sur le serveur.

---

## 3. Infobip (`https://portal.infobip.com/homepage/`)
- L’onglet `https://portal.infobip.com/login` est ouvert dans Chrome.
- **Action requise** : Connectez-vous dans cet onglet avec `it.dcknowing@gmail.com` (via *Login with Google* ou mot de passe + 2FA) puis relancez-moi pour finaliser la vérification SMS & WhatsApp sur Infobip.
