<?php

namespace Modules\Finances\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Core\Casts\DateSimple;
use Modules\Core\Enums\Pole;

/**
 * Loyer, factures, scolarité : rappel quelques jours avant l'échéance (cahier §3).
 *
 * @property int $id
 * @property string $libelle
 * @property Pole $pole
 * @property int $montant
 * @property string $frequence
 * @property Carbon $prochaine_echeance
 * @property int $rappel_jours_avant
 * @property bool $actif
 */
class PaiementRecurrent extends Model
{
    protected $table = 'paiements_recurrents';

    protected $fillable = ['libelle', 'pole', 'montant', 'frequence', 'prochaine_echeance', 'rappel_jours_avant', 'compte_id', 'poste', 'actif'];

    protected $attributes = ['frequence' => 'mensuelle', 'rappel_jours_avant' => 3, 'actif' => true];

    protected function casts(): array
    {
        return [
            'pole' => Pole::class,
            'montant' => 'integer',
            'prochaine_echeance' => DateSimple::class,
            'rappel_jours_avant' => 'integer',
            'actif' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Compte, $this>
     */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class);
    }

    public function joursRestants(): int
    {
        return (int) now()->startOfDay()->diffInDays($this->prochaine_echeance->copy()->startOfDay(), false);
    }

    public function estARappeler(): bool
    {
        return $this->actif && $this->joursRestants() <= $this->rappel_jours_avant;
    }

    /**
     * Enregistre le paiement de l'échéance et avance à la suivante.
     *
     * @param  bool  $valide  Faux quand Donalde l'enregistre : le mouvement reste à valider
     */
    public function marquerPaye(bool $valide = true): ?Mouvement
    {
        $mouvement = null;
        if ($this->compte_id) {
            $mouvement = Mouvement::query()->create([
                'compte_id' => $this->compte_id,
                'date' => now()->toDateString(),
                'sens' => 'decaissement',
                'montant' => $this->montant,
                'poste' => $this->poste,
                'tiers' => $this->libelle,
                'valide' => $valide,
            ]);
        }

        $this->update(['prochaine_echeance' => match ($this->frequence) {
            'trimestrielle' => $this->prochaine_echeance->copy()->addMonthsNoOverflow(3),
            'annuelle' => $this->prochaine_echeance->copy()->addYear(),
            default => $this->prochaine_echeance->copy()->addMonthNoOverflow(),
        }]);

        return $mouvement;
    }
}
