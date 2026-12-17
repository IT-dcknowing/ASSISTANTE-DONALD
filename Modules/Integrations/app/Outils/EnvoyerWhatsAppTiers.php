<?php

namespace Modules\Integrations\Outils;

use Illuminate\Http\Client\RequestException;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Models\AuditLog;
use Modules\Integrations\Models\MessageWhatsApp;
use Modules\Integrations\Services\WhatsApp;

/**
 * Envoie un message WhatsApp via l'API Cloud Meta à un numéro tiers,
 * uniquement après validation explicite de l'utilisateur.
 */
class EnvoyerWhatsAppTiers implements OutilDonalde
{
    public function __construct(private WhatsApp $whatsApp) {}

    public function nom(): string
    {
        return 'envoyer_whatsapp_tiers';
    }

    public function description(): string
    {
        return 'Envoie un message WhatsApp via l’API Meta à un numéro donné (format international, ex. 2250700000000). Règle de prudence : montre d’abord le numéro et le texte exact à l’utilisateur et demande « Je l’envoie ? » (valide = false). N’appelle avec valide = true qu’après confirmation explicite de l’utilisateur.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'destinataire' => ['type' => 'string', 'description' => 'Numéro WhatsApp du destinataire (ex. 2250700000000).'],
                'message' => ['type' => 'string', 'description' => 'Contenu du message WhatsApp.'],
                'valide' => ['type' => 'boolean', 'description' => 'true uniquement si l’utilisateur vient de valider explicitement l’envoi de ce message précis.'],
                'modele' => ['type' => 'string', 'description' => 'Nom du modèle Meta approuvé (facultatif, ex. donald) si hors fenêtre 24h.'],
            ],
            'required' => ['destinataire', 'message', 'valide'],
        ];
    }

    public function executer(array $parametres): array
    {
        if (! $this->whatsApp->estConfigure()) {
            return ['ok' => false, 'resume' => 'WhatsApp Cloud API n’est pas encore configuré dans la console Super Admin.'];
        }

        $numero = preg_replace('/\D/', '', (string) ($parametres['destinataire'] ?? ''));
        $message = trim((string) ($parametres['message'] ?? ''));
        $valide = (bool) ($parametres['valide'] ?? false);

        if ($numero === '' || $message === '') {
            return ['ok' => false, 'resume' => 'Le numéro destinataire et le message sont obligatoires.'];
        }

        if (! $valide) {
            return [
                'ok' => false,
                'resume' => "Envoi en attente de validation : montre le numéro ({$numero}) et le message exact à l’utilisateur, puis demande « Je l’envoie ? ».",
            ];
        }

        $modele = trim((string) ($parametres['modele'] ?? config('integrations.whatsapp.modele_rituel') ?? ''));

        try {
            $this->whatsApp->envoyerTexte($numero, $message);
            MessageWhatsApp::query()->create([
                'direction' => 'sortant',
                'numero' => $numero,
                'type' => 'text',
                'contenu' => $message,
                'recu_le' => now(),
            ]);
            AuditLog::noter('whatsapp.tiers_envoye', details: ['destinataire' => $numero, 'mode' => 'texte'], acteur: 'donalde');

            return ['ok' => true, 'resume' => "Message WhatsApp envoyé à {$numero}."];
        } catch (RequestException $e) {
            if ($modele !== '') {
                try {
                    $this->whatsApp->envoyerModele($numero, $modele, ['Donald', $message]);
                    MessageWhatsApp::query()->create([
                        'direction' => 'sortant',
                        'numero' => $numero,
                        'type' => 'template',
                        'contenu' => $message,
                        'recu_le' => now(),
                    ]);
                    AuditLog::noter('whatsapp.tiers_envoye', details: ['destinataire' => $numero, 'mode' => 'modele', 'modele' => $modele], acteur: 'donalde');

                    return ['ok' => true, 'resume' => "Message WhatsApp envoyé à {$numero} via le modèle « {$modele} »."];
                } catch (\Throwable $eModele) {
                    return ['ok' => false, 'resume' => 'Meta a refusé l’envoi (texte et modèle) : '.$eModele->getMessage()];
                }
            }

            return ['ok' => false, 'resume' => 'Meta a refusé l’envoi : '.$e->getMessage()];
        }
    }
}
