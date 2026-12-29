<?php

namespace Modules\Finances\Outils;

use Illuminate\Support\Carbon;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\ContexteOutils;
use Modules\Finances\Enums\Nature;
use Modules\Finances\Enums\Sens;
use Modules\Finances\Models\Compte;
use Modules\Finances\Models\Mouvement;

class ModifierMouvement implements OutilDonalde
{
    public function __construct(private ContexteOutils $contexte, private ValiderMouvement $validation) {}

    public function nom(): string
    {
        return 'modifier_mouvement';
    }

    public function description(): string
    {
        return 'Corrige un mouvement de trésorerie (identifiant obtenu via lister_mouvements) : montant, date, sens, compte, poste, tiers, nature, note. Seuls les champs fournis changent. Le mouvement corrigé redevient « à valider » et sort des soldes jusqu’à la validation : propose de le valider et, sur le « oui », appelle valider_mouvement.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'],
                'montant' => ['type' => 'integer', 'description' => 'FCFA', 'minimum' => 1],
                'date' => ['type' => 'string', 'description' => 'AAAA-MM-JJ'],
                'sens' => ['type' => 'string', 'enum' => array_column(Sens::cases(), 'value')],
                'compte' => ['type' => 'string', 'enum' => array_column(Compte::parDefaut(), 'code')],
                'poste' => ['type' => 'string'],
                'tiers' => ['type' => 'string'],
                'nature' => ['type' => 'string', 'enum' => array_column(Nature::cases(), 'value')],
                'note' => ['type' => 'string'],
            ],
            'required' => ['id'],
        ];
    }

    public function executer(array $parametres): array
    {
        if ($this->contexte->messageUtilisateurId() === null) {
            return ['ok' => false, 'erreur' => 'Un mouvement ne se corrige que sur demande, dans la discussion.'];
        }

        $mouvement = Mouvement::query()->find((int) ($parametres['id'] ?? 0));
        if ($mouvement === null) {
            return ['ok' => false, 'erreur' => 'Mouvement introuvable.'];
        }
        if ($mouvement->transfert !== null) {
            return ['ok' => false, 'erreur' => 'Un transfert ne se corrige pas : supprime-le, puis propose le bon.'];
        }

        $mouvement->fill(array_intersect_key($parametres, array_flip(['sens', 'poste', 'tiers', 'nature', 'note'])));
        if (isset($parametres['montant'])) {
            if ((int) $parametres['montant'] < 1) {
                return ['ok' => false, 'erreur' => 'Le montant doit être positif.'];
            }
            $mouvement->montant = (int) $parametres['montant'];
        }
        if (isset($parametres['date'])) {
            $mouvement->date = Carbon::parse($parametres['date']);
        }
        if (isset($parametres['compte'])) {
            $compte = Compte::query()->where('code', $parametres['compte'])->first();
            if ($compte === null) {
                return ['ok' => false, 'erreur' => 'Compte inconnu.'];
            }
            $mouvement->compte()->associate($compte);
        }
        if (! $mouvement->isDirty()) {
            return ['ok' => false, 'erreur' => 'Rien à changer.'];
        }

        $avant = array_intersect_key($mouvement->getRawOriginal(), $mouvement->getDirty());
        $mouvement->valide = false;
        $mouvement->save();
        AuditLog::noter('mouvement.modifie', $mouvement, ['avant' => $avant, 'apres' => array_intersect_key($mouvement->getAttributes(), $avant)], 'donalde');
        $this->validation->annoncer($mouvement);

        return [
            'ok' => true,
            'resume' => 'Corrigé, à valider : '.$mouvement->load('compte')->enClair().'.',
            'lien' => route('finances.index'),
        ];
    }
}
