<?php

namespace Modules\Assistant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Groupe où un compte range ses discussions. Supprimer un groupe ne supprime
 * aucune discussion : elles reviennent dans les récentes.
 *
 * @property int $id
 * @property int $user_id
 * @property string $nom
 */
class GroupeDiscussions extends Model
{
    protected $table = 'groupes_discussions';

    protected $fillable = ['user_id', 'nom'];

    /**
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'groupe_id')->latest('updated_at');
    }

    /**
     * Groupe de ce nom, créé s'il n'existe pas encore (majuscules et accents indifférents).
     */
    public static function nomme(int $userId, string $nom): self
    {
        $nom = mb_substr(trim($nom), 0, 60);

        $forme = fn (string $texte): string => Str::lower(Str::ascii($texte));

        return static::query()->where('user_id', $userId)->get()->first(fn (self $groupe): bool => $forme($groupe->nom) === $forme($nom))
            ?? static::query()->create(['user_id' => $userId, 'nom' => $nom]);
    }
}
