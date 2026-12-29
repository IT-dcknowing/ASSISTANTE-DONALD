<?php

namespace Modules\Taches\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Modules\Core\Enums\Pole;
use Modules\Core\Support\TempsRestant;
use Modules\Core\Support\TitreCourt;
use Modules\Taches\Database\Factories\TacheFactory;
use Modules\Taches\Enums\Priorite;
use Modules\Taches\Enums\StatutTache;

/**
 * @property int $id
 * @property string $titre
 * @property ?string $description
 * @property Pole $pole
 * @property Priorite $priorite
 * @property StatutTache $statut
 * @property ?Carbon $echeance_at
 * @property ?Carbon $terminee_at
 * @property ?string $interlocuteur
 * @property string $source
 * @property ?string $reference_externe
 * @property int $reports
 */
class Tache extends Model
{
    /** @use HasFactory<TacheFactory> */
    use HasFactory;

    use SoftDeletes;

    /** Au-delà, un titre n'en est plus un. */
    private const TITRE_MAX = 90;

    protected $table = 'taches';

    protected $fillable = [
        'titre', 'description', 'pole', 'priorite', 'statut', 'echeance_at', 'terminee_at',
        'interlocuteur', 'source', 'reference_externe', 'reports',
    ];

    protected $attributes = [
        'priorite' => 3,
        'statut' => 'a_faire',
        'source' => 'manuel',
        'reports' => 0,
    ];

    protected function casts(): array
    {
        return [
            'pole' => Pole::class,
            'priorite' => Priorite::class,
            'statut' => StatutTache::class,
            'echeance_at' => 'datetime',
            'terminee_at' => 'datetime',
            'reports' => 'integer',
        ];
    }

    protected static function newFactory(): TacheFactory
    {
        return TacheFactory::new();
    }

    /**
     * Un titre dicté trop long devient un titre court ; le texte entier passe
     * dans le détail. Les tâches déjà enregistrées ne sont pas réécrites :
     * les listes affichent leur {@see TitreCourt()}.
     */
    protected static function booted(): void
    {
        static::saving(function (Tache $tache): void {
            if (! $tache->isDirty('titre') || mb_strlen((string) $tache->titre) <= self::TITRE_MAX) {
                return;
            }
            $entier = trim($tache->titre);
            $tache->titre = TitreCourt::de($entier);
            if (! str_contains((string) $tache->description, $entier)) {
                $tache->description = trim($entier."\n\n".$tache->description);
            }
        });
    }

    public function titreCourt(): string
    {
        return TitreCourt::de($this->titre);
    }

    #[Scope]
    protected function ouvertes(Builder $query): void
    {
        $query->whereIn('statut', StatutTache::ouvertes());
    }

    /**
     * Tâches à traiter aujourd'hui : échéance aujourd'hui ou dépassée, ou sans échéance mais en cours.
     */
    #[Scope]
    protected function duJour(Builder $query, ?Carbon $jour = null): void
    {
        $finJournee = ($jour ?? now())->copy()->endOfDay();

        $query->whereIn('statut', StatutTache::ouvertes())
            ->where(function (Builder $q) use ($finJournee): void {
                $q->where('echeance_at', '<=', $finJournee)
                    ->orWhere(fn (Builder $q2) => $q2->whereNull('echeance_at')->where('statut', StatutTache::EnCours->value));
            });
    }

    #[Scope]
    protected function parPriorite(Builder $query): void
    {
        $query->orderBy('priorite')->orderByRaw('echeance_at is null')->orderBy('echeance_at');
    }

    public function estEnRetard(): bool
    {
        return $this->statut->estOuverte() && $this->echeance_at !== null && $this->echeance_at->isPast() && ! $this->echeance_at->isToday();
    }

    /**
     * Échéance à une heure précise, et pas seulement un jour (minuit ou fin de journée).
     */
    public function aUneHeure(): bool
    {
        return $this->echeance_at !== null && ! in_array($this->echeance_at->format('H:i'), ['00:00', '23:59'], true);
    }

    /**
     * « mercredi 30 décembre à 12h00 », sans heure quand seul le jour compte.
     */
    public function quand(): ?string
    {
        return $this->echeance_at?->translatedFormat($this->aUneHeure() ? 'l j F à H\hi' : 'l j F');
    }

    public function reste(): ?TempsRestant
    {
        return $this->echeance_at === null ? null : new TempsRestant($this->echeance_at, $this->aUneHeure());
    }

    /**
     * Page du jour où figure la tâche.
     */
    public function lienDuJour(): string
    {
        return route('taches.jour', $this->echeance_at?->toDateString() ?? 'sans-date');
    }

    public function marquerFaite(): void
    {
        $this->update(['statut' => StatutTache::Faite, 'terminee_at' => now()]);
    }

    public function reporter(Carbon $nouvelleEcheance): void
    {
        $this->update([
            'echeance_at' => $nouvelleEcheance,
            'statut' => StatutTache::Reportee,
            'reports' => $this->reports + 1,
        ]);
    }
}
