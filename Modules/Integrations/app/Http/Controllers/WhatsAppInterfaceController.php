<?php

namespace Modules\Integrations\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Contacts\Models\Contact;
use Modules\Core\Models\AuditLog;
use Modules\Courriels\Models\Courriel;
use Modules\Integrations\Models\MessageWhatsApp;
use Modules\Integrations\Services\WhatsApp;
use Modules\Messages\Services\Expedition;
use Modules\Tiers\Models\Tiers;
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
            ? MessageWhatsApp::query()->where('numero', $numeroActif)->latest('id')->limit(100)->get()->reverse()->values()
            : collect();

        $contacts = $this->contactsSynchronises();
        $contactActif = $numeroActif !== ''
            ? $contacts->first(fn (array $c): bool => $c['numero'] !== '' && $c['numero'] === $numeroActif)
            : null;

        return view('integrations::pages.whatsapp', [
            'configure' => $whatsApp->estConfigure(),
            'modeleDefaut' => (string) config('integrations.whatsapp.modele_rituel'),
            'langueDefaut' => (string) config('integrations.whatsapp.langue_modele', 'fr'),
            'webhookUrl' => url('/passerelle/webhooks/whatsapp'),
            'conversations' => $conversations,
            'contacts' => $contacts,
            'contactActif' => $contactActif,
            'numeroActif' => $numeroActif,
            'messages' => $messages,
        ]);
    }

    public function creerContact(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:120'],
            'numero' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:180'],
        ]);

        $numero = preg_replace('/\D/', '', $donnees['numero']);
        if (strlen($numero) < 8) {
            return back()->with('alerte', 'Numéro invalide (format international, ex. 2250700000000).');
        }

        $contact = Contact::query()->updateOrCreate(
            ['whatsapp' => $numero],
            [
                'nom' => trim($donnees['nom']),
                'telephone' => $numero,
                'email' => filled($donnees['email']) ? trim((string) $donnees['email']) : null,
                'canal_prefere' => 'whatsapp',
            ],
        );

        AuditLog::noter('whatsapp.contact_cree', $contact, ['numero' => $numero]);

        return redirect()->route('integrations.whatsapp.index', ['numero' => $numero])->with('succes', "Contact « {$contact->nom} » enregistré.");
    }

    /**
     * Synchronise les contacts de l'application (Contacts + Clients/Fournisseurs + Courriels).
     */
    private function contactsSynchronises()
    {
        $liste = collect();

        foreach (Contact::query()->orderBy('nom')->get() as $c) {
            $num = preg_replace('/\D/', '', (string) ($c->whatsapp ?: $c->telephone));
            $liste->push([
                'nom' => $c->nom,
                'numero' => $num,
                'email' => $c->email,
                'source' => Contact::RELATIONS[$c->relation] ?? 'Contact',
            ]);
        }

        foreach (Tiers::query()->where('actif', true)->orderBy('raison_sociale')->get() as $t) {
            $num = preg_replace('/\D/', '', (string) ($t->whatsapp ?: $t->telephone));
            if ($num === '' && blank($t->email)) {
                continue;
            }
            $liste->push([
                'nom' => $t->nomAffiche(),
                'numero' => $num,
                'email' => $t->email,
                'source' => $t->type->libelle(),
            ]);
        }

        foreach (Courriel::query()->select('expediteur_nom', 'expediteur_email')->distinct()->limit(100)->get() as $m) {
            if (blank($m->expediteur_email)) {
                continue;
            }
            $liste->push([
                'nom' => $m->expediteur_nom ?: $m->expediteur_email,
                'numero' => '',
                'email' => $m->expediteur_email,
                'source' => 'Mail',
            ]);
        }

        return $liste
            ->unique(fn (array $c): string => ($c['numero'] !== '' ? 'n:'.$c['numero'] : 'e:'.strtolower((string) $c['email'])))
            ->sortBy('nom', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    public function envoyer(Request $request, WhatsApp $whatsApp, Expedition $expedition): RedirectResponse
    {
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

        if (! $whatsApp->estConfigure()) {
            if ($donnees['mode'] === 'modele' || $fichiers !== []) {
                return back()->withInput()->with('alerte', 'Configuration pas terminée : WhatsApp n’est pas encore relié. Je peux garder un message écrit, pas un fichier ni un modèle. Rien n’est parti.');
            }
            $expedition->garder('whatsapp', $numero, trim((string) $donnees['texte']));

            return back()->with('alerte', Expedition::pasPret('whatsapp'));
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
                $langue = trim((string) ($donnees['langue'] ?? '')) ?: null;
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
