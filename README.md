# Donalde — Assistante générale IA

Super-assistante de KEYMAN Constant (cabinet DC-KNOWING) : tâches, agenda, finances, plan de match, contacts, briefings quotidiens et discussion vocale, sur le web et sur mobile (PWA).

**Elle propose, vous validez** : Donalde n'envoie rien à un tiers sans votre accord explicite (les e-mails qu'elle rédige partent seulement une fois validés, et tout est consigné sur la page Envois) et n'engage aucune dépense sans vous.

- Plan détaillé : [docs/PLAN.md](docs/PLAN.md)
- Cahier des charges : [docs/cahier-des-charges.md](docs/cahier-des-charges.md)
- Sécurité des données (et plan paiements) : [docs/SECURITE.md](docs/SECURITE.md)
- Déploiement sur le VPS : [docs/DEPLOIEMENT.md](docs/DEPLOIEMENT.md)
- WhatsApp (numéro API, numéro du boss, numéro du cabinet) : [docs/WHATSAPP.md](docs/WHATSAPP.md)

## Démarrer

```bash
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
cp scripts/acces.env.example scripts/acces.env   # remplir les deux accès
scripts/creer-acces.sh                            # crée super admin + administrateur
composer run dev
```

Le super administrateur active sa double authentification (menu **Sécurité**), puis renseigne les clés dans **Administration › Connexions** et **Coffre de clés** (chiffrées en base, sans toucher au code) ou dans `.env`.

Chemins non standard (réglables) : console d'administration `/console-dck` (`DONALDE_CHEMIN_ADMIN`), API `/passerelle` (`DONALDE_CHEMIN_API`). L'application Android se télécharge sur `/application` ; API mobile : [docs/API-MOBILE.md](docs/API-MOBILE.md).

## Modules

`Modules/` : Core, Taches, Agenda, Finances, PlanDeMatch, Contacts, Tiers (clients, fournisseurs, missions du cabinet), Assistant, Rituels, Integrations (WhatsApp, applications Flow), Administration (super admin, coffre de clés), Mobile (API v1, APK). Chaque module s'inscrit dans les registres de Core (menu, cartes, outils de Donalde, rubriques des rapports, points à suivre).

L'écran **À suivre** réunit tout ce qui attend le propriétaire (courriels, tâches, agenda, clients, finances, réunions, WhatsApp, projets) avec la prochaine étape proposée ; voir [docs/PLAN.md](docs/PLAN.md).

## Commandes utiles

| Commande | Rôle |
| --- | --- |
| `php artisan donalde:rituel briefing` | Produire un briefing (aussi `relance`, `rapport`, `preparation`) |
| `php artisan donald:notifications:verifier --rappels` | Envoyer tout de suite le rappel groupé de ce qui traîne |
| `php artisan schedule:list` | Voir les heures des rituels |
| `php artisan donalde:voix:cloner` | Cloner la voix de Donalde (ElevenLabs, consentement requis) |
| `php artisan donalde:audit:verifier` | Vérifier que le journal d'audit n'a pas été altéré |
| `php artisan test --compact` | Lancer les tests |

## Branches

Une branche par module ou chantier, nommée clairement (`module-tiers`, `securite-donnees`, `module-clonage-de-voix`…), poussée puis fusionnée dans `main` dès que le travail est terminé et testé.
