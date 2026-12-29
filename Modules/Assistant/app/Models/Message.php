<?php

namespace Modules\Assistant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $role
 * @property string $contenu
 * @property ?list<array{nom: string, chemin: string, mime: string, taille?: int, lecture?: string, extrait?: string, probleme?: string, distant?: string, distant_fin?: int}> $pieces Fichiers envoyés (user) ou remis (assistant)
 * @property ?array<int, array<string, mixed>> $actions
 * @property ?array{lignes: list<array{type: string, texte: string}>, secondes: int} $reflexion Réflexion montrée avec la réponse (chiffrée)
 */
class Message extends Model
{
    protected $table = 'messages_donalde';

    protected $fillable = ['conversation_id', 'role', 'contenu', 'pieces', 'actions', 'reflexion', 'jetons_entree', 'jetons_sortie'];

    protected $hidden = ['reflexion'];

    protected function casts(): array
    {
        return ['actions' => 'array', 'pieces' => 'array', 'reflexion' => 'encrypted:array'];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
