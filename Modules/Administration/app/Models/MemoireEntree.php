<?php

namespace Modules\Administration\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Entrée de mémoire cloisonnée par catégorie et par source (compte WhatsApp, client, etc.),
 * synchronisée en fichier texte pour consultation par Donalde.
 */
class MemoireEntree extends Model
{
    protected $table = 'memoire_entrees';

    protected $fillable = ['categorie_id', 'identifiant', 'source', 'titre', 'contenu', 'fichier_txt', 'actif'];

    protected $casts = [
        'actif' => 'boolean',
    ];

    public function categorie(): BelongsTo
    {
        return $this->belongsTo(MemoireCategorie::class, 'categorie_id');
    }
}
