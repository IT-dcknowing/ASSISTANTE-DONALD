<?php

namespace Modules\Agenda\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Agenda\Database\Factories\EvenementFactory;
use Modules\Core\Enums\Pole;
use Modules\Core\Support\TitreCourt;

/**
 * @property int $id
 * @property string $titre
 * @property Pole $pole
 * @property Carbon $debut_at
 * @property ?Carbon $fin_at
 * @property bool $toute_journee
 * @property ?string $lieu
 * @property ?string $description
 * @property bool $creneau_protege
 * @property string $source
 * @property ?int $tache_id
 * @property ?string $google_event_id
 * @property ?string $google_calendrier
 * @property ?int $google_compte
 * @property ?Carbon $synchronise_at
 */
class Evenement extends Model
{
    /** @use HasFactory<EvenementFactory> */
    use HasFactory;

    /** Saisi par le propriétaire dans Google Agenda. */
    public const SOURCE_GOOGLE = 'google';

    /** Invitation d'un tiers, acceptée : son titre est un texte externe. */
    public const SOURCE_INVITATION = 'invitation';

    /** Créneau réservé à une tâche par le plan du jour. */
    public const SOURCE_PLAN = 'plan';

    protected $table = 'evenements';

    protected $fillable = [
        'titre', 'pole', 'debut_at', 'fin_at', 'toute_journee', 'lieu', 'description',
        'creneau_protege', 'source', 'tache_id', 'google_event_id', 'google_calendrier', 'google_compte', 'synchronise_at',
    ];

    protected function casts(): array
    {
        return [
            'pole' => Pole::class,
            'debut_at' => 'datetime',
            'fin_at' => 'datetime',
            'toute_journee' => 'boolean',
            'creneau_protege' => 'boolean',
            'synchronise_at' => 'datetime',
            'google_compte' => 'integer',
        ];
    }

    protected static function newFactory(): EvenementFactory
    {
        return EvenementFactory::new();
    }

    #[Scope]
    protected function entre(Builder $query, Carbon $debut, Carbon $fin): void
    {
        $query->where('debut_at', '<=', $fin)
            ->where(fn (Builder $q) => $q->where('fin_at', '>=', $debut)->orWhere(fn (Builder $q2) => $q2->whereNull('fin_at')->where('debut_at', '>=', $debut)))
            ->orderBy('debut_at');
    }

    public function vientDeGoogle(): bool
    {
        return in_array($this->source, [self::SOURCE_GOOGLE, self::SOURCE_INVITATION], true);
    }

    /**
     * Vrais rendez-vous : sans les créneaux que le plan du jour réserve aux tâches.
     */
    #[Scope]
    protected function rendezVous(Builder $query): void
    {
        $query->where('source', '!=', self::SOURCE_PLAN);
    }

    public function titreCourt(): string
    {
        return TitreCourt::de($this->titre);
    }

    /**
     * Occupe-t-il ce jour, même commencé la veille ? Une fin à minuit pile ne compte pas pour le lendemain.
     */
    public function occupe(Carbon $jour): bool
    {
        $debut = $jour->copy()->startOfDay();

        return $this->debut_at->lte($jour->copy()->endOfDay())
            && ($this->debut_at->gte($debut) || ($this->toute_journee ? ($this->fin_at?->gte($debut) ?? false) : $this->finEffective()->gt($debut)));
    }

    /**
     * « mercredi 30 décembre, 9h00–10h00 ».
     */
    public function quand(): string
    {
        $memeJour = $this->debut_at->isSameDay($this->finEffective());
        if ($this->toute_journee) {
            return $this->debut_at->translatedFormat('l j F').($this->fin_at && ! $memeJour ? ' au '.$this->fin_at->translatedFormat('l j F') : ', toute la journée');
        }

        return $this->debut_at->translatedFormat('l j F, H\hi').'–'.$this->finEffective()->translatedFormat($memeJour ? 'H\hi' : 'l j F, H\hi');
    }

    public function finEffective(): Carbon
    {
        return $this->fin_at ?? $this->debut_at->copy()->addHour();
    }

    /**
     * Événements protégés qui chevauchent la plage donnée (cahier §8 : créneaux fixes protégés).
     *
     * @return Collection<int, self>
     */
    public static function conflitsProteges(Carbon $debut, Carbon $fin, ?int $saufId = null)
    {
        return static::query()
            ->where('creneau_protege', true)
            ->when($saufId, fn ($q) => $q->whereKeyNot($saufId))
            ->where('debut_at', '<', $fin)
            ->where(fn (Builder $q) => $q->where('fin_at', '>', $debut)->orWhereNull('fin_at'))
            ->get()
            ->filter(fn (self $e) => $e->finEffective()->gt($debut));
    }
}
