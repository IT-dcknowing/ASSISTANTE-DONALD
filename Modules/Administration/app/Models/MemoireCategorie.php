<?php

namespace Modules\Administration\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Type de mémoire (carte cliquable dans la console : WhatsApp, Église, Clients, etc.).
 */
class MemoireCategorie extends Model
{
    protected $table = 'memoire_categories';

    protected $fillable = ['nom', 'slug', 'description', 'icone'];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function entrees(): HasMany
    {
        return $this->hasMany(MemoireEntree::class, 'categorie_id');
    }
}
