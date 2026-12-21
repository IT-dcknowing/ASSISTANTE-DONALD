<?php

namespace Modules\Integrations\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Models\AuditLog;
use Modules\Integrations\Models\MessageWhatsApp;
use Modules\Integrations\Services\WhatsApp;
use Throwable;

/**
 * Interface WhatsApp intégrée : consulter toutes les conversations reçues/envoyées
 * et écrire directement depuis l'application (en message libre ou modèle Meta).
 */
class WhatsAppInterfaceController extends Controller
{
    public function index(Request $request, WhatsApp $whatsApp): View
    {
        $conversations = MessageWhatsApp::query()
            ->selectRaw('numero, MAX(nom_contact) as nom_contact, MAX(id) as dernier_id, COUNT(*) as total')
            ->groupBy('numero')
            ->orderByDesc('dernier_id')
            ->get()
            ->map(function ($ligne) {
                $dernier = MessageWhatsApp::query()->find($ligne->dernier_id);

                return [
                    'numero' => $ligne->numero,
                    'nom_contact' => $ligne->nom_contact ?: $ligne->numero,
                    'total' => (int) $ligne->total,
                    'apercu' => $dernier?->contenu ?? '',
                    'date' => ($dernier?->recu_le ?? $dernier?->created_at)?->diffForHumans(),
                    'est_proprietaire' => (bool) ($dernier?->est_proprietaire ?? false),
                ];
            });

        $numeroActif = preg_replace('/\D/', '', (string) $request->query('numero', ''));
        if ($numeroActif === '' && $conversations->isNotEmpty()) {
            $numeroActif = (string) $conversations->first()['numero'];
        }

        $messages = $numeroActif !== ''
            ? MessageWhatsApp::query()->where('numero', $numeroActif)->orderBy('id')->limit(100)->get()
            : collect();

        return view('integrations::pages.whatsapp', [
            'configure' => $whatsApp->estConfigure(),
            'modeleDefaut' => (string) config('integrations.whatsapp.modele_rituel'),
            'webhookUrl' => url('/passerelle/webhooks/whatsapp'),
            'conversations' => $conversations,
            'numeroActif' => $numeroActif,
            'messages' => $messages,
        ]);
    }

    public function envoyer(Request $request, WhatsApp $whatsApp): RedirectResponse
    {
        if (! $whatsApp->estConfigure()) {
            return back()->with('alerte', 'WhatsApp Cloud API n’est pas encore configuré dans Console Super Admin › Connexions › WhatsApp & SMS.');
        }

        $donnees = $request->validate([
            'numero' => ['required', 'string', 'max:30'],
            'mode' => ['required', 'in:libre,modele'],
            'texte' => ['nullable', 'string', 'max:4000'],
            'fichiers' => ['nullable', 'array', 'max:5'],
            'fichiers.*' => ['file', 'max:16384'],
            'modele' => ['required_if:mode,modele', 'nullable', 'string', 'max:120'],
            'langue' => ['nullable', 'string', 'max:16'],
            'variables' => ['nullable', 'string', 'max:1000'],
        ]);

        $numero = preg_replace('/\D/', '', $donnees['numero']);
        if (strlen($numero) < 8) {
            return back()->with('alerte', 'Numéro WhatsApp invalide (utilisez le format international, ex. 2250700000000).');
        }

        $fichiers = $request->file('fichiers', []);
        if ($donnees['mode'] === 'libre' && trim((string) ($donnees['texte'] ?? '')) === '' && $fichiers === []) {
            return back()->with('alerte', 'Écrivez un message ou joignez un fichier.');
        }

        try {
            $nomsPieces = [];
            foreach ($fichiers as $fichier) {
                $nom = $fichier->getClientOriginalName();
                $mime = (string) ($fichier->getMimeType() ?: 'application/octet-stream');
                $whatsApp->envoyerFichier($numero, $fichier->getRealPath(), $nom, $mime);
                $nomsPieces[] = $nom;
            }

            if ($donnees['mode'] === 'modele') {
                $vars = collect(explode('|', (string) ($donnees['variables'] ?? '')))
                    ->map(fn (string $v): string => trim($v))
                    ->filter(fn (string $v): bool => $v !== '')
                    ->values()
                    ->all();
                $langue = trim((string) ($donnees['langue'] ?? '')) ?: 'fr';
                $modele = trim((string) $donnees['modele']);
                $whatsApp->envoyerModele($numero, $modele, $vars, $langue);
                $contenuEnregistre = "[Modèle : {$modele}] ".($vars !== [] ? implode(' · ', $vars) : '');
                $type = 'template';
            } else {
                $texte = trim((string) ($donnees['texte'] ?? ''));
                if ($texte !== '') {
                    $whatsApp->envoyerTexte($numero, $texte);
                }
                $contenuEnregistre = $texte.($nomsPieces !== [] ? "\n[Fichier(s) : ".implode(', ', $nomsPieces).']' : '');
                $type = $nomsPieces !== [] && $texte === '' ? 'document' : 'text';
            }

            MessageWhatsApp::query()->create([
                'direction' => 'sortant',
                'numero' => $numero,
                'type' => $type,
                'contenu' => trim($contenuEnregistre),
                'est_proprietaire' => $whatsApp->estLeProprietaire($numero),
                'recu_le' => now(),
            ]);

            AuditLog::noter('whatsapp.interface_envoi', null, ['numero' => $numero, 'mode' => $donnees['mode']]);

            return redirect()->route('integrations.whatsapp.index', ['numero' => $numero])->with('succes', "Message WhatsApp envoyé à {$numero}.");
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, '131070')) {
                $msg = 'Meta bloque cet envoi (#131070) car une autre application (Infobip / WhatsApp Business App) contrôle actuellement ce fil. Utilisez un numéro dédié Cloud API ou répondez depuis l’application qui détient le fil.';
            }

            return back()->with('alerte', 'Erreur Meta WhatsApp : '.$msg)->withInput();
        }
    }
}
