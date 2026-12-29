<?php

namespace Modules\Courriels\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Core\Enums\Pole;
use Modules\Courriels\Database\Factories\PropositionCourrielFactory;
use Modules\Courriels\Enums\StatutProposition;
use Modules\Courriels\Enums\TypeProposition;

/**
 * Ce que Donalde propose à partir d'un courriel. Rien n'existe (tâche,
 * rendez-vous, brouillon) tant que le propriétaire n'a pas accepté.
 *
 * @property int $id
 * @property int $courriel_id
 * @property TypeProposition $type
 * @property string $titre
 * @property ?Pole $pole
 * @property ?Carbon $date_le
 * @property ?string $lieu
 * @property ?string $texte
 * @property StatutProposition $statut
 * @property ?int $resultat_id
 */
class PropositionCourriel extends Model
{
    /** @use HasFactory<PropositionCourrielFactory> */
    use HasFactory;

    protected $table = 'courriel_propositions';

    protected $fillable = ['courriel_id', 'type', 'titre', 'pole', 'date_le', 'lieu', 'texte', 'statut', 'resultat_id', 'decide_le'];

    protected $attributes = ['statut' => 'proposee'];

    protected function casts(): array
    {
        return [
            'type' => TypeProposition::class,
            'pole' => Pole::class,
            'date_le' => 'datetime',
            'texte' => 'encrypted',
            'statut' => StatutProposition::class,
            'decide_le' => 'datetime',
        ];
    }

    protected static function newFactory(): PropositionCourrielFactory
    {
        return PropositionCourrielFactory::new();
    }

    /**
     * @return BelongsTo<Courriel, $this>
     */
    public function courriel(): BelongsTo
    {
        return $this->belongsTo(Courriel::class);
    }

    #[Scope]
    protected function enAttente(Builder $query): void
    {
        $query->where('statut', StatutProposition::Proposee->value);
    }

    /**
     * Description courte, lisible à l'écran comme à voix haute.
     */
    public function enClair(): string
    {
        $date = $this->date_le === null ? '' : match ($this->type) {
            TypeProposition::RendezVous => ', le '.$this->date_le->translatedFormat('l j F à H\hi'),
            default => ', pour le '.$this->date_le->translatedFormat('l j F'),
        };

        return $this->type->libelle().' : '.$this->titre.$date.($this->lieu ? ' ('.$this->lieu.')' : '');
    }
}
