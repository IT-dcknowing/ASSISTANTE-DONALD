<?php

namespace Modules\Rituels\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\Core\Models\AuditLog;
use Modules\Courriels\Models\Courriel;
use Modules\Documents\Models\Document;
use Modules\Messages\Models\Envoi;
use Modules\PlanDeMatch\Models\Changement;
use Modules\PlanDeMatch\Models\Objectif;
use Modules\PlanDeMatch\Models\Projet;
use Modules\PlanDeMatch\Models\Routine;
use Modules\Reunions\Services\ReunionsDuJour;
use Modules\Taches\Enums\StatutTache;
use Modules\Taches\Models\Tache;
use Modules\Tiers\Models\Mission;
use Modules\Travaux\Enums\StatutTravail;
use Modules\Travaux\Models\Travail;

/**
 * Ce qui a été fait et ce qui reste sur une période, hors mails : tâches, plans
 * d'action, réunions, échéances des clients, habitudes, travaux rendus. Tout vient
 * de ce qui est déjà enregistré : rien n'est relu, déduit ni estimé.
 */
class BilanDesActions
{
    /** Forme d'une période sans rien ; complète aussi un bilan enregistré avant ces rubriques. */
    public const VIDE = [
        'taches_faites' => [], 'taches_ouvertes' => [], 'taches_creees' => 0, 'taches_reportees' => 0,
        'projets' => [], 'objectifs' => [], 'habitudes' => [], 'missions' => [], 'reunions' => [], 'travaux' => [], 'aussi' => [],
    ];

    public function __construct(private ReunionsDuJour $reunions) {}

    /**
     * @return array<string, mixed> forme de {@see VIDE}
     */
    public function faits(Carbon $debut, Carbon $fin): array
    {
        return [
            'taches_faites' => Tache::query()->where('statut', StatutTache::Faite)->whereBetween('terminee_at', [$debut, $fin])->orderBy('terminee_at')->get()
                ->map(fn (Tache $t): array => ['titre' => $t->titre, 'pole' => $t->pole->court(), 'le' => $t->terminee_at?->toDateString()])->all(),
            'taches_ouvertes' => Tache::query()->ouvertes()->orderByRaw('echeance_at is null')->orderBy('echeance_at')->get()
                ->map(fn (Tache $t): array => ['titre' => $t->titre, 'pole' => $t->pole->court(), 'le' => $t->echeance_at?->toDateString(), 'retard' => $t->estEnRetard()])->all(),
            'taches_creees' => Tache::query()->whereBetween('created_at', [$debut, $fin])->count(),
            'taches_reportees' => $this->reportees($debut, $fin),
            'projets' => $this->projets($debut, $fin),
            'objectifs' => $this->objectifs($debut, $fin),
            'habitudes' => $this->habitudes($debut, $fin),
            'missions' => $this->missions($debut, $fin),
            'reunions' => $this->reunions->tenues($debut, $fin),
            'travaux' => Travail::query()->where('statut', StatutTravail::Termine)->whereBetween('fin_at', [$debut, $fin])->orderBy('fin_at')->get()
                ->map(fn (Travail $t): array => ['titre' => $t->titre, 'le' => $t->fin_at?->toDateString()])->all(),
            'aussi' => $this->aussi($debut, $fin),
        ];
    }

    /**
     * Y a-t-il eu quelque chose à raconter, mails compris ?
     */
    public function existe(Carbon $debut, Carbon $fin): bool
    {
        return Courriel::query()->whereBetween('recu_le', [$debut, $fin])->exists()
            || Tache::query()->where(fn (Builder $q) => $q->whereBetween('created_at', [$debut, $fin])->orWhereBetween('terminee_at', [$debut, $fin]))->exists()
            || Projet::query()->whereBetween('updated_at', [$debut, $fin])->exists()
            || $this->reunions->tenues($debut, $fin) !== []
            || Travail::query()->whereBetween('fin_at', [$debut, $fin])->exists()
            || Envoi::query()->whereBetween('envoye_le', [$debut, $fin])->exists();
    }

    /**
     * Les mêmes faits en phrases courtes, pour la synthèse écrite.
     *
     * @param  array<string, mixed>  $c
     * @return list<string>
     */
    public static function enLignes(array $c, int $maximum = 60): array
    {
        $c += self::VIDE;
        $le = fn (?string $date): string => $date === null ? '' : ', le '.Carbon::parse($date)->translatedFormat('j F');
        $prendre = fn (string $genre, array $elements, callable $ligne): array => array_map(fn (array $e): string => "{$genre} : ".Str::limit($ligne($e), 260), array_slice($elements, 0, $maximum));

        return [
            ...$prendre('Tâche faite', $c['taches_faites'], fn (array $t): string => $t['titre'].$le($t['le'])),
            ...$prendre('Tâche en retard', array_values(array_filter($c['taches_ouvertes'], fn (array $t): bool => $t['retard'])), fn (array $t): string => $t['titre'].', prévue'.$le($t['le'])),
            ...$prendre('Tâche à faire', array_values(array_filter($c['taches_ouvertes'], fn (array $t): bool => ! $t['retard'])), fn (array $t): string => $t['titre'].($t['le'] === null ? ', sans date' : ', prévue'.$le($t['le']))),
            ...$prendre('Projet', $c['projets'], fn (array $p): string => $p['titre'].' ('.mb_strtolower($p['etat']).')'.($p['suite'] === null ? '' : ', prochaine action : '.$p['suite'].($p['retard'] ? ', dépassée' : ', prévue').$le($p['suite_le']))),
            ...$prendre('Objectif', $c['objectifs'], fn (array $o): string => $o['titre'].' ('.mb_strtolower($o['etat']).')'),
            ...$prendre('Échéance client traitée', $c['missions'], fn (array $m): string => $m['client'].', '.$m['titre'].$le($m['le'])),
            ...$prendre('Réunion', $c['reunions'], fn (array $r): string => $r['titre'].$le($r['le']).($r['decisions'] === [] ? '' : ', décidé : '.implode(' ; ', $r['decisions']))),
            ...$prendre('Travail rendu par Donalde', $c['travaux'], fn (array $t): string => $t['titre'].$le($t['le'])),
            ...$prendre('Habitude', $c['habitudes'], fn (array $h): string => "{$h['titre']}, tenue {$h['tenus']} jour(s) sur {$h['prevus']}"),
        ];
    }

    private function reportees(Carbon $debut, Carbon $fin): int
    {
        return AuditLog::query()->depuisRemiseANeuf()->whereIn('action', ['tache.reportee', 'tache.modifiee'])->whereBetween('created_at', [$debut, $fin])->get()
            ->filter(fn (AuditLog $a): bool => $a->action === 'tache.reportee' || filled($a->details['reporter_a'] ?? null))
            ->pluck('cible_id')->unique()->count();
    }

    /**
     * Projets actifs, et ceux dont l'état a changé pendant la période.
     *
     * @return list<array{titre: string, pole: string, etat: string, fini: bool, suite: ?string, suite_le: ?string, retard: bool}>
     */
    private function projets(Carbon $debut, Carbon $fin): array
    {
        return Projet::query()->where(fn (Builder $q) => $q->where('etat', 'actif')->orWhereIn('id', $this->changes(Projet::class, $debut, $fin)))->orderBy('intitule')->get()
            ->map(fn (Projet $p): array => [
                'titre' => $p->intitule, 'pole' => $p->pole->court(), 'etat' => Projet::ETATS[$p->etat] ?? $p->etat, 'fini' => $p->etat === 'termine',
                'suite' => $p->etat === 'actif' && filled($p->prochaine_action) ? $p->prochaine_action : null,
                'suite_le' => $p->etat === 'actif' ? $p->prochaine_action_le?->toDateString() : null,
                'retard' => $p->signal() === 'rouge',
            ])->sortBy('fini', descending: true)->values()->all();
    }

    /**
     * @return list<array{titre: string, pole: string, etat: string, fini: bool, avant: ?string}>
     */
    private function objectifs(Carbon $debut, Carbon $fin): array
    {
        return Objectif::query()->where(fn (Builder $q) => $q->where('etat', 'en_cours')->orWhereIn('id', $this->changes(Objectif::class, $debut, $fin)))->orderBy('intitule')->get()
            ->map(fn (Objectif $o): array => [
                'titre' => $o->intitule, 'pole' => $o->pole->court(), 'etat' => Objectif::ETATS[$o->etat] ?? $o->etat, 'fini' => $o->etat === 'atteint', 'avant' => $o->echeance?->toDateString(),
            ])->sortBy('fini', descending: true)->values()->all();
    }

    /**
     * @param  class-string<Model>  $modele
     * @return list<int>
     */
    private function changes(string $modele, Carbon $debut, Carbon $fin): array
    {
        return Changement::query()->where('element_type', (new $modele)->getMorphClass())->where('champ', 'etat')->whereBetween('created_at', [$debut, $fin])->distinct()->pluck('element_id')->all();
    }

    /**
     * @return list<array{titre: string, tenus: int, prevus: int}>
     */
    private function habitudes(Carbon $debut, Carbon $fin): array
    {
        $jusqua = $fin->copy()->min(now());

        return Routine::query()->with(['pointages' => fn ($q) => $q->where('fait', true)->whereBetween('jour', [$debut->toDateString(), $fin->toDateString()])])->orderBy('intitule')->get()
            ->map(function (Routine $r) use ($debut, $jusqua): array {
                $prevus = 0;
                for ($jour = $debut->copy()->max($r->created_at?->copy()->startOfDay() ?? $debut); $jour->lte($jusqua); $jour->addDay()) {
                    $prevus += $r->estPrevueLe($jour) ? 1 : 0;
                }

                return ['titre' => $r->intitule, 'tenus' => $r->pointages->count(), 'prevus' => max($prevus, $r->pointages->count())];
            })->where('prevus', '>', 0)->values()->all();
    }

    /**
     * @return list<array{client: string, titre: string, le: ?string}>
     */
    private function missions(Carbon $debut, Carbon $fin): array
    {
        $traitees = AuditLog::query()->depuisRemiseANeuf()->where('action', 'mission.echeance_traitee')->whereBetween('created_at', [$debut, $fin])->orderBy('created_at')->get(['id', 'cible_id', 'created_at']);
        $missions = Mission::query()->with('tiers:id,raison_sociale,sigle')->findMany($traitees->pluck('cible_id')->unique())->keyBy('id');

        return $traitees->filter(fn (AuditLog $a): bool => $missions->has($a->cible_id))
            ->map(fn (AuditLog $a): array => ['client' => $missions[$a->cible_id]->tiers->nomAffiche(), 'titre' => $missions[$a->cible_id]->titre(), 'le' => $a->created_at?->toDateString()])->values()->all();
    }

    /**
     * Le reste, compté seulement : les noms et les objets peuvent venir de tiers.
     *
     * @return list<string>
     */
    private function aussi(Carbon $debut, Carbon $fin): array
    {
        $gestes = AuditLog::query()->depuisRemiseANeuf()->whereIn('action', array_keys(BilanDuJour::GESTES))->whereNotIn('action', ['tache.creee', 'projet.cree'])->whereBetween('created_at', [$debut, $fin])->toBase()->select('action')->selectRaw('count(*) as n')->groupBy('action')->pluck('n', 'action');

        return Collection::make([
            BilanDuJour::accorder(Envoi::query()->whereBetween('envoye_le', [$debut, $fin])->count(), 'message envoyé', 'messages envoyés'),
            BilanDuJour::accorder(Document::query()->whereBetween('arrive_le', [$debut, $fin])->count(), 'document rangé', 'documents rangés'),
            ...array_map(fn (string $action, array $mots): string => BilanDuJour::accorder((int) $gestes->get($action, 0), ...$mots), array_keys(BilanDuJour::GESTES), BilanDuJour::GESTES),
        ])->filter()->values()->all();
    }
}
