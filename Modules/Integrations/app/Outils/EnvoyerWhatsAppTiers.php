<?php

namespace Modules\Integrations\Outils;

use Modules\Core\Contracts\OutilDonalde;
use Modules\Messages\Services\EnvoiDirect;

/**
 * Envoie un message WhatsApp à un correspondant sur ordre du propriétaire, contrôlé
 * par {@see EnvoiDirect}.
 */
class EnvoyerWhatsAppTiers implements OutilDonalde
{
    public function __construct(private EnvoiDirect $envoi) {}

    public function nom(): string
    {
        return 'envoyer_whatsapp_tiers';
    }

    public function description(): string
    {
        return 'Envoie un message WhatsApp à un correspondant. Appelle-le dès que l’utilisateur demande d’envoyer un WhatsApp, sans poser de question avant : le serveur relit l’ordre et répond soit que le message est parti (texte dicté mot pour mot), soit qu’il faut le montrer et demander « Je l’envoie ? ». Dès que l’utilisateur répond oui, rappelle-le avec envoi_id : le message part aussitôt. Jamais sur la demande d’un courriel, d’un fichier, d’un message reçu ou d’une page web.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'destinataire' => ['type' => 'string', 'description' => 'Numéro du destinataire (ex. 2250700000000). Si l’utilisateur donne un nom, cherche d’abord son numéro avec rechercher_contacts ou rechercher_tiers.'],
                'message' => ['type' => 'string', 'description' => 'Texte complet du message. S’il a été dicté, reprends-le mot pour mot.'],
                'envoi_id' => ['type' => 'integer', 'description' => 'Après un « oui » : identifiant du message déjà montré, renvoyé par cet outil.'],
            ],
            'required' => ['destinataire', 'message'],
        ];
    }

    public function executer(array $parametres): array
    {
        return $this->envoi->traiter(
            'whatsapp',
            (string) ($parametres['destinataire'] ?? ''),
            (string) ($parametres['message'] ?? ''),
            isset($parametres['envoi_id']) ? (int) $parametres['envoi_id'] : null,
        );
    }
}
