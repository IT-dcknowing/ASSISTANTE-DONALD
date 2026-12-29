<?php

namespace Modules\Rituels\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Rituels\Models\Rapport;

class RituelNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Rapport $rapport) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return config('rituels.canaux', ['database', 'mail']);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Donalde · '.$this->rapport->titre)
            ->view('rituels::mails.rapport', ['rapport' => $this->rapport->pour($notifiable)]);
    }

    /**
     * Version WhatsApp (texte libre dans les 24 h, sinon modèle approuvé titre + résumé).
     *
     * @return array{texte: string, titre: string, resume: string}
     */
    public function toWhatsApp(object $notifiable): array
    {
        $lien = $this->toArray($notifiable)['lien'];
        $resume = (string) $this->rapport->introduction;

        return [
            'texte' => "*{$this->rapport->titre}*\n\n{$resume}\n\n{$lien}",
            'titre' => $this->rapport->titre,
            'resume' => $resume,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'titre' => $this->rapport->titre,
            'resume' => $this->rapport->introduction,
            'lien' => $this->rapport->conversation_id
                ? route('assistant.index', ['conversation' => $this->rapport->conversation_id])
                : route('rituels.show', $this->rapport),
            'alerte' => $this->rapport->aDesAlertes(),
            'categorie' => 'rituel',
            'cle' => 'rituel:'.$this->rapport->id,
            // « Briefing du lundi 4 janvier » ne dit rien de son contenu.
            'discret' => $this->rapport->titre,
        ];
    }
}
