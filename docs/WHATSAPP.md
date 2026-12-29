# WhatsApp : qui parle à qui

## Les trois numéros

| Numéro | Type | Rôle dans Donalde |
|---|---|---|
| Cabinet DC-KNOWING | WhatsApp **Business** (application, sans API) | Inchangé : les clients écrivent au cabinet comme aujourd'hui. Donalde n'y touche pas. |
| KEYMAN Constant | WhatsApp **normal** (personnel) | C'est **le destinataire** : Constant reçoit briefings, relances et rapports, et parle à Donalde, depuis son WhatsApp habituel. Rien à installer, rien à changer. |
| Numéro API (WhatsApp Cloud API) | Numéro dédié, branché à Meta | C'est **le numéro de Donalde**. Constant l'enregistre dans ses contacts sous le nom « Donalde ». |

Un compte WhatsApp normal **peut recevoir** des messages d'un numéro API et lui répondre : c'est le fonctionnement standard de WhatsApp Business Platform. Le numéro personnel de Constant n'a donc pas besoin d'API.

```
WhatsApp normal de Constant  ⇄  Numéro API « Donalde »  ⇄  webhook /passerelle/webhooks/whatsapp (préfixe DONALDE_CHEMIN_API)  ⇄  Donalde (Claude)
```

## Règle des 24 heures (imposée par Meta)

- Quand Constant écrit à Donalde, une **fenêtre de 24 h** s'ouvre : Donalde peut répondre et envoyer les rituels en **texte libre**.
- Hors de cette fenêtre (ex. le briefing de 7 h alors que Constant n'a pas écrit depuis la veille), Meta n'autorise qu'un **modèle de message approuvé**. Donalde l'utilise automatiquement.
- Astuce : un simple « Bonsoir Donalde » le soir rouvre la fenêtre jusqu'au lendemain soir, et le briefing arrive alors en version complète.

### Modèle à créer dans WhatsApp Manager

- Nom : `donalde_rituel` — Catégorie : **Utilité** — Langue : Français
- Corps :

```
Bonjour, ici Donalde. {{1}} : {{2}}
Répondez à ce message pour le détail ou ouvrez l'application.
```

`{{1}}` reçoit le titre (« Briefing du jeudi 3 décembre »), `{{2}}` le résumé. Puis, dans `.env` ou Administration › Connexions : `WHATSAPP_TEMPLATE_RITUEL=donalde_rituel`, et `DONALDE_CANAUX_RITUELS=database,mail,whatsapp`.

## Sécurité

- Seul le numéro du propriétaire (`WHATSAPP_OWNER_NUMBER`) est écouté ; tout autre expéditeur est ignoré.
- Chaque appel du webhook est authentifié par la signature HMAC de Meta (`WHATSAPP_APP_SECRET`).
- Donalde n'écrit à un tiers que sur ordre de Constant : « Envoie un WhatsApp à Koné : je serai en retard » part aussitôt ; si Donalde a rédigé le texte, elle le montre et il part dès le « oui ». Un message transféré n'est jamais un ordre.
- Règle de Meta : si le correspondant n'a pas écrit au numéro de Donalde depuis 24 h, un texte libre peut ne pas être remis. Donalde le signale ; il faut alors un modèle approuvé, ou un SMS.

## Et le numéro du cabinet ?

Le numéro WhatsApp Business du cabinet peut, plus tard, être raccordé à l'API **sans perdre l'application** grâce à la « coexistence » proposée par Meta (WhatsApp Business App + Cloud API sur le même numéro ; disponibilité à vérifier selon le pays et le fournisseur). Cela permettrait à Donalde de **résumer** les messages clients du cabinet et de **proposer** des réponses — toujours validées par un humain. Ce n'est pas nécessaire pour le fonctionnement actuel.
