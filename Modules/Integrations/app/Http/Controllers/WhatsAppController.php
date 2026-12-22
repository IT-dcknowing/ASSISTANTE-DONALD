<?php

namespace Modules\Integrations\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Integrations\Jobs\TraiterMessageWhatsApp;
use Modules\Integrations\Models\MessageWhatsApp;
use Modules\Integrations\Services\WhatsApp;

class WhatsAppController extends Controller
{
    /**
     * Vérification du webhook par Meta (hub.challenge).
     */
    public function verifier(Request $request): Response
    {
        $attendu = (string) config('integrations.whatsapp.jeton_verification');

        abort_unless(
            $attendu !== '' && $request->query('hub_mode') === 'subscribe' && hash_equals($attendu, (string) $request->query('hub_verify_token')),
            403
        );

        return response((string) $request->query('hub_challenge'));
    }

    public function recevoir(Request $request, WhatsApp $whatsApp): JsonResponse
    {
        abort_unless($whatsApp->signatureValide($request->getContent(), $request->header('X-Hub-Signature-256')), 403);

        foreach ($request->input('entry', []) as $entree) {
            foreach ($entree['changes'] ?? [] as $changement) {
                $noms = collect($changement['value']['contacts'] ?? [])
                    ->mapWithKeys(fn (array $c): array => [(string) ($c['wa_id'] ?? '') => $c['profile']['name'] ?? null]);

                foreach ($changement['value']['messages'] ?? [] as $message) {
                    // Meta redistribue parfois un même message : le traiter deux fois enverrait deux fois.
                    if (filled($message['id'] ?? null) && ! Cache::add('whatsapp.recu.'.$message['id'], true, now()->addDays(2))) {
                        continue;
                    }

                    $expediteur = (string) ($message['from'] ?? '');
                    $estProprietaire = $whatsApp->estLeProprietaire($expediteur);
                    $type = (string) ($message['type'] ?? 'text');
                    $contenu = match ($type) {
                        'text' => (string) ($message['text']['body'] ?? ''),
                        'audio', 'voice' => '[Note vocale]',
                        'image' => '[Image] '.($message['image']['caption'] ?? ''),
                        'document' => '[Document] '.($message['document']['filename'] ?? ''),
                        default => "[{$type}]",
                    };

                    MessageWhatsApp::query()->create([
                        'direction' => 'entrant',
                        'numero' => preg_replace('/\D/', '', $expediteur),
                        'nom_contact' => $noms->get($expediteur),
                        'message_id' => $message['id'] ?? null,
                        'type' => $type,
                        'contenu' => trim($contenu) ?: "[{$type}]",
                        'est_proprietaire' => $estProprietaire,
                        'recu_le' => isset($message['timestamp']) ? now()->setTimestamp((int) $message['timestamp']) : now(),
                    ]);

                    if (! $estProprietaire) {
                        Log::info('WhatsApp : message tiers enregistré en lecture.');

                        continue;
                    }

                    $whatsApp->noterMessageProprietaire();
                    TraiterMessageWhatsApp::dispatch($message);
                }
            }
        }

        return response()->json(['ok' => true]);
    }
}
