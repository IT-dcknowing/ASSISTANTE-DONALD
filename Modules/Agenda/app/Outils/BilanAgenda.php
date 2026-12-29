<?php

namespace Modules\Agenda\Outils;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Agenda\Models\Evenement;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Models\AuditLog;

/**
 * Recense ce qui a eu lieu dans l'agenda et ce que Donalde y a fait.
 */
class BilanAgenda implements OutilDonalde
{
    private const ACTIONS = ['evenement.cree' => 'ajouté', 'evenement.modifie' => 'modifié', 'evenement.supprime' => 'supprimé', 'tache.planifiee' => 'tâche placée'];

    public function nom(): string
    {
        return 'bilan_agenda';
    }

    public function description(): string
    {
        return 'Recense l’agenda passé et ce que tu y as fait toi-même : rendez-vous qui ont eu lieu, temps par pôle, ce qui reste à venir sur la période, et tes ajouts, déplacements et suppressions (« qu’est-ce que j’ai fait ce mois-ci ? », « qu’as-tu déjà mis dans mon agenda ? »). Par défaut : les 7 derniers jours. Pour les tâches terminées, complète avec lister_taches (statut terminees). Un titre marqué « externe » a été écrit par un tiers.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'du' => ['type' => 'string', 'description' => 'AAAA-MM-JJ'],
                'au' => ['type' => 'string', 'description' => 'AAAA-MM-JJ, par défaut aujourd’hui'],
            ],
        ];
    }

    public function executer(array $parametres): array
    {
        $du = Carbon::parse($parametres['du'] ?? today()->subDays(6)->toDateString())->startOfDay();
        $au = Carbon::parse($parametres['au'] ?? today()->toDateString())->endOfDay();

        $evenements = Evenement::query()->entre($du, $au)->get();
        [$passes, $aVenir] = $evenements->partition(fn (Evenement $e): bool => $e->finEffective()->isPast());
        $actions = AuditLog::query()->depuisRemiseANeuf()->where('acteur', 'donalde')->whereIn('action', array_keys(self::ACTIONS))
            ->whereBetween('created_at', [$du, $au])->latest('id')->limit(100)->get();

        return [
            'ok' => true,
            'resume' => "Du {$du->format('d/m')} au {$au->format('d/m')} : {$passes->count()} rendez-vous passé(s), {$aVenir->count()} à venir, {$actions->count()} action(s) de Donalde dans l’agenda.",
            'heures_par_pole' => $passes->where('toute_journee', false)->groupBy(fn (Evenement $e): string => $e->pole->court())
                ->map(fn (Collection $groupe): float => round($groupe->sum(fn (Evenement $e): float => $e->debut_at->diffInMinutes($e->finEffective())) / 60, 1))->all(),
            'passes' => $passes->take(-100)->map($this->ligne(...))->values()->all(),
            'a_venir' => $aVenir->take(50)->map($this->ligne(...))->values()->all(),
            'actions_de_donalde' => $actions->map(fn (AuditLog $a): array => [
                'le' => $a->created_at->format('d/m/Y H:i'),
                'action' => self::ACTIONS[$a->action],
                'titre' => $a->details['titre'] ?? null,
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ligne(Evenement $evenement): array
    {
        return [
            'id' => $evenement->id,
            'titre' => $evenement->titre,
            'pole' => $evenement->pole->value,
            'debut' => $evenement->debut_at->toIso8601String(),
            'fin' => $evenement->finEffective()->toIso8601String(),
            'tache_planifiee' => $evenement->tache_id,
            'externe' => $evenement->source === Evenement::SOURCE_INVITATION,
        ];
    }
}
