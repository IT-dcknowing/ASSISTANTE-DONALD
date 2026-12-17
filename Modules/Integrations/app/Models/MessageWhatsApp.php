<?php

namespace Modules\Integrations\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Historique des messages WhatsApp reçus et envoyés via l'API Cloud Meta.
 */
class MessageWhatsApp extends Model
{
    protected $table = 'messages_whatsapp';

    protected $fillable = [
        'direction',
        'numero',
        'nom_contact',
        'message_id',
        'type',
        'contenu',
        'est_proprietaire',
        'recu_le',
    ];

    protected function casts(): array
    {
        return [
            'est_proprietaire' => 'boolean',
            'recu_le' => 'datetime',
        ];
    }
}
