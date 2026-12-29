<?php

namespace Modules\Travaux\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Core\Enums\Role;
use Modules\Travaux\Database\Factories\TravailFactory;
use Modules\Travaux\Enums\StatutTravail;

/**
 * Un travail long confié à Donalde (agent Claude) : consigne, fichiers déposés,
 * avancement, réponse finale et fichiers produits.
 *
 * @property int $id
 * @property ?int $user_id
 * @property string $titre
 * @property string $consigne
 * @property ?string $format
 * @property StatutTravail $statut
 * @property ?string $session_id
 * @property ?string $curseur
 * @property ?list<string> $ids_vus
 * @property ?list<array{heure: string, type: string, texte: string}> $journal
 * @property ?string $reponse
 * @property ?string $erreur
 * @property int $incidents
 * @property ?int $cout_centimes
 * @property bool $recherche_web
 * @property ?Carbon $debut_at
 * @property ?Carbon $fin_at
 * @property ?Carbon $activite_at
 * @property Carbon $created_at
 */
class Travail extends Model
{
    /** @use HasFactory<TravailFactory> */
    use HasFactory;

    /** Nombre d'étapes conservées dans le journal affiché. */
    public const ETAPES_MAX = 200;

    protected $table = 'travaux';

    protected $fillable = ['user_id', 'titre', 'consigne', 'format', 'statut', 'session_id', 'curseur', 'ids_vus', 'journal', 'reponse', 'erreur', 'incidents', 'cout_centimes', 'recherche_web', 'debut_at', 'fin_at', 'activite_at'];

    protected $attributes = ['statut' => 'en_attente', 'incidents' => 0];

    protected function casts(): array
    {
        return [
            'statut' => StatutTravail::class,
            'ids_vus' => 'array',
            'journal' => 'array',
            'incidents' => 'integer',
            'cout_centimes' => 'integer',
            'recherche_web' => 'boolean',
            'debut_at' => 'datetime',
            'fin_at' => 'datetime',
            'activite_at' => 'datetime',
        ];
    }

    protected static function newFactory(): TravailFactory
    {
        return TravailFactory::new();
    }

    /**
     * Travaux ouverts à ce compte : tous pour le propriétaire de Donalde, les siens pour les autres.
     *
     * @param  Builder<Travail>  $requete
     */
    public function scopeVisiblesPar(Builder $requete, User $utilisateur): void
    {
        if ($utilisateur->role === Role::Proprietaire && $utilisateur->actif) {
            return;
        }

        $requete->where('user_id', $utilisateur->id);
    }

    /**
     * @return HasMany<FichierTravail, $this>
     */
    public function fichiers(): HasMany
    {
        return $this->hasMany(FichierTravail::class);
    }

    /**
     * @return HasMany<FichierTravail, $this>
     */
    public function entrees(): HasMany
    {
        return $this->fichiers()->where('sens', FichierTravail::ENTREE);
    }

    /**
     * @return HasMany<FichierTravail, $this>
     */
    public function sorties(): HasMany
    {
        return $this->fichiers()->where('sens', FichierTravail::SORTIE);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function dossier(): string
    {
        return 'travaux/'.$this->id;
    }

    public function noterEtape(string $type, string $texte): void
    {
        $journal = $this->journal ?? [];
        $journal[] = ['heure' => now()->format('H:i:s'), 'type' => $type, 'texte' => mb_substr(trim($texte), 0, 500)];
        $this->journal = array_slice($journal, -self::ETAPES_MAX);
    }

    /**
     * Dernière étape notée, sans signes de mise en forme, montrée à côté du titre.
     */
    public function derniereEtape(): ?string
    {
        $journal = $this->journal ?? [];

        return $journal === [] ? null : trim((string) preg_replace('/[#*`]+|\s+/', ' ', (string) (end($journal)['texte'] ?? '')));
    }

    public function duree(): string
    {
        if ($this->debut_at === null) {
            return '—';
        }

        $minutes = (int) $this->debut_at->diffInMinutes($this->fin_at ?? now());

        return $minutes < 60 ? "{$minutes} min" : intdiv($minutes, 60).' h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }

    public function coutAffiche(): ?string
    {
        return $this->cout_centimes === null ? null : number_format($this->cout_centimes / 100, 2, ',', ' ').' $';
    }
}
