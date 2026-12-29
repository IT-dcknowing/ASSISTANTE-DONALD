<?php

namespace Modules\Tiers\Outils;

use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Models\AuditLog;
use Modules\Tiers\Enums\TypeTiers;
use Modules\Tiers\Models\Tiers;

class EnregistrerTiers implements OutilDonalde
{
    /** @var list<string> */
    private const CHAMPS = [
        'raison_sociale', 'sigle', 'forme_juridique', 'rccm', 'ncc', 'secteur', 'contact_nom', 'contact_fonction',
        'telephone', 'whatsapp', 'email', 'adresse', 'ville', 'site_web', 'notes',
    ];

    public function nom(): string
    {
        return 'enregistrer_tiers';
    }

    public function description(): string
    {
        return "Crée directement un client, fournisseur, prospect ou partenaire, ou modifie sa fiche si 'id' est fourni (identifiant obtenu via rechercher_tiers). Seuls les champs fournis changent. 'actif' à faux archive la fiche. Les coordonnées bancaires ne se saisissent que dans l'écran Clients.";
    }

    public function schema(): array
    {
        $proprietes = array_fill_keys(self::CHAMPS, ['type' => 'string']);

        return [
            'type' => 'object',
            'properties' => ['id' => ['type' => 'integer', 'description' => 'Absent pour une création']]
                + ['type' => ['type' => 'string', 'enum' => array_keys(TypeTiers::options())]]
                + $proprietes
                + [
                    'delai_paiement' => ['type' => 'integer', 'description' => 'En jours'],
                    'regime_fiscal' => ['type' => 'string', 'enum' => array_keys(Tiers::REGIMES)],
                    'mois_cloture' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 12, 'description' => 'Mois de clôture de l’exercice'],
                    'actif' => ['type' => 'boolean'],
                ],
        ];
    }

    public function executer(array $parametres): array
    {
        $tiers = isset($parametres['id']) ? Tiers::query()->find($parametres['id']) : new Tiers;
        if (! $tiers) {
            return ['ok' => false, 'erreur' => 'Tiers introuvable.'];
        }
        if (! $tiers->exists && blank($parametres['raison_sociale'] ?? null)) {
            return ['ok' => false, 'erreur' => 'La raison sociale est obligatoire pour une création.'];
        }

        $tiers->fill(array_intersect_key($parametres, array_flip([...self::CHAMPS, 'delai_paiement', 'regime_fiscal', 'mois_cloture', 'actif'])));
        $tiers->type = TypeTiers::tryFrom((string) ($parametres['type'] ?? '')) ?? $tiers->type ?? TypeTiers::Client;
        $creation = ! $tiers->exists;
        $tiers->save();

        AuditLog::noter($creation ? 'tiers.cree' : 'tiers.modifie', $tiers, ['nom' => $tiers->nomAffiche()], 'donalde');

        return [
            'ok' => true,
            'id' => $tiers->id,
            'resume' => sprintf('%s « %s » %s.', $tiers->type->libelle(), $tiers->nomAffiche(), $creation ? 'créé' : 'mis à jour'),
        ];
    }
}
