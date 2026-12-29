<?php

namespace Modules\Rituels\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Modules\Rituels\Models\Bilan;
use Modules\Rituels\Services\BilanDesActions;

/**
 * Bilan du mois envoyé au propriétaire, avec son PDF.
 */
class BilanMail extends Mailable
{
    public function __construct(public Bilan $bilan, private string $pdf) {}

    public function envelope(): Envelope
    {
        // Ce début d'objet fait reconnaître le message quand il revient dans la boîte lue par Donalde.
        return new Envelope(subject: 'Donalde · '.$this->bilan->titre());
    }

    public function content(): Content
    {
        return new Content(view: 'rituels::mails.bilan', with: ['bilan' => $this->bilan, 'c' => $this->bilan->contenu + BilanDesActions::VIDE]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [Attachment::fromData(fn (): string => $this->pdf, $this->bilan->nomDuFichier())->withMime('application/pdf')];
    }
}
