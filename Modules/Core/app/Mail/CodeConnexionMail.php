<?php

namespace Modules\Core\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Modules\Core\Support\MarqueInterne;

/**
 * Code à usage unique. Il n'est pas dans l'objet, qui s'affiche sur un écran verrouillé.
 */
class CodeConnexionMail extends Mailable
{
    public function __construct(public string $code, public int $minutes, public string $expediteur, public bool $essai) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->expediteur, 'Donalde'),
            subject: $this->essai ? 'Essai du code de connexion à Donalde' : 'Votre code de connexion à Donalde',
        );
    }

    public function headers(): Headers
    {
        return new Headers(text: [MarqueInterne::ENTETE => MarqueInterne::creer(), 'Auto-Submitted' => 'auto-generated']);
    }

    public function content(): Content
    {
        return new Content(view: 'core::mails.code', text: 'core::mails.code-texte');
    }
}
