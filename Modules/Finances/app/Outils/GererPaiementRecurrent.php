<?php

namespace Modules\Finances\Outils;

use Illuminate\Support\Carbon;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Enums\Pole;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\Fcfa;
use Modules\Finances\Models\Compte;
use Modules\Finances\Models\PaiementRecurrent;

/**
 * Suivi des échéances récurrentes : liste, modification, pause et règlement.
 */
class GererPaiementRecurrent implements OutilDonalde
{
    public function __construct(private ContexteOutils $contexte, private ValiderMouvement $validation) {}

    public function nom(): string
    {
        return 'gerer_paiement_recurrent';
    }

    public function description(): string
    {
        return 'Échéances récurrentes (loyer, scolarité, factures). « lister » donne les identifiants. « modifier » change les seuls champs fournis ; actif à faux met en pause. « regle » note que l’échéance en cours a été payée et passe à la suivante ; si un compte est rattaché, le mouvement correspondant est créé « à valider ». Aucun argent ne bouge. Pour en créer une : ajouter_paiement_recurrent.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => ['type' => 'string', 'enum' => ['lister', 'modifier', 'regle']],
                'id' => ['type' => 'integer', 'description' => 'Obligatoire sauf pour lister'],
                'libelle' => ['type' => 'string'],
                'pole' => ['type' => 'string', 'enum' => array_column(Pole::cases(), 'value')],
                'montant' => ['type' => 'integer', 'description' => 'FCFA', 'minimum' => 1],
                'frequence' => ['type' => 'string', 'enum' => ['mensuelle', 'trimestrielle', 'annuelle']],
                'prochaine_echeance' => ['type' => 'string', 'description' => 'AAAA-MM-JJ ; pour regle : l’échéance payée, telle que renvoyée par lister'],
                'rappel_jours_avant' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 30],
                'compte' => ['type' => 'string', 'enum' => array_column(Compte::parDefaut(), 'code'), 'description' => 'Compte qui paie'],
                'poste' => ['type' => 'string'],
                'actif' => ['type' => 'boolean'],
            ],
            'required' => ['action'],
        ];
    }

    public function executer(array $parametres): array
    {
        if ($parametres['action'] === 'lister') {
            return $this->lister();
        }
        if ($this->contexte->messageUtilisateurId() === null) {
            return ['ok' => false, 'erreur' => 'Une échéance ne se modifie que sur demande, dans la discussion.'];
        }

        $paiement = PaiementRecurrent::query()->find((int) ($parametres['id'] ?? 0));
        if ($paiement === null) {
            return ['ok' => false, 'erreur' => 'Échéance introuvable : appelle d’abord cet outil avec l’action lister.'];
        }

        return $parametres['action'] === 'regle' ? $this->regler($paiement, $parametres['prochaine_echeance'] ?? null) : $this->modifier($paiement, $parametres);
    }

    /**
     * @return array<string, mixed>
     */
    private function lister(): array
    {
        $paiements = PaiementRecurrent::query()->with('compte')->orderByDesc('actif')->orderBy('prochaine_echeance')->get();

        return [
            'ok' => true,
            'resume' => $paiements->count().' échéance(s) récurrente(s).',
            'paiements' => $paiements->map(fn (PaiementRecurrent $p): array => [
                'id' => $p->id,
                'libelle' => $p->libelle,
                'pole' => $p->pole->value,
                'montant' => $p->montant,
                'frequence' => $p->frequence,
                'prochaine_echeance' => $p->prochaine_echeance->toDateString(),
                'rappel_jours_avant' => $p->rappel_jours_avant,
                'compte' => $p->compte?->libelle,
                'actif' => $p->actif,
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $parametres
     * @return array<string, mixed>
     */
    private function modifier(PaiementRecurrent $paiement, array $parametres): array
    {
        if ((int) ($parametres['montant'] ?? 1) < 1) {
            return ['ok' => false, 'erreur' => 'Le montant doit être positif.'];
        }

        $paiement->fill(array_intersect_key($parametres, array_flip(['libelle', 'pole', 'montant', 'frequence', 'poste', 'actif'])));
        if (isset($parametres['prochaine_echeance'])) {
            $paiement->prochaine_echeance = Carbon::parse($parametres['prochaine_echeance']);
        }
        if (isset($parametres['rappel_jours_avant'])) {
            $paiement->rappel_jours_avant = max(0, min(30, (int) $parametres['rappel_jours_avant']));
        }
        if (isset($parametres['compte'])) {
            $paiement->compte_id = Compte::query()->where('code', $parametres['compte'])->value('id');
        }
        $paiement->save();
        AuditLog::noter('paiement.modifie', $paiement, ['champs' => array_keys($paiement->getChanges())], 'donalde');

        return ['ok' => true, 'resume' => sprintf(
            '« %s » : %s, %s, prochaine échéance le %s%s.',
            $paiement->libelle,
            Fcfa::format($paiement->montant),
            $paiement->frequence,
            $paiement->prochaine_echeance->translatedFormat('j F Y'),
            $paiement->actif ? '' : ', en pause',
        ), 'lien' => route('finances.paiements.index')];
    }

    /**
     * @return array<string, mixed>
     */
    private function regler(PaiementRecurrent $paiement, ?string $echeance): array
    {
        // La date évite de sauter une échéance si l'outil est appelé deux fois.
        if ($paiement->prochaine_echeance->toDateString() !== $echeance) {
            return ['ok' => false, 'erreur' => 'L’échéance en cours de « '.$paiement->libelle.' » est le '.$paiement->prochaine_echeance->toDateString().' : redonne cette date dans prochaine_echeance si c’est bien elle qui est payée. Rien n’a été noté.'];
        }

        $mouvement = $paiement->marquerPaye(valide: false);
        AuditLog::noter('paiement.paye', $paiement, ['mouvement' => $mouvement?->id], 'donalde');
        if ($mouvement !== null) {
            $this->validation->annoncer($mouvement);
        }

        return [
            'ok' => true,
            'mouvement_id' => $mouvement?->id,
            'resume' => "« {$paiement->libelle} » noté comme réglé. Prochaine échéance : ".$paiement->prochaine_echeance->translatedFormat('j F Y').'.'.($mouvement ? ' Mouvement créé, à valider.' : ''),
            'lien' => route('finances.paiements.index'),
        ];
    }
}
