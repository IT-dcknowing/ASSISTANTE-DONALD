<?php

namespace Modules\Reunions\Veille;

use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Support\ActionProposee;
use Modules\Core\Support\PointAttention;
use Modules\Reunions\Enums\StatutReunion;
use Modules\Reunions\Models\Reunion;

/**
 * Comptes rendus dont les actions n'ont pas encore été transformées en tâches (cahier §21).
 */
class ReunionsASuivre implements SourceDePoints
{
    public function points(): iterable
    {
        $reunions = Reunion::query()->where('statut', StatutReunion::Terminee)
            ->whereNull('taches_creees_at')
            ->where('debut_at', '>=', now()->subDays(30))
            ->latest('debut_at')->limit(15)->get();

        foreach ($reunions as $reunion) {
            $actions = $reunion->actions();
            if ($actions === []) {
                continue;
            }

            $nombre = count($actions);

            yield new PointAttention(
                cle: "reunion:{$reunion->id}",
                titre: "Réunion « {$reunion->titre} » : {$nombre} action".($nombre > 1 ? 's' : '').' à lancer',
                lien: route('reunions.show', $reunion),
                detail: 'Du '.$reunion->debut_at->translatedFormat('l j F').', compte rendu prêt',
                rappelDes: ($reunion->rapport_at ?? $reunion->debut_at)->copy()->addDay(),
                actions: [new ActionProposee(
                    'taches',
                    $nombre > 1 ? "Créer les {$nombre} tâches" : 'Créer la tâche',
                    fn (): array => ['ok' => true, 'resume' => $reunion->creerTaches().' tâche(s) créée(s) à partir du compte rendu.'],
                    'tache',
                    collect($actions)->map(fn (array $a): string => '• '.$a['quoi'].(filled($a['qui'] ?? null) ? ' ('.$a['qui'].')' : '').(filled($a['echeance'] ?? null) ? ', '.$a['echeance'] : ''))->join("\n"),
                )],
            );
        }
    }
}
