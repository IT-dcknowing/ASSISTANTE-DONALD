<?php

namespace Modules\Integrations\Notifications;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Modules\Core\Models\AuditLog;
use Modules\Integrations\Services\WhatsApp;

/**
 * Canal de notification « whatsapp » : envoie au seul propriétaire, sur son
 * WhatsApp habituel, depuis le numéro API de Donalde.
 *
 * La notification fournit toWhatsApp(): array{texte: string, titre: string, resume: string}.
 */
class CanalWhatsApp
{
    public function __construct(private WhatsApp $whatsApp) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toWhatsApp')) {
            return;
        }

        $message = $notification->toWhatsApp($notifiable);
        $mode = $this->whatsApp->prevenirProprietaire($message['texte'], $message['titre'], $message['resume']);

        if ($mode === 'impossible') {
            Log::info('WhatsApp : rituel non envoyé (hors fenêtre de 24 h et aucun modèle approuvé configuré).');
        }

        AuditLog::noter('whatsapp.rituel_envoye', details: ['mode' => $mode, 'titre' => $message['titre']], acteur: 'donalde');
    }
}
