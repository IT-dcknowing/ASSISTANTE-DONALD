<?php

namespace Donalde\Suite;

use App\Services\PointageHorsSiteService;
use Illuminate\Database\Eloquent\Builder;
use Modules\Time\Models\PointageHorsSite;
use RuntimeException;

/** GP Flow : les pointages hors site, en plus de la partie commune. Aucune position GPS ne sort. */
class Gpflow extends AccesRh
{
    private const ETATS = ['pending' => 'en_attente', 'approved' => 'valide', 'refused' => 'refuse'];

    public function horsSite(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + ['state' => ['nullable', 'in:pending,approved,refused'], 'page' => ['nullable', 'integer']]);
        $requete = $this->requeteHorsSite()->where('company_id', $entreprise)
            ->when($d['state'] ?? null, fn (Builder $r, string $etat) => $r->where('status', self::ETATS[$etat]))->orderByDesc('pointed_at');

        return $this->paginer($requete, $d, fn (PointageHorsSite $p): array => $this->resumeHorsSite($p)) + ['company' => $this->libelleEntreprise($entreprise)];
    }

    public function unHorsSite(string $id, array $donnees): array
    {
        return ['data' => $this->resumeHorsSite($this->requeteHorsSite()->findOrFail((int) $id))];
    }

    public function deciderHorsSite(string $id, array $donnees): array
    {
        $d = $this->valider($donnees, ['decision' => ['required', 'in:approve,refuse'], 'comment' => ['required_if:decision,refuse', 'nullable', 'string', 'max:500']]);
        $pointage = $this->requeteHorsSite()->findOrFail((int) $id);
        $service = app(PointageHorsSiteService::class);
        if (! $service->canDecide($this->compte, $pointage)) {
            throw new Refus('Ce pointage n’est pas confié au compte relié.', 403);
        }
        try {
            $service->decide($pointage, $this->compte, $d['decision'] === 'approve', $d['comment'] ?? null);
        } catch (RuntimeException $exception) {
            // Déjà traité par quelqu'un d'autre : la phrase vient de GP Flow.
            throw new Refus(get_class($exception) === RuntimeException::class ? $exception->getMessage() : throw $exception, 409);
        }

        return $this->unHorsSite($id, []);
    }

    private function requeteHorsSite(): Builder
    {
        if (! class_exists(PointageHorsSite::class) || ! PointageHorsSite::tableExiste()) {
            throw new Refus('Les pointages hors site ne sont pas installés dans ce GP Flow.', 404);
        }

        return PointageHorsSite::query()->whereIn('company_id', $this->visibles()->select('id'))->with(['employee', 'validator', 'decidedBy']);
    }

    private function resumeHorsSite(PointageHorsSite $p): array
    {
        return [
            'id' => $p->id, 'employe' => $p->employee?->name, 'type' => $p->libelleType(), 'le' => $p->pointed_at?->format('Y-m-d H:i'), 'motif' => $p->motif,
            'etat' => $p->libelleStatut(), 'confie_a' => $p->validator?->name, 'decide_par' => $p->decidedBy?->name, 'decide_le' => $p->decided_at?->format('Y-m-d H:i'), 'commentaire' => $p->decision_comment,
        ];
    }
}
