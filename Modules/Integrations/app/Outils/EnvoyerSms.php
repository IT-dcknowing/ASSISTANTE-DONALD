<?php

namespace Modules\Integrations\Outils;

use Modules\Core\Contracts\OutilDonalde;
use Modules\Integrations\Services\ClientInfobip;

/**
 * Envoie un SMS via Infobip lorsque l'utilisateur le demande explicitement.
 */
class EnvoyerSms implements OutilDonalde
{
    public function __construct(private ClientInfobip $infobip) {}

    public function nom(): string
    {
        return 'envoyer_sms';
    }

    public function description(): string
    {
        return 'Envoie un SMS réel via Infobip à un numéro (format international, ex. 2250700000000). Utilise cet outil uniquement lorsque l’utilisateur demande explicitement d’envoyer un SMS.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'destinataire' => ['type' => 'string', 'description' => 'Numéro du destinataire (ex. 2250700000000).'],
                'message' => ['type' => 'string', 'description' => 'Texte du SMS à envoyer.'],
                'expediteur' => ['type' => 'string', 'description' => 'Nom ou numéro d’expéditeur (facultatif).'],
            ],
            'required' => ['destinataire', 'message'],
        ];
    }

    public function executer(array $parametres): array
    {
        $resultat = $this->infobip->envoyerSms(
            (string) ($parametres['destinataire'] ?? ''),
            (string) ($parametres['message'] ?? ''),
            isset($parametres['expediteur']) ? (string) $parametres['expediteur'] : null,
        );

        return [
            'ok' => $resultat['ok'],
            'resume' => $resultat['message'],
            'id_message' => $resultat['id_message'],
        ];
    }
}
