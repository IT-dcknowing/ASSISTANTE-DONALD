<?php

namespace Modules\Messages\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Modules\Core\Models\AuditLog;
use Modules\Integrations\Services\ClientInfobip;
use Modules\Integrations\Services\WhatsApp;
use Modules\Messages\Enums\StatutEnvoi;
use Modules\Messages\Mail\EnvoiMail;
use Modules\Messages\Models\Envoi;
use Modules\Messages\Services\Expedition;
use Throwable;

/**
 * Expédie un envoi validé. Idempotent : l'envoi est d'abord « réservé » par un
 * passage atomique valide → en_cours ; un second passage ne trouve plus rien à faire.
 */
class ExpedierEnvoi implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $envoiId) {}

    public function handle(Expedition $expedition): void
    {
        $envoi = Envoi::query()->find($this->envoiId);
        if ($envoi === null || ! $expedition->estConfiguree($envoi->canal)) {
            return;
        }

        $reserve = Envoi::query()
            ->whereKey($this->envoiId)
            ->where('statut', StatutEnvoi::Valide->value)
            ->update(['statut' => StatutEnvoi::EnCours->value, 'updated_at' => now()]);

        if ($reserve !== 1) {
            return;
        }

        $envoi->refresh();

        try {
            match ($envoi->canal) {
                'sms' => app(ClientInfobip::class)->envoyerSmsOuEchouer($envoi->destinataire_adresse, $envoi->corps),
                'whatsapp' => app(WhatsApp::class)->envoyerATiers($envoi->destinataire_adresse, $envoi->corps),
                default => Mail::mailer($expedition->mailer())->send(new EnvoiMail($envoi)),
            };
        } catch (Throwable $exception) {
            report($exception);
            $envoi->forceFill(['statut' => StatutEnvoi::Echec, 'erreur' => mb_substr($exception->getMessage(), 0, 500)])->save();
            AuditLog::noter('envoi.echec', $envoi, ['destinataire' => $envoi->destinataire_adresse], 'systeme');

            return;
        }

        $envoi->forceFill(['statut' => StatutEnvoi::Envoye, 'envoye_le' => now(), 'erreur' => null])->save();
        AuditLog::noter('envoi.envoye', $envoi, ['destinataire' => $envoi->destinataire_adresse, 'objet' => $envoi->objet], 'systeme');
    }
}
