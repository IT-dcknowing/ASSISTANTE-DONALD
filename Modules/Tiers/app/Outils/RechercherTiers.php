<?php

namespace Modules\Tiers\Outils;

use Modules\Core\Contracts\OutilDonalde;
use Modules\Tiers\Enums\TypeTiers;
use Modules\Tiers\Models\Tiers;

/**
 * Recherche dans la base clients / fournisseurs. Les coordonnées bancaires ne
 * sont jamais renvoyées à l'IA.
 */
class RechercherTiers implements OutilDonalde
{
    public function nom(): string
    {
        return 'rechercher_tiers';
    }

    public function description(): string
    {
        return 'Cherche un client, fournisseur, prospect ou partenaire du cabinet (raison sociale, sigle, contact, ville, secteur) et renvoie sa fiche, les missions suivies par le cabinet (comptabilité, fiscalité, audit…) et ses dernières interactions. À utiliser avant de rédiger un message ou une relance à une entreprise.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'recherche' => ['type' => 'string', 'description' => 'Nom, sigle, contact, ville ou secteur'],
                'type' => ['type' => 'string', 'enum' => array_keys(TypeTiers::options())],
            ],
            'required' => ['recherche'],
        ];
    }

    public function executer(array $parametres): array
    {
        $resultats = Tiers::query()
            ->with(['interactions' => fn ($q) => $q->limit(3), 'missions' => fn ($q) => $q->actives()])
            ->when(isset($parametres['type']), fn ($q) => $q->where('type', $parametres['type']))
            ->recherche($parametres['recherche'])
            ->limit(5)
            ->get();

        if ($resultats->isEmpty()) {
            return ['ok' => true, 'resume' => 'Aucun tiers ne correspond à « '.$parametres['recherche'].' ».', 'tiers' => []];
        }

        return [
            'ok' => true,
            'resume' => $resultats->count().' tiers trouvé(s).',
            'tiers' => $resultats->map(fn (Tiers $t): array => [
                'id' => $t->id,
                'nom' => $t->nomAffiche(),
                'type' => $t->type->libelle(),
                'secteur' => $t->secteur,
                'contact' => trim(($t->contact_nom ?? '').' '.($t->contact_fonction ? "({$t->contact_fonction})" : '')),
                'telephone' => $t->telephone,
                'whatsapp' => $t->whatsapp,
                'email' => $t->email,
                'ville' => $t->ville,
                'delai_paiement_jours' => $t->delai_paiement,
                'actif' => $t->actif,
                'regime_fiscal' => $t->regimeFiscal(),
                'cloture_exercice' => $t->clotureExercice(),
                'missions' => $t->missions->map(fn ($m): array => ['id' => $m->id, 'metier' => $m->type->libelle(), 'mission' => $m->titre(), 'statut' => $m->statut->libelle(), 'prochaine_echeance' => $m->prochaine_echeance?->format('d/m/Y'), 'objet' => $m->echeance_libelle])->all(),
                'dernieres_interactions' => $t->interactions->map(fn ($i): array => ['id' => $i->id, 'date' => $i->date?->format('d/m/Y'), 'nature' => Tiers::NATURES[$i->nature] ?? $i->nature, 'resume' => $i->resume])->all(),
            ])->all(),
        ];
    }
}
