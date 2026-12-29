<?php

namespace Modules\Travaux\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Core\Enums\Role;
use Modules\Travaux\Database\Factories\RechercheReguliereFactory;
use Modules\Travaux\Enums\TypeRecherche;

/**
 * Recherche que la personne a demandé de refaire à jours fixes.
 *
 * @property int $id
 * @property ?int $user_id
 * @property string $question
 * @property TypeRecherche $type
 * @property list<int> $jours 1 = lundi … 7 = dimanche
 * @property string $heure HH:MM
 * @property bool $actif
 * @property ?Carbon $prochaine_le
 */
class RechercheReguliere extends Model
{
    /** @use HasFactory<RechercheReguliereFactory> */
    use HasFactory;

    public const JOURS = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];

    protected $table = 'recherches_regulieres';

    protected $fillable = ['user_id', 'question', 'type', 'jours', 'heure', 'actif', 'prochaine_le'];

    protected function casts(): array
    {
        return ['type' => TypeRecherche::class, 'jours' => 'array', 'actif' => 'boolean', 'prochaine_le' => 'datetime'];
    }

    protected static function newFactory(): RechercheReguliereFactory
    {
        return RechercheReguliereFactory::new();
    }

    /**
     * @return HasMany<Recherche, $this>
     */
    public function recherches(): HasMany
    {
        return $this->hasMany(Recherche::class, 'reguliere_id');
    }

    /**
     * Toutes pour le propriétaire de Donalde, les siennes pour les autres.
     *
     * @param  Builder<RechercheReguliere>  $requete
     */
    public function scopeVisiblesPar(Builder $requete, User $utilisateur): void
    {
        if ($utilisateur->role !== Role::Proprietaire || ! $utilisateur->actif) {
            $requete->where('user_id', $utilisateur->id);
        }
    }

    /**
     * Prochain passage strictement après ce moment.
     */
    public function apres(Carbon $moment): Carbon
    {
        [$heure, $minute] = array_map(intval(...), explode(':', $this->heure));
        $jour = $moment->copy()->setTime($heure, $minute);
        for ($i = 0; $i < 8; $i++, $jour->addDay()) {
            if ($jour->gt($moment) && in_array($jour->isoWeekday(), $this->jours, true)) {
                break;
            }
        }

        return $jour;
    }

    public function rythme(): string
    {
        $jours = count($this->jours) === 7 ? 'tous les jours' : 'chaque '.collect($this->jours)->map(fn (int $j): string => self::JOURS[$j])->join(', ', ' et ');

        return $jours.' à '.str_replace(':', ' h ', $this->heure);
    }
}
