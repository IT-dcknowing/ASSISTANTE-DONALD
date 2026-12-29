# Relier SelFlow, ComptaFlow, RH Flow et GP Flow à Donalde

Ces applications sont sur le même serveur que Donalde. Donalde les ouvre depuis leur dossier et agit avec leur propre code, comme pour TaskFlow. Aucun de leurs fichiers n'est modifié. Il n'y a ni jeton ni mot de passe à chercher.

La console, « Applications reliées », dit pour chacune ce qui a été fait, avec quelles ressources et ce que Donalde peut y faire.

## Relier

Dans le terminal du serveur, dans le dossier de Donalde, avec l'utilisateur du site et jamais avec root. Une commande par application :

```
php artisan donalde:relier selflow --dossier=/chemin/de/Selflow --adresse=https://adresse-de-selflow
```

Les noms : `selflow`, `comptaflow`, `rhflow`, `gpflow`. Sans `--dossier`, la commande cherche elle-même et écarte les copies d'essai.

La commande :

1. montre les comptes qui portent le nom du propriétaire, puis demande un numéro. On peut aussi taper un autre nom, de personne ou d'entreprise, ou commencer par lui : `--nom="DC KNOWING"` ;
2. si ce compte voit plusieurs entreprises sans en avoir une à lui, demande laquelle est celle du propriétaire. Entrée pour passer : Donalde demandera laquelle à chaque fois ;
3. montre le nom, le rôle et le nombre d'entreprises visibles, puis demande `oui` ou `non` ;
4. écrit les réglages dans le `.env` de Donalde, et rien ailleurs.

| Pour | Commande |
| --- | --- |
| Vérifier une liaison | `php artisan donalde:relier selflow` |
| Voir l'état de toutes, et les autres applications du serveur | `php artisan donalde:relier` |
| Changer de compte ou d'entreprise | `php artisan donalde:relier selflow --changer` |

## Ce que Donalde peut y faire

| Application | Lire | Faire | Supprimer |
| --- | --- | --- | --- |
| SelFlow | toute l'application : nombre et nom des entreprises, abonnements, total facturé du mois ; entreprises du compte relié : tableau de bord, rapports, factures, clients | clients, factures en brouillon | un brouillon, un client sans vente |
| ComptaFlow | entreprises, abonnements, états comptables, écritures, tiers | tiers, écritures en brouillon | un brouillon |
| RH Flow | entreprises, employés, contrats, congés, pointages, tableau de bord | accorder ou refuser un congé | rien |
| GP Flow | la même chose, plus les pointages hors site | accorder ou refuser un congé, valider un pointage hors site | rien |

La liste exacte est dans `Modules/Integrations/suite/catalogue.php`, seule source pour le pont, l'outil de Claude et la page de la console.

## Où sont les pointages

RH Flow et GP Flow ont la même table de pointages. En reliant l'une ou l'autre, la commande dit la date du dernier pointage de l'entreprise : c'est ainsi qu'on voit où ils sont vraiment tenus. L'écran Équipe et le rapport de la semaine prennent GP Flow, ou RH Flow s'il est le seul relié. Pour choisir : `INTEGRATIONS_POINTAGES=rhflow` ou `gpflow` dans le `.env`.

Si la version installée n'a pas de rapport hebdomadaire, Donalde applique les règles de son écran Rapports : retard après l'heure limite du lieu de travail (8 h sans réglage), absence un jour ouvré sans pointage, sauf permission ou congé accordé.

## Sécurité

- Liste fermée : ce qui n'y est pas est refusé, même si le compte relié est super administrateur.
- Jamais de facture normalisée ni d'envoi à la DGI, d'écriture validée, de paie, d'abonnement encaissé, de liaison CGA, de mot de passe ou de droit d'utilisateur. Ni salaire individuel, ni compte bancaire, ni position GPS.
- SelFlow : la vue d'ensemble compte et nomme les entreprises, sans ouvrir leurs ventes ni leurs clients. Pour la retirer : `SELFLOW_VUE_ENSEMBLE=false`.
- Une lecture est annulée à la fin dans la base : elle ne peut rien changer. Une écriture passe en entier ou pas du tout.
- Écrire demande un ordre du propriétaire dans la discussion. Supprimer demande en plus un « oui ». Un collaborateur n'y lit rien par Donalde.
- Pour retirer un droit, enlevez `ecrire` ou `supprimer` de la ligne `…_DROITS` dans le `.env`, puis `php artisan optimize:clear`.

## Revenir en arrière

Videz `SELFLOW_DOSSIER` (ou `COMPTAFLOW_`, `RHFLOW_`, `GPFLOW_`), puis `php artisan optimize:clear` et `php artisan optimize`. L'application n'a rien à défaire.

## Ajouter une application

Lire d'abord son code. Puis : une entrée dans `suite/catalogue.php`, une classe dans `suite/acces/`, ses lignes dans `config.php` (`ponts`, `applications`) et dans `.env.example`. La commande, l'outil et la page suivent.
