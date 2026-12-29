<?php

namespace Modules\Messages\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\Configuration;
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
    public const LIBELLES = ['mail' => 'E-mail', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp'];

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
     * Ce qu'on dit d'un canal pas encore relié : le message est gardé, et il n'est pas parti.
     */
    public static function pasPret(string $canal): string
    {
        $manque = match ($canal) {
            'sms' => 'les SMS ne sont pas encore reliés',
            'whatsapp' => 'WhatsApp n’est pas encore relié',
            default => 'l’envoi des e-mails n’est pas encore relié',
        };

        return Configuration::PAS_TERMINEE." : {$manque}. Le message est gardé dans Envois, il n’est pas parti.";
    }

    /**
     * Garde un message écrit par le propriétaire pour un canal pas encore relié.
     */
    public function garder(string $canal, string $numero, string $texte): Envoi
    {
        $envoi = Envoi::query()->create([
            'canal' => $canal, 'destinataire_adresse' => $numero, 'objet' => self::LIBELLES[$canal], 'corps' => $texte,
            'statut' => StatutEnvoi::AValider, 'prepare_par' => 'proprietaire',
        ]);
        AuditLog::noter('envoi.prepare', $envoi, ['canal' => $canal, 'destinataire' => $numero]);

        return $envoi;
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
            return ['envoye' => false, 'message' => self::pasPret($envoi->canal)];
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
