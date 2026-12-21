<?php

namespace Modules\Integrations\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Core\Models\Setting;

/**
 * Client de l'API WhatsApp Cloud.
 *
 * Architecture : le numéro API est « le numéro de Donald ». Le propriétaire
 * lui écrit depuis son WhatsApp habituel (compte normal, sans API). Donald
 * répond librement pendant 24 h après le dernier message du propriétaire ;
 * au-delà, Meta impose un modèle de message approuvé (règle de la plateforme).
 */
class WhatsApp
{
    private const DERNIER_MESSAGE = 'whatsapp.dernier_message_proprietaire';

    public function noterMessageProprietaire(): void
    {
        Setting::ecrire(self::DERNIER_MESSAGE, time());
    }

    /**
     * Fenêtre de service client de 24 h (marge de 5 min).
     */
    public function fenetreOuverte(): bool
    {
        return time() - (int) Setting::lire(self::DERNIER_MESSAGE, 0) < 24 * 3600 - 300;
    }

    /**
     * Prévient le propriétaire sur son WhatsApp : texte libre si la fenêtre de
     * 24 h est ouverte, sinon modèle approuvé. Renvoie le mode utilisé.
     *
     * @return 'texte'|'modele'|'impossible'
     */
    public function prevenirProprietaire(string $texte, string $titre, string $resume): string
    {
        $numero = (string) config('integrations.whatsapp.proprietaire');
        if (! $this->estConfigure() || $numero === '') {
            return 'impossible';
        }

        if ($this->fenetreOuverte()) {
            $this->envoyerTexte($numero, $texte);

            return 'texte';
        }

        $modele = (string) config('integrations.whatsapp.modele_rituel');
        if ($modele === '') {
            return 'impossible';
        }

        $this->envoyerModele($numero, $modele, [$titre, $resume]);

        return 'modele';
    }

    /**
     * @param  list<string>  $parametres  Variables {{1}}, {{2}}… du corps du modèle.
     */
    public function envoyerModele(string $numero, string $modele, array $parametres): void
    {
        $this->client()->post(config('integrations.whatsapp.numero_id').'/messages', [
            'messaging_product' => 'whatsapp',
            'to' => preg_replace('/\D/', '', $numero),
            'type' => 'template',
            'template' => [
                'name' => $modele,
                'language' => ['code' => (string) config('integrations.whatsapp.langue_modele', 'fr')],
                'components' => [[
                    'type' => 'body',
                    'parameters' => array_map(fn (string $p): array => ['type' => 'text', 'text' => self::variableDeModele($p)], $parametres),
                ]],
            ],
        ])->throw();
    }

    /**
     * Meta refuse les sauts de ligne, tabulations et plus de 4 espaces consécutifs dans une variable.
     */
    public static function variableDeModele(string $texte): string
    {
        $propre = preg_replace(['/[\r\n\t]+/', '/ {2,}/'], [' · ', ' '], trim($texte)) ?? '';

        return Str::limit($propre, 900);
    }

    public function estConfigure(): bool
    {
        return filled(config('integrations.whatsapp.jeton')) && filled(config('integrations.whatsapp.numero_id'));
    }

    /**
     * Seul le propriétaire peut converser avec Donald par WhatsApp.
     */
    public function estLeProprietaire(string $numero): bool
    {
        $proprietaire = preg_replace('/\D/', '', (string) config('integrations.whatsapp.proprietaire'));

        return $proprietaire !== '' && preg_replace('/\D/', '', $numero) === $proprietaire;
    }

    public function signatureValide(string $contenu, ?string $signature): bool
    {
        $secret = (string) config('integrations.whatsapp.secret_app');
        if ($secret === '' || ! $signature) {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $contenu, $secret), $signature);
    }

    public function envoyerTexte(string $numero, string $texte): void
    {
        $dest = preg_replace('/\D/', '', $numero);
        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $dest,
            'type' => 'text',
            'text' => ['body' => Str::limit($texte, 4000)],
        ];

        $reponse = $this->client()->post(config('integrations.whatsapp.numero_id').'/messages', $payload);

        // Si une autre application (ex. Infobip / WhatsApp Business App) contrôle le fil (#131070), on tente de reprendre le contrôle puis on réessaie, sinon on bascule sur l'API Infobip WhatsApp si configurée.
        if ($reponse->status() === 400 && str_contains($reponse->body(), '131070')) {
            $this->reprendreControle($dest);
            $reponse = $this->client()->post(config('integrations.whatsapp.numero_id').'/messages', $payload);
            if ($reponse->status() === 400 && str_contains($reponse->body(), '131070') && $this->envoyerViaInfobip($dest, $texte)) {
                return;
            }
        }

        $reponse->throw();
    }

    private function envoyerViaInfobip(string $destinataire, string $texte): bool
    {
        $cle = (string) config('integrations.infobip.cle_api');
        $base = rtrim((string) config('integrations.infobip.base_url'), '/');
        if ($cle === '' || $base === '') {
            return false;
        }

        $expediteur = preg_replace('/\D/', '', (string) config('integrations.infobip.whatsapp_expediteur', '22574529052'));
        $reponse = Http::withHeaders([
            'Authorization' => "App {$cle}",
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ])->timeout(20)->post("{$base}/whatsapp/1/message/text", [
            'from' => $expediteur,
            'to' => $destinataire,
            'content' => ['text' => Str::limit($texte, 4000)],
        ]);

        return $reponse->successful();
    }

    public function reprendreControle(string $numero): void
    {
        $this->client()->post(config('integrations.whatsapp.numero_id').'/take_thread_control', [
            'recipient' => preg_replace('/\D/', '', $numero),
        ]);
    }

    public function envoyerFichier(string $numero, string $cheminAbsolu, string $nomOriginal, string $mime): void
    {
        $dest = preg_replace('/\D/', '', $numero);
        $upload = $this->client()
            ->attach('file', (string) file_get_contents($cheminAbsolu), $nomOriginal, ['Content-Type' => $mime])
            ->post(config('integrations.whatsapp.numero_id').'/media', ['messaging_product' => 'whatsapp'])
            ->throw()
            ->json();

        $mediaId = (string) ($upload['id'] ?? '');
        $typeWa = match (true) {
            str_starts_with($mime, 'image/') => 'image',
            str_starts_with($mime, 'video/') => 'video',
            str_starts_with($mime, 'audio/') => 'audio',
            default => 'document',
        };

        $bloc = ['id' => $mediaId];
        if ($typeWa === 'document') {
            $bloc['filename'] = $nomOriginal;
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $dest,
            'type' => $typeWa,
            $typeWa => $bloc,
        ];

        $reponse = $this->client()->post(config('integrations.whatsapp.numero_id').'/messages', $payload);
        if ($reponse->status() === 400 && str_contains($reponse->body(), '131070')) {
            $this->reprendreControle($dest);
            $reponse = $this->client()->post(config('integrations.whatsapp.numero_id').'/messages', $payload);
        }
        $reponse->throw();
    }

    /**
     * Télécharge un média (note vocale) et renvoie son chemin local.
     */
    public function telechargerMedia(string $mediaId): string
    {
        $url = $this->client()->get($mediaId)->throw()->json('url');
        $contenu = $this->client()->get($url)->throw()->body();
        $chemin = 'whatsapp/'.$mediaId.'.ogg';
        Storage::disk('local')->put($chemin, $contenu);

        return Storage::disk('local')->path($chemin);
    }

    private function client(): PendingRequest
    {
        return Http::withToken((string) config('integrations.whatsapp.jeton'))
            ->baseUrl('https://graph.facebook.com/'.config('integrations.whatsapp.version').'/')
            ->timeout(30)
            ->retry(2, 500, throw: false);
    }
}
