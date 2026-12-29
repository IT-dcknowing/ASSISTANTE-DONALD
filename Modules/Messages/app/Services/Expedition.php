<?php

namespace Modules\Messages\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\AuditLog;
use Modules\Integrations\Services\ClientInfobip;
use Modules\Integrations\Services\WhatsApp;
use Modules\Messages\Enums\StatutEnvoi;
use Modules\Messages\Jobs\ExpedierEnvoi;
use Modules\Messages\Models\Envoi;

/**
 * Validation et expédition des envois. Un envoi ne part qu'une fois validé par
 * l'utilisateur, avec le serveur d'e-mail, Infobip (SMS) ou WhatsApp réglés dans
 * la console d'administration.
 */
class Expedition
{
    public const NON_CONFIGURE = 'Configurer l’e-mail dans la console : le message est validé et partira dès que le serveur d’envoi (SMTP) sera renseigné.';

    /**
     * Expéditeur à utiliser, ou null si aucun serveur d'envoi réel n'est réglé.
     */
    public function mailer(): ?string
    {
        $defaut = (string) config('mail.default');
        if (! in_array($defaut, ['log', 'array', ''], true)) {
            return $defaut;
        }

        return filled(config('mail.mailers.smtp.host')) && filled(config('mail.mailers.smtp.username'))
            ? 'smtp'
            : null;
    }

    public function estConfiguree(string $canal = 'mail'): bool
    {
        return match ($canal) {
            'sms' => app(ClientInfobip::class)->estConfigure(),
            'whatsapp' => app(WhatsApp::class)->estConfigure(),
            default => $this->mailer() !== null && filled(config('mail.from.address')),
        };
    }

    /**
     * Valide l'envoi puis le met en file d'expédition si l'e-mail est configuré.
     *
     * @return array{envoye: bool, message: string}
     */
    public function valider(Envoi $envoi, ?User $utilisateur, ?int $messageValidationId = null): array
    {
        $valide = DB::transaction(function () use ($envoi, $utilisateur, $messageValidationId): bool {
            $verrouille = Envoi::query()->lockForUpdate()->find($envoi->id);
            if ($verrouille === null || ! in_array($verrouille->statut, StatutEnvoi::expediables(), true)) {
                return false;
            }

            $verrouille->forceFill([
                'statut' => StatutEnvoi::Valide,
                'valide_par' => $utilisateur?->id,
                'valide_le' => now(),
                'message_validation_id' => $messageValidationId,
                'erreur' => null,
            ])->save();

            return true;
        });

        $envoi->refresh();

        if (! $valide) {
            return ['envoye' => false, 'message' => 'Ce message a déjà été traité ('.mb_strtolower($envoi->statut->libelle()).').'];
        }

        AuditLog::noter('envoi.valide', $envoi, ['destinataire' => $envoi->destinataire_adresse, 'depuis' => $messageValidationId ? 'discussion' : 'application']);

        if (! $this->estConfiguree($envoi->canal)) {
            return ['envoye' => false, 'message' => $envoi->canal === 'mail' ? self::NON_CONFIGURE : 'Ce canal n’est pas encore configuré dans la console : le message n’est pas parti.'];
        }

        // Envoi synchrone immédiat pour partir même sans worker queue:work sur hébergement mutualisé.
        ExpedierEnvoi::dispatchSync($envoi->id);

        $envoi->refresh();
        if ($envoi->statut === StatutEnvoi::Echec) {
            return ['envoye' => false, 'message' => $envoi->canal === 'mail'
                ? 'Échec d’envoi SMTP : '.($envoi->erreur ?: 'vérifiez les réglages SMTP.')
                : 'Échec de l’envoi : '.$envoi->erreur];
        }

        $reserve = $envoi->canal === 'whatsapp' && ! app(WhatsApp::class)->aEcritRecemment($envoi->destinataire_adresse)
            ? ' Attention : ce correspondant n’a pas écrit à Donalde depuis 24 h, WhatsApp peut donc refuser de remettre un message libre.'
            : '';

        return ['envoye' => true, 'message' => "Message envoyé à {$envoi->destinataire()}.{$reserve}"];
    }
}
