<?php

namespace Modules\Finances\Outils;

use Illuminate\Support\Carbon;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Models\AuditLog;
use Modules\Finances\Models\Compte;
use Modules\Finances\Services\Tresorerie;

class ProposerTransfert implements OutilDonalde
{
    public function __construct(private Tresorerie $tresorerie, private ValiderMouvement $validation) {}

    public function nom(): string
    {
        return 'proposer_transfert';
    }

    public function description(): string
    {
        return 'Note un transfert déjà fait entre deux comptes du même périmètre (« j’ai déposé 200 000 de la caisse cabinet à la BOA »). C’est une écriture de suivi : aucun argent ne bouge. Elle reste « à valider » : propose de la valider et, sur le « oui », appelle valider_mouvement. Entre cabinet et perso, ce n’est pas un transfert.';
    }

    public function schema(): array
    {
        $codes = array_column(Compte::parDefaut(), 'code');

        return [
            'type' => 'object',
            'properties' => [
                'depuis' => ['type' => 'string', 'enum' => $codes],
                'vers' => ['type' => 'string', 'enum' => $codes],
                'montant' => ['type' => 'integer', 'description' => 'FCFA', 'minimum' => 1],
                'date' => ['type' => 'string', 'description' => 'AAAA-MM-JJ, par défaut aujourd’hui'],
                'note' => ['type' => 'string'],
            ],
            'required' => ['depuis', 'vers', 'montant'],
        ];
    }

    public function executer(array $parametres): array
    {
        $comptes = Compte::query()->whereIn('code', [$parametres['depuis'], $parametres['vers']])->get()->keyBy('code');
        $source = $comptes->get($parametres['depuis']);
        $destination = $comptes->get($parametres['vers']);

        if ($source === null || $destination === null || $source->is($destination) || (int) $parametres['montant'] < 1) {
            return ['ok' => false, 'erreur' => 'Il faut deux comptes différents et un montant positif.'];
        }
        if ($source->perimetre !== $destination->perimetre) {
            return ['ok' => false, 'erreur' => 'Un transfert reste dans le même périmètre. Entre cabinet et perso, il s’agit d’un tirage, à saisir dans l’écran Finances.'];
        }

        [$sortie] = $this->tresorerie->transfert($source, $destination, (int) $parametres['montant'], Carbon::parse($parametres['date'] ?? now()->toDateString()), $parametres['note'] ?? null, valide: false);
        AuditLog::noter('transfert.propose', $sortie, ['montant' => $sortie->montant, 'vers' => $destination->code], 'donalde');
        $this->validation->annoncer($sortie);

        return ['ok' => true, 'id' => $sortie->id, 'resume' => 'Noté, à valider : '.$sortie->load('compte')->enClair().'.', 'lien' => route('finances.index')];
    }
}
