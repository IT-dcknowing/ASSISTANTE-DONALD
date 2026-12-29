<?php

namespace Modules\Travaux\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Core\Enums\Role;
use Modules\Travaux\Database\Factories\RechercheFactory;
use Modules\Travaux\Enums\StatutRecherche;
use Modules\Travaux\Enums\TypeRecherche;
use Modules\Travaux\Services\ControleSources;

/**
 * Une recherche sur internet et ses éléments, chacun avec ses sources contrôlées.
 *
 * @phpstan-import-type Fiche from ControleSources
 *
 * @property int $id
 * @property ?int $user_id
 * @property ?int $reguliere_id
 * @property string $question
 * @property TypeRecherche $type
 * @property ?Carbon $depuis
 * @property StatutRecherche $statut
 * @property ?list<Fiche> $fiches
 * @property ?string $bilan
 * @property int $ecartees
 * @property ?string $erreur
 * @property int $cout_centimes
 * @property ?Carbon $debut_at
 * @property ?Carbon $fin_at
 * @property ?Carbon $vue_le
 * @property Carbon $created_at
 */
class Recherche extends Model
{
    /** @use HasFactory<RechercheFactory> */
    use HasFactory;

    protected $table = 'recherches_web';

    protected $fillable = ['user_id', 'reguliere_id', 'question', 'type', 'depuis', 'statut', 'fiches', 'bilan', 'ecartees', 'erreur', 'cout_centimes', 'debut_at', 'fin_at', 'vue_le'];

    protected $attributes = ['statut' => 'en_attente', 'cout_centimes' => 0, 'ecartees' => 0];

    protected function casts(): array
    {
        return [
            'type' => TypeRecherche::class,
            'statut' => StatutRecherche::class,
            'depuis' => 'date',
            'fiches' => 'array',
            'debut_at' => 'datetime',
            'fin_at' => 'datetime',
            'vue_le' => 'datetime',
        ];
    }

    protected static function newFactory(): RechercheFactory
    {
        return RechercheFactory::new();
    }

    /**
     * @return BelongsTo<RechercheReguliere, $this>
     */
    public function reguliere(): BelongsTo
    {
        return $this->belongsTo(RechercheReguliere::class, 'reguliere_id');
    }

    /**
     * Toutes pour le propriétaire de Donalde, les siennes pour les autres.
     *
     * @param  Builder<Recherche>  $requete
     */
    public function scopeVisiblesPar(Builder $requete, User $utilisateur): void
    {
        if ($utilisateur->role !== Role::Proprietaire || ! $utilisateur->actif) {
            $requete->where('user_id', $utilisateur->id);
        }
    }

    public function coutAffiche(): string
    {
        return self::dollars($this->cout_centimes);
    }

    public static function dollars(int $centimes): string
    {
        return number_format($centimes / 100, 2, ',', ' ').' $';
    }

    /** Dépense estimée depuis le début du mois, tous comptes confondus. */
    public static function depenseDuMois(): int
    {
        return (int) self::query()->where('created_at', '>=', now()->startOfMonth())->sum('cout_centimes');
    }
}
