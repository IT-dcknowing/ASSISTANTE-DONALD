<?php

namespace Modules\Documents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Documents\Enums\Espace;
use Modules\Documents\Support\Texte;
use Modules\Tiers\Models\Tiers;

/**
 * Dossier d'un espace : un client, un organisme, ou un nom choisi à la main.
 *
 * @property int $id
 * @property Espace $espace
 * @property string $nom
 * @property ?string $cle
 * @property ?int $tiers_id
 */
class DossierDocuments extends Model
{
    protected $table = 'dossiers_documents';

    protected $fillable = ['espace', 'nom', 'cle', 'tiers_id'];

    protected function casts(): array
    {
        return ['espace' => Espace::class];
    }

    protected static function booted(): void
    {
        static::saving(fn (self $dossier) => $dossier->setAttribute('recherche', mb_substr(Texte::simplifier($dossier->nom), 0, 255)));
    }

    /**
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'dossier_id');
    }

    /**
     * @return BelongsTo<Tiers, $this>
     */
    public function tiers(): BelongsTo
    {
        return $this->belongsTo(Tiers::class);
    }
}
