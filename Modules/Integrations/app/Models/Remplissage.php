<?php

namespace Modules\Integrations\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Modules\Administration\Models\DriveGoogle;
use Modules\Core\Enums\Role;
use Modules\Core\Events\FichiersBientotEffaces;

/**
 * Un fichier rempli sur ordre : ce qui a été écrit, ce que les cases contenaient,
 * et la copie d'avant, gardée pour pouvoir revenir en arrière.
 *
 * @phpstan-type Modif array{feuille: string, cellule: string, libelle: string, type: string, valeur: string|float|bool|null, affiche: string, avant: array{type: string, affiche: string, brut: string}, origine: string, format: string}
 * @phpstan-type Vide array{feuille: string, cellule: string, libelle: string, raison: string}
 *
 * @property int $id
 * @property ?int $user_id
 * @property 'joint'|'drive'|'sheet' $source
 * @property string $nom
 * @property ?string $mime
 * @property ?string $lien
 * @property ?int $drive_id
 * @property ?string $fichier_id
 * @property string $copie
 * @property ?string $resultat
 * @property ?string $empreinte_apres
 * @property list<Modif> $modifs
 * @property list<Vide> $vides
 * @property 'propose'|'en_cours'|'fait'|'annule' $statut
 * @property ?Carbon $fait_le
 * @property ?Carbon $annule_le
 * @property Carbon $created_at
 * @property-read ?DriveGoogle $drive
 */
#[Hidden(['modifs', 'vides'])]
class Remplissage extends Model
{
    use Prunable;

    public const DOSSIER = 'remplissages';

    /** Durée de garde des copies d'avant (jours). */
    public const JOURS = 90;

    protected $fillable = ['user_id', 'source', 'nom', 'mime', 'lien', 'drive_id', 'fichier_id', 'copie', 'resultat', 'empreinte_apres', 'modifs', 'vides', 'statut', 'fait_le', 'annule_le'];

    protected $attributes = ['statut' => 'propose'];

    protected function casts(): array
    {
        return ['modifs' => 'encrypted:array', 'vides' => 'encrypted:array', 'fait_le' => 'datetime', 'annule_le' => 'datetime'];
    }

    /**
     * @return BelongsTo<DriveGoogle, $this>
     */
    public function drive(): BelongsTo
    {
        return $this->belongsTo(DriveGoogle::class, 'drive_id');
    }

    /**
     * @param  Builder<Remplissage>  $requete
     */
    public function scopeVisiblesPar(Builder $requete, User $utilisateur): void
    {
        if ($utilisateur->role !== Role::Proprietaire || ! $utilisateur->actif) {
            $requete->where('user_id', $utilisateur->id);
        }
    }

    public function chezGoogle(): bool
    {
        return $this->source !== 'joint';
    }

    /**
     * Nombre de cases dont le contenu a été remplacé.
     */
    public function remplacements(): int
    {
        return count(array_filter($this->modifs, fn (array $m): bool => $m['avant']['type'] !== 'vide'));
    }

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(self::JOURS));
    }

    protected function pruning(): void
    {
        FichiersBientotEffaces::dispatch(FichiersBientotEffaces::REMPLI, [$this->id]);
        Storage::disk('local')->delete(array_filter([$this->copie, $this->resultat]));
    }
}
