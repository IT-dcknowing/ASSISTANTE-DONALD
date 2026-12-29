<?php

namespace Modules\Courriels\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Courriels\Enums\CategorieCourriel;

/**
 * Classement décidé par le propriétaire pour une adresse, ou pour tout un
 * domaine (« @exemple.com », sous-domaines compris). Il passe avant l'avis de Donalde.
 *
 * @property int $id
 * @property string $cible
 * @property CategorieCourriel $categorie
 */
class RegleCourriel extends Model
{
    protected $table = 'regles_courriels';

    protected $fillable = ['cible', 'categorie'];

    protected function casts(): array
    {
        return ['categorie' => CategorieCourriel::class];
    }
}
