<?php

namespace Modules\Finances\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Core\Casts\DateSimple;
use Modules\Core\Support\Fcfa;
use Modules\Finances\Enums\Nature;
use Modules\Finances\Enums\Sens;

/**
 * @property int $id
 * @property int $compte_id
 * @property Carbon $date
 * @property Sens $sens
 * @property int $montant
 * @property ?string $poste
 * @property ?string $tiers
 * @property Nature $nature
 * @property ?string $type_financement
 * @property ?string $transfert
 * @property bool $valide
 * @property-read Compte $compte
 */
class Mouvement extends Model
{
    protected $table = 'mouvements';

    protected $fillable = [
        'compte_id', 'date', 'sens', 'montant', 'poste', 'tiers', 'piece', 'nature',
        'type_financement', 'transfert', 'valide', 'note',
    ];

    protected $attributes = ['nature' => 'operation', 'valide' => true];

    protected function casts(): array
    {
        return [
            'date' => DateSimple::class,
            'sens' => Sens::class,
            'nature' => Nature::class,
            'montant' => 'integer',
            'valide' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Compte, $this>
     */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class);
    }

    public function montantSigne(): int
    {
        return $this->montant * $this->sens->signe();
    }

    /**
     * « décaissement de 25 000 FCFA du 3 décembre 2026, Caisse cabinet (Transport, Total) ».
     */
    public function enClair(): string
    {
        $details = implode(', ', array_filter([$this->poste, $this->tiers]));

        return ($this->transfert ? 'transfert' : mb_strtolower($this->sens->libelle())).' de '.Fcfa::format($this->montant)
            .' du '.$this->date->translatedFormat('j F Y').', '.$this->compte->libelle.($details === '' ? '' : " ({$details})");
    }

    /**
     * Valide le mouvement ; les deux jambes d'un transfert vont toujours ensemble.
     */
    public function valider(): void
    {
        $this->jambes()->update(['valide' => true, 'updated_at' => now()]);
        $this->refresh();
    }

    /**
     * Supprime le mouvement, avec l'autre jambe s'il s'agit d'un transfert.
     */
    public function retirer(): void
    {
        $this->jambes()->delete();
    }

    /**
     * @return Builder<self>
     */
    private function jambes(): Builder
    {
        return static::query()->when($this->transfert, fn (Builder $q) => $q->where('transfert', $this->transfert), fn (Builder $q) => $q->whereKey($this->id));
    }
}
