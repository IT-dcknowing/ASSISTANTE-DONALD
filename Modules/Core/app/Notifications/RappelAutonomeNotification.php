<?php

namespace Modules\Core\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Alerte ou rappel que Donalde adresse d'elle-même au propriétaire : cloche de
 * l'application, et son WhatsApp si le canal est activé (core.rappels.canaux).
 */
class RappelAutonomeNotification extends Notification
{
    public function __construct(
        public string $titre,
        public string $message,
        public string $categorie = 'rappel',
        public ?string $lien = null,
        public bool $alerte = false,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return array_values((array) config('core.rappels.canaux', ['database']));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'titre' => $this->titre,
            'resume' => $this->message,
            'message' => $this->message,
            'categorie' => $this->categorie,
            'lien' => $this->lien,
            'alerte' => $this->alerte,
        ];
    }

    /**
     * @return array{texte: string, titre: string, resume: string}
     */
    public function toWhatsApp(object $notifiable): array
    {
        return [
            'texte' => trim("*{$this->titre}*\n\n{$this->message}\n\n{$this->lien}"),
            'titre' => $this->titre,
            'resume' => (string) preg_replace('/\s+/', ' ', $this->message ?: $this->titre),
        ];
    }
}
