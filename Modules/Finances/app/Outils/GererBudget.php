<?php

namespace Modules\Finances\Outils;

use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\Fcfa;
use Modules\Finances\Models\LigneBudget;
use Modules\Finances\Services\Tresorerie;

class GererBudget implements OutilDonalde
{
    public function __construct(private Tresorerie $tresorerie, private ContexteOutils $contexte) {}

    public function nom(): string
    {
        return 'gerer_budget';
    }

    public function description(): string
    {
        return 'Budget mensuel du cabinet ou du perso. « consulter » compare prévu et réalisé par poste, avec l’identifiant des prévisions. « prevoir » enregistre ou remplace la prévision d’un poste (jusqu_au_mois pour la répéter sur plusieurs mois de l’année). Pour en retirer une : supprimer_ligne_budget.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => ['type' => 'string', 'enum' => ['consulter', 'prevoir']],
                'perimetre' => ['type' => 'string', 'enum' => ['cabinet', 'perso']],
                'annee' => ['type' => 'integer', 'description' => 'Par défaut, l’année en cours'],
                'mois' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 12, 'description' => 'Par défaut, le mois en cours'],
                'jusqu_au_mois' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 12],
                'sens' => ['type' => 'string', 'enum' => ['encaissement', 'decaissement']],
                'poste' => ['type' => 'string'],
                'montant_prevu' => ['type' => 'integer', 'description' => 'FCFA', 'minimum' => 0],
            ],
            'required' => ['action', 'perimetre'],
        ];
    }

    public function executer(array $parametres): array
    {
        $perimetre = $parametres['perimetre'] === 'perso' ? 'perso' : 'cabinet';
        $annee = (int) ($parametres['annee'] ?? now()->year);
        $mois = (int) ($parametres['mois'] ?? now()->month);
        if ($annee < 2020 || $annee > 2100 || $mois < 1 || $mois > 12) {
            return ['ok' => false, 'erreur' => 'Période invalide.'];
        }

        if ($parametres['action'] === 'consulter') {
            return $this->consulter($perimetre, $annee, $mois);
        }
        if ($this->contexte->messageUtilisateurId() === null) {
            return ['ok' => false, 'erreur' => 'Le budget ne se modifie que sur demande, dans la discussion.'];
        }

        $poste = trim((string) ($parametres['poste'] ?? ''));
        $sens = (string) ($parametres['sens'] ?? '');
        $fin = max($mois, min(12, (int) ($parametres['jusqu_au_mois'] ?? $mois)));
        if ($poste === '' || ! in_array($sens, ['encaissement', 'decaissement'], true) || ! isset($parametres['montant_prevu']) || (int) $parametres['montant_prevu'] < 0) {
            return ['ok' => false, 'erreur' => 'Il faut le sens, le poste et le montant prévu.'];
        }

        foreach (range($mois, $fin) as $m) {
            $ligne = LigneBudget::query()->updateOrCreate(
                ['perimetre' => $perimetre, 'annee' => $annee, 'mois' => $m, 'sens' => $sens, 'poste' => mb_substr($poste, 0, 255)],
                ['montant_prevu' => (int) $parametres['montant_prevu']],
            );
            AuditLog::noter('budget.ligne', $ligne, ['montant' => $ligne->montant_prevu], 'donalde');
        }

        return [
            'ok' => true,
            'resume' => "Budget {$perimetre}, « {$poste} » : ".Fcfa::format((int) $parametres['montant_prevu']).($fin > $mois ? " par mois, de {$mois}/{$annee} à {$fin}/{$annee}." : " pour {$mois}/{$annee}."),
            'lien' => route('finances.budget.index', compact('perimetre', 'annee', 'mois')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function consulter(string $perimetre, int $annee, int $mois): array
    {
        $ids = LigneBudget::query()->where(compact('perimetre', 'annee', 'mois'))->get()->mapWithKeys(fn (LigneBudget $l): array => [$l->sens.'|'.$l->poste => $l->id]);
        $lignes = $this->tresorerie->executionBudget($perimetre, $annee, $mois);

        return [
            'ok' => true,
            'resume' => $lignes->isEmpty() ? "Aucune prévision ni dépense pour {$mois}/{$annee}." : "Budget {$perimetre} de {$mois}/{$annee} : ".$lignes->count().' poste(s).',
            'lignes' => $lignes->map(fn (array $l): array => $l + ['id' => $ids[$l['sens'].'|'.$l['poste']] ?? null])->all(),
        ];
    }
}
