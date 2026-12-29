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
 */
class Message extends Model
{
    protected $table = 'messages_donalde';

    protected $fillable = ['conversation_id', 'role', 'contenu', 'pieces', 'actions', 'jetons_entree', 'jetons_sortie'];

    protected function casts(): array
    {
        return ['actions' => 'array', 'pieces' => 'array'];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
