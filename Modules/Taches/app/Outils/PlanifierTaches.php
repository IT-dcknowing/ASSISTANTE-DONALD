<?php

namespace Modules\Taches\Outils;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Agenda\Models\Evenement;
use Modules\Agenda\Services\CreneauxLibres;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Models\AuditLog;
use Modules\Taches\Models\Tache;

/**
 * Place des tâches dans l'agenda, sur demande : aux heures dites, ou dans les
 * premiers trous. Une tâche déjà placée est déplacée, pas doublée. Ces
 * créneaux sont de vrais rendez-vous : le plan du jour automatique n'y touche pas.
 */
class PlanifierTaches implements OutilDonalde
{
    private const DUREE = 60;

    private const SOURCE = 'donalde';

    public function __construct(private CreneauxLibres $creneaux) {}

    public function nom(): string
    {
        return 'planifier_taches';
    }

    public function description(): string
    {
        return 'Place directement des tâches dans l’agenda (« organise ma semaine », « bloque-moi deux heures pour le rapport SOTRA »). Identifiants obtenus via lister_taches ou creer_tache ; pour une chose nouvelle, crée d’abord la tâche. Sans heure de début, l’outil prend les premiers trous de la période, les tâches les plus prioritaires d’abord et avant leur échéance. Une tâche déjà placée est déplacée ; répète son id pour plusieurs séances. Rends compte de ce qui est placé et de ce qui n’a pas trouvé de place.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'taches' => [
                    'type' => 'array',
                    'minItems' => 1,
                    'maxItems' => 30,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'debut' => ['type' => 'string', 'description' => 'Date et heure ISO 8601 si l’utilisateur l’a fixée ; sinon, laisse l’outil choisir'],
                            'duree_minutes' => ['type' => 'integer', 'minimum' => 10, 'maximum' => 600, 'description' => 'Par défaut 60'],
                        ],
                        'required' => ['id'],
                    ],
                ],
                'du' => ['type' => 'string', 'description' => 'AAAA-MM-JJ, par défaut aujourd’hui'],
                'au' => ['type' => 'string', 'description' => 'AAAA-MM-JJ, par défaut 7 jours'],
                'de' => ['type' => 'string', 'description' => 'Heure la plus tôt, HH:MM (08:00 par défaut)'],
                'a' => ['type' => 'string', 'description' => 'Heure la plus tard, HH:MM (18:00 par défaut)'],
                'dimanche' => ['type' => 'boolean'],
            ],
            'required' => ['taches'],
        ];
    }

    public function executer(array $parametres): array
    {
        $demandes = collect((array) ($parametres['taches'] ?? []))->take(30)->map(fn (mixed $d): array => (array) $d);
        $taches = Tache::query()->ouvertes()->whereKey($demandes->pluck('id')->map(fn (mixed $id): int => (int) $id)->unique())->parPriorite()->get()->keyBy('id');
        if ($taches->isEmpty()) {
            return ['ok' => false, 'erreur' => 'Aucune de ces tâches n’est ouverte : vérifie avec lister_taches.'];
        }

        $du = Carbon::parse($parametres['du'] ?? now()->toDateString());
        $au = Carbon::parse($parametres['au'] ?? $du->copy()->addDays(6)->toDateString());
        $rang = array_flip($taches->keys()->all());

        // Créneaux à venir de ces tâches : réutilisés, donc déjà considérés comme libres.
        $anciens = Evenement::query()->whereIn('tache_id', $taches->keys())->where('debut_at', '>', now())->orderBy('debut_at')->get();
        $aDeplacer = $anciens->groupBy('tache_id');
        $sauf = $anciens->modelKeys();

        $places = [];
        $refus = $demandes->reject(fn (array $d): bool => $taches->has((int) ($d['id'] ?? 0)))
            ->map(fn (array $d): string => 'tâche n° '.($d['id'] ?? '?').' : introuvable ou déjà terminée')->values()->all();
        $prises = collect();

        // Les heures fixées d'abord, puis le reste par priorité dans les trous.
        $ordre = $demandes->filter(fn (array $d): bool => $taches->has((int) ($d['id'] ?? 0)))
            ->sortBy(fn (array $d): array => [isset($d['debut']) ? 0 : 1, $rang[(int) $d['id']]])->values();

        foreach ($ordre as $demande) {
            $tache = $taches[(int) $demande['id']];
            $duree = max(10, min(600, (int) ($demande['duree_minutes'] ?? self::DUREE)));

            if (isset($demande['debut'])) {
                $debut = Carbon::parse($demande['debut'])->timezone(config('app.timezone'));
                if ($debut->isPast()) {
                    $refus[] = "« {$tache->titre} » : l’heure demandée est déjà passée";

                    continue;
                }
            } else {
                $debut = $this->premierTrou($tache, $duree, $du, $au, $parametres, $prises, $sauf);
                if ($debut === null) {
                    $refus[] = "« {$tache->titre} » : pas de trou de {$duree} minutes".($tache->echeance_at?->isFuture() && $tache->echeance_at->lte($au->copy()->endOfDay()) ? ' avant son échéance' : ' sur la période');

                    continue;
                }
            }

            $fin = $debut->copy()->addMinutes($duree);
            $evenement = $aDeplacer->get($tache->id)?->shift() ?? new Evenement(['tache_id' => $tache->id]);
            $evenement->fill(['titre' => $tache->titre, 'pole' => $tache->pole, 'debut_at' => $debut, 'fin_at' => $fin, 'source' => self::SOURCE])->save();
            AuditLog::noter('tache.planifiee', $evenement, ['titre' => $tache->titre, 'debut' => $debut->toDateTimeString()], 'donalde');

            $prises->push(['debut' => $debut, 'fin' => $fin]);
            $places[] = [
                'evenement_id' => $evenement->id,
                'tache_id' => $tache->id,
                'titre' => $tache->titre,
                'quand' => $debut->translatedFormat('l j F, H\hi').'–'.$fin->format('H\hi'),
                'chevauche' => CreneauxLibres::chevauchements($debut, $fin, $evenement->id)->all(),
                'apres_echeance' => $tache->echeance_at !== null && $tache->echeance_at->isFuture() && $fin->gt($this->limite($tache)),
            ];
        }

        return [
            'ok' => $places !== [],
            'resume' => $places === []
                ? 'Rien n’a pu être placé : '.implode(' ; ', $refus).'.'
                : 'Placé dans l’agenda : '.collect($places)->map(fn (array $p): string => "« {$p['titre']} » {$p['quand']}")->join(' ; ').'.',
            'places' => $places,
            'non_places' => $refus,
            'lien' => route('agenda.index', ['semaine' => $du->toDateString()]),
        ];
    }

    /**
     * Tâche terminée, abandonnée ou supprimée : ses créneaux à venir n'ont plus d'objet.
     */
    public static function liberer(Tache $tache): void
    {
        Evenement::query()->where('tache_id', $tache->id)->where('source', self::SOURCE)->where('debut_at', '>', now())
            ->get()->each(fn (Evenement $e): ?bool => $e->delete());
    }

    /**
     * @param  array<string, mixed>  $parametres
     * @param  Collection<int, array{debut: Carbon, fin: Carbon}>  $prises
     * @param  list<int>  $sauf
     */
    private function premierTrou(Tache $tache, int $duree, Carbon $du, Carbon $au, array $parametres, Collection $prises, array $sauf): ?Carbon
    {
        $plages = $this->creneaux->plages($du, $au, $duree, $parametres['de'] ?? CreneauxLibres::DEBUT, $parametres['a'] ?? CreneauxLibres::FIN, (bool) ($parametres['dimanche'] ?? false), $prises, $sauf);
        $debut = $plages->first()['debut'] ?? null;

        // Une échéance à venir est respectée ; une échéance dépassée ne bloque pas.
        if ($debut !== null && $tache->echeance_at?->isFuture() && $debut->copy()->addMinutes($duree)->gt($this->limite($tache))) {
            return null;
        }

        return $debut;
    }

    /**
     * Une échéance sans heure vaut jusqu'au soir.
     */
    private function limite(Tache $tache): Carbon
    {
        return $tache->aUneHeure() ? $tache->echeance_at : $tache->echeance_at->copy()->endOfDay();
    }
}
