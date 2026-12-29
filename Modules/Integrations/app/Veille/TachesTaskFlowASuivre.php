<?php

namespace Modules\Integrations\Veille;

use Illuminate\Support\Str;
use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Support\ActionProposee;
use Modules\Core\Support\PointAttention;
use Modules\Integrations\Models\TacheTaskFlow;
use Modules\Integrations\Services\TachesDesDeuxCotes;

/**
 * Tâches où Donalde et TASKFLOW ne peuvent pas s'accorder sans une décision.
 */
class TachesTaskFlowASuivre implements SourceDePoints
{
    public function __construct(private TachesDesDeuxCotes $deuxCotes) {}

    public function points(): iterable
    {
        $liens = TacheTaskFlow::query()->whereIn('etat', [TacheTaskFlow::DISPARUE, TacheTaskFlow::REFUSEE])
            ->whereHas('tache', fn ($r) => $r->withoutTrashed())->with('tache')->orderBy('id')->limit(20)->get();

        foreach ($liens as $lien) {
            $titre = Str::limit($lien->tache->titre, 80);
            $garder = new ActionProposee('garder', 'La garder dans Donalde', function () use ($lien, $titre): array {
                $this->deuxCotes->garderIci($lien);

                return ['ok' => true, 'resume' => "« {$titre} » reste dans Donalde seulement."];
            });
            $renvoyer = new ActionProposee('renvoyer', 'La remettre dans TaskFlow', function () use ($lien, $titre): array {
                $this->deuxCotes->renvoyer($lien);

                return ['ok' => true, 'resume' => "« {$titre} » repart dans TaskFlow dans la minute."];
            }, 'envoyer');

            yield $lien->etat === TacheTaskFlow::DISPARUE
                ? new PointAttention(
                    cle: "taskflow:disparue:{$lien->id}",
                    titre: "« {$titre} » n’est plus dans TaskFlow",
                    lien: route('taches.edit', $lien->tache_id),
                    detail: 'Elle est toujours dans Donalde. Gardez-la ici, remettez-la, ou supprimez-la.',
                    actions: [$garder, $renvoyer],
                    discret: 'Une tâche n’est plus dans TaskFlow',
                )
                : new PointAttention(
                    cle: "taskflow:refusee:{$lien->id}:{$lien->updated_at->timestamp}",
                    titre: "« {$titre} » n’est pas encore dans TaskFlow",
                    lien: route('taches.edit', $lien->tache_id),
                    detail: $lien->erreur.'. Dites à Donalde à qui la confier.',
                    rappelDes: now(),
                    actions: [$garder],
                    discret: 'Une tâche attend une précision pour TaskFlow',
                );
        }
    }
}
