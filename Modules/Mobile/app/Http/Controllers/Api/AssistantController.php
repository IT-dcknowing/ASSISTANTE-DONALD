<?php

namespace Modules\Mobile\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Assistant\Contracts\SyntheseVocale;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Services\Donald;
use Throwable;

/**
 * Parler à Donalde depuis le mobile (texte ; la voix est transcrite sur l'appareil).
 * Donalde propose : les actions sensibles restent à valider par l'utilisateur.
 */
class AssistantController extends Controller
{
    public function message(Request $request, Donald $donalde): JsonResponse
    {
        $donnees = $request->validate([
            'texte' => ['required', 'string', 'max:4000'],
            'conversation_id' => ['nullable', 'integer', 'exists:conversations,id'],
        ]);

        $conversation = isset($donnees['conversation_id']) ? Conversation::query()->visiblesPar($request->user())->findOrFail($donnees['conversation_id']) : null;
        $reponse = $donalde->demander($donnees['texte'], $conversation, 'mobile', ordre: $donnees['texte']);

        return response()->json([
            'conversation_id' => $reponse->conversation_id,
            'reponse' => $reponse->contenu,
            'actions' => $reponse->actions ?? [],
        ]);
    }

    public function bienvenue(SyntheseVocale $synthese): Response
    {
        $fichierStatique = public_path('audio/voix-bienvenue.mp3');
        if (is_file($fichierStatique)) {
            return response((string) file_get_contents($fichierStatique), 200, [
                'Content-Type' => 'audio/mpeg',
                'Cache-Control' => 'public, max-age=86400',
            ]);
        }

        if (! $synthese->estConfiguree()) {
            return response()->noContent();
        }

        try {
            return response($synthese->synthetiser('Assistante Donalde.'), 200, [
                'Content-Type' => 'audio/mpeg',
                'Cache-Control' => 'public, max-age=3600',
            ]);
        } catch (Throwable) {
            return response()->noContent();
        }
    }
}
