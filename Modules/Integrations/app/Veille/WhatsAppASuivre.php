<?php

namespace Modules\Integrations\Veille;

use Illuminate\Support\Str;
use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Models\Setting;
use Modules\Core\Support\ActionProposee;
use Modules\Core\Support\PointAttention;
use Modules\Integrations\Models\MessageWhatsApp;

/**
 * Conversations WhatsApp dont le dernier mot est au correspondant. Une réponse
 * faite depuis le téléphone est invisible pour l'application : « C'est réglé »
 * clôt le point.
 */
class WhatsAppASuivre implements SourceDePoints
{
    public function points(): iterable
    {
        $derniers = MessageWhatsApp::query()->where('recu_le', '>=', now()->subDays(14))
            ->selectRaw('MAX(id) as id')->groupBy('numero')->pluck('id');

        $messages = MessageWhatsApp::query()->whereIn('id', $derniers)
            ->where('direction', 'entrant')->where('est_proprietaire', false)
            ->oldest('recu_le')->limit(30)->get();

        $delai = max(1, (int) Setting::lire('suivi.delai_reponse', 48));

        foreach ($messages as $message) {
            $nom = $message->nom_contact ?: '+'.$message->numero;

            yield new PointAttention(
                cle: "whatsapp:{$message->id}",
                titre: "WhatsApp de {$nom} sans réponse",
                lien: route('integrations.whatsapp.index', ['numero' => $message->numero]),
                detail: '« '.Str::limit(trim((string) $message->contenu), 140).' », '.$message->recu_le->diffForHumans(),
                rappelDes: $message->recu_le->copy()->addHours($delai),
                actions: [ActionProposee::parOutil('tache', 'M’en faire une tâche', 'creer_tache', [
                    'titre' => mb_substr("Répondre à {$nom} sur WhatsApp", 0, 250),
                    'pole' => 'cabinet',
                    'echeance' => (now()->hour < 16 ? today() : today()->addDay())->setTime(17, 0)->toIso8601String(),
                    'interlocuteur' => mb_substr($nom, 0, 250),
                ], 'tache')],
                regler: fn (): array => ['ok' => true, 'resume' => 'C’est noté.'],
            );
        }
    }
}
