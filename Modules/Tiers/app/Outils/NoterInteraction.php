<?php

namespace Modules\Tiers\Outils;

use Illuminate\Support\Carbon;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\ContexteOutils;
use Modules\Tiers\Models\Tiers;

class NoterInteraction implements OutilDonalde
{
    public function __construct(private ContexteOutils $contexte) {}

    public function nom(): string
    {
        return 'noter_interaction';
    }

    public function description(): string
    {
        return 'Note un échange dans l’historique d’un client ou fournisseur (« j’ai appelé SOTRA, ils paient vendredi », « facture de 300 000 remise à Koné ») : appel, réunion, e-mail, WhatsApp, devis, facture, paiement. tiers_id obtenu via rechercher_tiers.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'tiers_id' => ['type' => 'integer'],
                'nature' => ['type' => 'string', 'enum' => array_keys(Tiers::NATURES)],
                'resume' => ['type' => 'string', 'description' => '500 caractères au plus'],
                'date' => ['type' => 'string', 'description' => 'AAAA-MM-JJ, par défaut aujourd’hui'],
                'montant' => ['type' => 'integer', 'description' => 'FCFA, facultatif', 'minimum' => 0],
            ],
            'required' => ['tiers_id', 'nature', 'resume'],
        ];
    }

    public function executer(array $parametres): array
    {
        $tiers = Tiers::query()->find((int) ($parametres['tiers_id'] ?? 0));
        $resume = mb_substr(trim((string) ($parametres['resume'] ?? '')), 0, 500);
        if ($tiers === null || $resume === '' || ! isset(Tiers::NATURES[$parametres['nature'] ?? ''])) {
            return ['ok' => false, 'erreur' => $tiers === null ? 'Client introuvable : cherche-le d’abord avec rechercher_tiers.' : 'Il faut la nature et le résumé de l’échange.'];
        }

        $interaction = $tiers->interactions()->create([
            'date' => Carbon::parse($parametres['date'] ?? now()->toDateString()),
            'nature' => $parametres['nature'],
            'resume' => $resume,
            'montant' => isset($parametres['montant']) ? max(0, (int) $parametres['montant']) : null,
            'user_id' => $this->contexte->auteur()?->id,
        ]);
        AuditLog::noter('tiers.echange_note', $interaction, ['tiers' => $tiers->nomAffiche()], 'donalde');

        return ['ok' => true, 'id' => $interaction->id, 'resume' => Tiers::NATURES[$interaction->nature]." noté pour « {$tiers->nomAffiche()} » : {$resume}", 'lien' => route('tiers.show', $tiers)];
    }
}
