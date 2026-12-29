<?php

namespace Modules\Integrations\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\View\View;
use Modules\Agenda\Contracts\SynchroCalendrier;
use Modules\Assistant\Contracts\MoteurDonalde;
use Modules\Assistant\Contracts\SyntheseVocale;
use Modules\Integrations\Contracts\TaskFlow;
use Modules\Integrations\Services\ClientFlow;
use Modules\Integrations\Services\WhatsApp;

/**
 * État des connexions au système d'information (cahier §7).
 */
class ConnexionsController extends Controller
{
    public function __invoke(MoteurDonalde $moteur, SyntheseVocale $voix, SynchroCalendrier $calendrier, WhatsApp $whatsApp, TaskFlow $taskFlow, ClientFlow $flow): View
    {
        $connexions = [
            ['nom' => 'Cerveau Claude', 'role' => 'Compréhension, rédaction, appels d’outils', 'actif' => $moteur->estConfigure()],
            ['nom' => 'Voix de Donalde', 'role' => 'Voix clonée (ElevenLabs) — sinon voix du navigateur', 'actif' => filled(config('assistant.voix.cle_api')) && filled(config('assistant.voix.voix_id'))],
            ['nom' => 'Google Agenda', 'role' => 'Un calendrier par pôle, synchronisé', 'actif' => $calendrier->estConfiguree()],
            ['nom' => 'WhatsApp', 'role' => 'Numéro API de Donalde ↔ votre WhatsApp habituel (vous seul)', 'actif' => $whatsApp->estConfigure()],
            ['nom' => 'E-mail', 'role' => 'Envoi des briefings et rapports', 'actif' => config('mail.default') !== 'log'],
        ];

        foreach (config('integrations.applications', []) as $cle => $application) {
            $lecture = $cle === 'taskflow' && $taskFlow->lectureSeule();
            $connexions[] = [
                'nom' => $application['nom'],
                'role' => $application['role'].($application['disponible'] ? '' : ' · bientôt').($lecture ? ' · lecture seule' : ''),
                'actif' => $lecture || ($application['disponible'] && $flow->estConfiguree($cle)),
            ];
        }

        $limites = [
            'Facebook, TikTok, Instagram' => 'Les API ne donnent pas accès aux messages privés d’un compte personnel. Donalde prépare les publications et les réponses ; vous publiez.',
            'WhatsApp vers des tiers' => 'Donalde ne contacte jamais un tiers seule : elle prépare un lien wa.me pré-rempli que vous envoyez.',
        ];

        return view('integrations::pages.connexions', compact('connexions', 'limites'));
    }
}
