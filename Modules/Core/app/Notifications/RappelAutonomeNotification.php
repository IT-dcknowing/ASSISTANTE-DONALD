<?php

namespace Modules\Core\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Notification autonome émise par Donald (rendez-vous imminent, tâche en retard ou non bouclée).
 */
class RappelAutonomeNotification extends Notification
{
    public function __construct(
        public string $titre,
        public string $message,
        public string $categorie = 'rappel',
        public ?string $lien = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'titre' => $this->titre,
            'message' => $this->message,
            'categorie' => $this->categorie,
            'lien' => $this->lien,
        ];
    }
}
