<?php

namespace Modules\Integrations\Veille;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Support\ActionProposee;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\PointAttention;
use Modules\Integrations\Services\SuiviEquipe;

/**
 * Ce que l'équipe laisse en attente dans TASKFLOW, lu dans la dernière relève.
 */
class EquipeASuivre implements SourceDePoints
{
    public function __construct(private SuiviEquipe $suivi, private ContexteOutils $contexte) {}

    public function points(): iterable
    {
        if (! $this->suivi->estConfigure()) {
            return;
        }

        $lien = route('integrations.equipe');

        if (($panne = $this->suivi->panne()) !== null) {
            $depuis = Carbon::parse($panne['depuis']);
            yield new PointAttention(
                cle: 'equipe:panne:'.$depuis->toDateString(),
                titre: 'Le suivi de l’équipe est interrompu',
                lien: $lien,
                detail: "TASKFLOW ne répond plus depuis le {$depuis->translatedFormat('j F à H\hi')} : {$panne['raison']}.",
                haute: true,
                rappelDes: $depuis->copy()->addHours(3),
                discret: 'Le suivi de l’équipe est interrompu',
            );
        }

        $donnees = $this->suivi->semaine()?->donnees;
        if ($donnees === null) {
            return;
        }

        foreach (array_slice($donnees['employes'], 0, 30) as $employe) {
            $retards = collect($employe['en_retard']);
            if ($retards->isEmpty()) {
                continue;
            }

            $soi = $employe['soi'] ?? false;
            $pire = (int) $retards->max('jours_retard');
            yield new PointAttention(
                // Une nouvelle tâche en retard fait revenir le point.
                cle: "equipe:{$employe['id']}:".substr(md5($retards->pluck('id')->sort()->join(',')), 0, 12),
                titre: ($soi ? 'Vous' : $employe['nom'])." : {$retards->count()} tâche(s) en retard dans TASKFLOW",
                lien: $lien.'#employe-'.$employe['id'],
                detail: $retards->take(3)->map(fn (array $t): string => Str::limit($t['titre'], 70)." ({$t['jours_retard']} j)")->join(', ').($retards->count() > 3 ? '…' : ''),
                haute: $pire >= 7,
                rappelDes: now(),
                actions: $employe['actif'] && ! $soi && $this->suivi->peutRelancer() ? [new ActionProposee(
                    'relancer',
                    'Relancer dans TASKFLOW',
                    fn (): array => $this->relancer($employe['id'], $employe['nom']),
                    'envoyer',
                    $this->suivi->texteRelance($employe),
                    clot: false,
                )] : [],
                discret: $soi ? 'Vous avez des tâches en retard' : 'Un collaborateur a des tâches en retard',
            );
        }

        $aValider = collect($donnees['employes'])->flatMap(fn (array $e): array => $e['a_valider'])->unique('id');
        if ($aValider->isNotEmpty()) {
            yield new PointAttention(
                cle: 'equipe:validation:'.substr(md5($aValider->pluck('id')->sort()->join(',')), 0, 12),
                titre: "{$aValider->count()} tâche(s) de l’équipe attendent une validation",
                lien: $lien,
                detail: $aValider->take(3)->map(fn (array $t): string => Str::limit($t['titre'], 70))->join(', ').($aValider->count() > 3 ? '…' : ''),
                rappelDes: now(),
                discret: 'Des tâches de l’équipe attendent une validation',
            );
        }
    }

    /**
     * À l'écran, le clic du propriétaire est l'ordre. Dans la discussion, il est relu
     * dans ce qu'il a écrit : le modèle ne relance personne de lui-même.
     *
     * @return array{ok: bool, resume?: string, message?: string}
     */
    private function relancer(int $employeId, string $nom): array
    {
        if ($this->contexte->messageUtilisateurId() !== null) {
            $ordre = $this->contexte->ordreDuProprietaire();
            if ($ordre === null || ! ($ordre->demandeRelance($nom) || $ordre->confirmeEnvoi())) {
                return ['ok' => false, 'message' => 'Rien n’est parti. Montre le message proposé et demande « Je l’envoie ? ».'];
            }
        } elseif (auth()->user()?->can('suivre') !== true) {
            return ['ok' => false, 'message' => 'Seul le propriétaire peut relancer l’équipe.'];
        }

        return $this->suivi->relancer($employeId);
    }
}
