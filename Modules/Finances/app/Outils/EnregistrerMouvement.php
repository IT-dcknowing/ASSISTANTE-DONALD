<?php

namespace Modules\Finances\Outils;

use Illuminate\Support\Carbon;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Models\AuditLog;
use Modules\Finances\Enums\Nature;
use Modules\Finances\Enums\Postes;
use Modules\Finances\Models\Compte;
use Modules\Finances\Models\Mouvement;

class EnregistrerMouvement implements OutilDonalde
{
    public function __construct(private ValiderMouvement $validation) {}

    public function nom(): string
    {
        return 'proposer_mouvement';
    }

    public function description(): string
    {
        $postes = 'Cabinet : '.implode(', ', Postes::pour('cabinet')).'. Perso : '.implode(', ', Postes::pour('perso')).'.';

        return "Propose un mouvement de trésorerie en FCFA (« J'ai payé 25 000 de carburant en caisse »). Choisis le compte (caisse_cabinet, banque_boa, caisse_perso, banque_perso), le poste et la nature. Le mouvement reste « à valider » : propose de le valider ; sur le « oui » de l'utilisateur, appelle valider_mouvement. Postes : {$postes}";
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'compte' => ['type' => 'string', 'enum' => array_column(Compte::parDefaut(), 'code')],
                'sens' => ['type' => 'string', 'enum' => ['encaissement', 'decaissement']],
                'montant' => ['type' => 'integer', 'description' => 'Montant en FCFA'],
                'poste' => ['type' => 'string'],
                'tiers' => ['type' => 'string'],
                'nature' => ['type' => 'string', 'enum' => array_column(Nature::cases(), 'value')],
                'date' => ['type' => 'string', 'description' => "AAAA-MM-JJ, par défaut aujourd'hui"],
            ],
            'required' => ['compte', 'sens', 'montant'],
        ];
    }

    public function executer(array $parametres): array
    {
        $compte = Compte::query()->where('code', $parametres['compte'])->first();
        if (! $compte) {
            return ['ok' => false, 'erreur' => 'Compte inconnu. Les quatre comptes doivent être créés (php artisan module:seed Finances).'];
        }

        $mouvement = Mouvement::query()->create([
            'compte_id' => $compte->id,
            'date' => Carbon::parse($parametres['date'] ?? now()->toDateString())->toDateString(),
            'sens' => $parametres['sens'],
            'montant' => abs((int) $parametres['montant']),
            'poste' => $parametres['poste'] ?? null,
            'tiers' => $parametres['tiers'] ?? null,
            'nature' => $parametres['nature'] ?? Nature::Operation->value,
            'valide' => false,
        ]);

        AuditLog::noter('mouvement.propose', $mouvement, $parametres, 'donalde');
        $this->validation->annoncer($mouvement);

        return [
            'ok' => true,
            'id' => $mouvement->id,
            'a_valider' => true,
            'resume' => 'Noté, à valider : '.$mouvement->load('compte')->enClair().'.',
            'lien' => route('finances.index'),
        ];
    }
}
