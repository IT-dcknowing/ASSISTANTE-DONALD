<?php

namespace Modules\Assistant\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Enums\Role;

/**
 * @property int $id
 * @property ?string $titre
 * @property string $canal
 * @property ?int $user_id Compte qui a ouvert la discussion (vide : ancienne discussion ou rituel)
 * @property ?int $groupe_id Groupe où elle est rangée
 * @property ?string $conteneur Espace d'analyse de la discussion chez Anthropic
 */
class Conversation extends Model
{
    protected $table = 'conversations';

    protected $fillable = ['titre', 'canal', 'user_id', 'groupe_id'];

    protected $hidden = ['conteneur'];

    protected $attributes = ['canal' => 'application'];

    /**
     * Discussions ouvertes à ce compte : toutes pour le propriétaire de Donalde, les siennes pour les autres.
     *
     * @param  Builder<Conversation>  $requete
     */
    public function scopeVisiblesPar(Builder $requete, User $utilisateur): void
    {
        if ($utilisateur->role === Role::Proprietaire && $utilisateur->actif) {
            return;
        }

        $requete->where('user_id', $utilisateur->id);
    }

    /**
     * @return BelongsTo<GroupeDiscussions, $this>
     */
    public function groupe(): BelongsTo
    {
        return $this->belongsTo(GroupeDiscussions::class, 'groupe_id');
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    /**
     * Ajoute un message et renvoie le modèle créé.
     *
     * @param  list<array<string, mixed>>  $actions
     * @param  list<array{nom: string, chemin: string, mime: string}>  $pieces
     * @param  ?array{lignes: list<array{type: string, texte: string}>, secondes: int}  $reflexion
     */
    public function ajouter(string $role, string $contenu, array $actions = [], ?int $entree = null, ?int $sortie = null, array $pieces = [], ?array $reflexion = null): Message
    {
        $this->touch();

        return $this->messages()->create([
            'role' => $role,
            'contenu' => $contenu,
            'pieces' => $pieces ?: null,
            'actions' => $actions ?: null,
            'reflexion' => $reflexion,
            'jetons_entree' => $entree,
            'jetons_sortie' => $sortie,
        ]);
    }
}
