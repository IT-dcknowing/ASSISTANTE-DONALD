<?php

namespace Modules\Integrations\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Core\Models\AuditLog;

/**
 * Client HTTP pour l'envoi de SMS via l'API Infobip.
 * Identifiants réglés dans Console Super Admin > Connexions > SMS (Infobip).
 */
class ClientInfobip
{
    public function estConfigure(): bool
    {
        return filled(config('services.infobip.url_base'))
            && filled(config('services.infobip.cle_api'));
    }

    /**
     * Envoie un SMS vers un numéro (format international, ex. 2250700000000).
     *
     * @return array{ok: bool, message: string, id_message: ?string}
     */
    public function envoyerSms(string $destinataire, string $texte, ?string $expediteur = null): array
    {
        if (! $this->estConfigure()) {
            return [
                'ok' => false,
                'message' => 'Infobip n’est pas encore configuré : renseignez l’URL de base et la clé API dans la console Super Admin.',
                'id_message' => null,
            ];
        }

        $urlBase = trim((string) config('services.infobip.url_base'));
        if (! str_starts_with($urlBase, 'http://') && ! str_starts_with($urlBase, 'https://')) {
            $urlBase = 'https://'.$urlBase;
        }
        $urlBase = rtrim($urlBase, '/');

        $numero = preg_replace('/[^\d+]/', '', $destinataire) ?: '';
        $from = trim((string) ($expediteur ?: config('services.infobip.expediteur') ?: 'Donald'));

        if ($numero === '') {
            return [
                'ok' => false,
                'message' => 'Numéro de téléphone destinataire invalide.',
                'id_message' => null,
            ];
        }

        try {
            $reponse = Http::withHeaders([
                'Authorization' => 'App '.config('services.infobip.cle_api'),
                'Accept' => 'application/json',
            ])
                ->timeout(15)
                ->post("{$urlBase}/sms/2/text/advanced", [
                    'messages' => [[
                        'destinations' => [['to' => $numero]],
                        'from' => $from,
                        'text' => $texte,
                    ]],
                ]);

            if (! $reponse->successful()) {
                $detail = $reponse->json('requestError.serviceException.text') ?? "HTTP {$reponse->status()}";
                Log::warning('Infobip SMS refusé', ['statut' => $reponse->status(), 'detail' => $detail]);
                AuditLog::noter('sms.echec', null, ['destinataire' => $numero, 'erreur' => $detail]);

                return [
                    'ok' => false,
                    'message' => "Infobip a refusé l’envoi : {$detail}",
                    'id_message' => null,
                ];
            }

            $idMessage = $reponse->json('messages.0.messageId');
            AuditLog::noter('sms.envoye', null, ['destinataire' => $numero, 'id_message' => $idMessage]);

            return [
                'ok' => true,
                'message' => "SMS envoyé à {$numero}.",
                'id_message' => $idMessage,
            ];
        } catch (\Throwable $e) {
            Log::warning('Infobip SMS injoignable', ['erreur' => $e->getMessage()]);

            return [
                'ok' => false,
                'message' => 'Impossible de joindre Infobip pour le moment.',
                'id_message' => null,
            ];
        }
    }
}
