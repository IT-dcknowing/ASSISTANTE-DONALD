<?php

namespace Modules\Assistant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property ?string $titre
 * @property string $canal
 */
class Conversation extends Model
{
    protected $table = 'conversations';

    protected $fillable = ['titre', 'canal'];

    protected $attributes = ['canal' => 'application'];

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
     */
    public function ajouter(string $role, string $contenu, array $actions = [], ?int $entree = null, ?int $sortie = null, array $pieces = []): Message
    {
        $this->touch();

        return $this->messages()->create([
            'role' => $role,
            'contenu' => $contenu,
            'pieces' => $pieces ?: null,
            'actions' => $actions ?: null,
            'jetons_entree' => $entree,
            'jetons_sortie' => $sortie,
        ]);
    }
}
