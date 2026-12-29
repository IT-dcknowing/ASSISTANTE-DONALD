<?php

namespace Modules\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Modules\Agenda\Models\Evenement;
use Modules\Assistant\Contracts\MoteurDonalde;
use Modules\Assistant\Contracts\SyntheseVocale;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Services\Donald;
use Modules\Assistant\Services\PiecesJointes;
use Modules\Core\Models\AuditLog;
use Modules\Courriels\Models\Courriel;
use Modules\Taches\Models\Tache;
use Throwable;

class AssistantController extends Controller
{
    /** Longueur lue par fichier texte ou Office. */
    private const CARACTERES_MAX = 60000;

    /** Lignes lues par feuille Excel. */
    private const LIGNES_MAX = 1000;

    public function index(Request $request, MoteurDonalde $moteur, SyntheseVocale $synthese): View
    {
        $conversation = $request->query('conversation')
            ? Conversation::query()->find($request->query('conversation'))
            : null;

        $heure = now()->hour;
        $salutation = match (true) {
            $heure < 12 => 'Bonjour Constant, que faisons-nous ce matin ?',
            $heure < 18 => 'Bon après-midi Constant, que faisons-nous aujourd’hui ?',
            default => 'Bonsoir Constant, faisons le point sur votre journée.',
        };

        $suggestions = [];
        try {
            $nbTaches = Tache::query()->whereNull('terminee_at')->where('echeance_at', '<=', today()->endOfDay())->count();
            if ($nbTaches > 0) {
                $suggestions[] = "Point sur mes {$nbTaches} tâche(s) du jour";
            }
            $nbRdv = Evenement::query()->whereBetween('debut_at', [today()->startOfDay(), today()->endOfDay()])->count();
            if ($nbRdv > 0) {
                $suggestions[] = "Voir mes {$nbRdv} rendez-vous d’aujourd’hui";
            }
            $nbMails = Courriel::query()->where('recu_le', '>=', today()->subDays(2))->count();
            if ($nbMails > 0) {
                $suggestions[] = "Résumer mes {$nbMails} courriel(s) récents";
            }
        } catch (Throwable) {
        }

        if ($suggestions === []) {
            $suggestions = ['Qu’avons-nous de prévu aujourd’hui ?'];
        }

        return view('assistant::pages.discussion', [
            'conversation' => $conversation,
            'messages' => $conversation?->messages->map(fn ($m) => ['role' => $m->role, 'contenu' => $m->contenu, 'actions' => $m->actions ?? []])->values() ?? collect(),
            'conversations' => Conversation::query()->latest('updated_at')->limit(12)->get(),
            'moteurPret' => $moteur->estConfigure(),
            'voixClonee' => $synthese->estConfiguree(),
            'salutation' => $salutation,
            'suggestions' => $suggestions,
        ]);
    }

    public function envoyer(Request $request, Donald $donalde, PiecesJointes $piecesJointes): JsonResponse|RedirectResponse
    {
        $donnees = $request->validate([
            'message' => ['required_without:fichiers', 'nullable', 'string', 'max:4000'],
            'conversation' => ['nullable', 'integer', 'exists:conversations,id'],
            'fichiers' => ['nullable', 'array', 'max:10'],
            'fichiers.*' => ['file', 'max:25600'],
        ]);

        $texte = trim((string) ($donnees['message'] ?? ''));
        $ordre = $texte;
        $descriptions = [];
        $pieces = [];
        foreach ($request->file('fichiers', []) as $fichier) {
            ['piece' => $piece, 'probleme' => $probleme] = $piecesJointes->ranger($fichier);
            $nom = $fichier->getClientOriginalName();
            $mime = (string) $fichier->getMimeType();
            $tailleKo = max(1, (int) round($fichier->getSize() / 1024));
            $ext = strtolower((string) $fichier->getClientOriginalExtension());
            $extrait = '';
            $lu = $piece !== null;
            if ($piece !== null) {
                $pieces[] = $piece;
            }
            if (in_array($ext, ['txt', 'csv', 'json', 'md', 'log', 'xml'], true) && $fichier->getSize() <= 2_000_000) {
                $extrait = "\nContenu de « {$nom} » :\n".$this->extrait((string) file_get_contents($fichier->getRealPath()));
                $lu = true;
            } elseif (in_array($ext, ['xlsx', 'docx'], true) && class_exists(\ZipArchive::class)) {
                $extraitDoc = $this->extraireTexteOffice($fichier->getRealPath(), $ext);
                if ($extraitDoc !== '') {
                    $extrait = "\nContenu extrait de « {$nom} » :\n".$this->extrait($extraitDoc);
                    $lu = true;
                }
            }
            $descriptions[] = "- {$nom} ({$mime}, {$tailleKo} Ko".($lu ? '' : ', contenu NON LU : '.($probleme ?? 'format non pris en charge')).')'.$extrait;
        }

        if ($descriptions !== []) {
            $bloc = "Pièces jointes envoyées :\n".implode("\n", $descriptions);
            $texte = $texte !== '' ? "{$texte}\n\n{$bloc}" : $bloc;
        }

        $conversation = isset($donnees['conversation']) ? Conversation::query()->find($donnees['conversation']) : null;
        $reponse = $donalde->demander($texte, $conversation, ordre: $ordre, pieces: $pieces);

        if (! $request->expectsJson()) {
            return redirect()->route('assistant.index', ['conversation' => $reponse->conversation_id]);
        }

        return response()->json([
            'conversation' => $reponse->conversation_id,
            'reponse' => $reponse->contenu,
            'actions' => $reponse->actions ?? [],
        ]);
    }

    public function renommer(Request $request, Conversation $conversation): RedirectResponse
    {
        $titre = $request->validate(['titre' => ['required', 'string', 'max:120']])['titre'];

        $ancien = $conversation->titre;
        $conversation->update(['titre' => trim($titre)]);
        AuditLog::noter('conversation.renommee', $conversation, ['avant' => $ancien, 'apres' => $conversation->titre]);

        $ouverte = $request->integer('ouverte') ?: null;

        return redirect()->route('assistant.index', $ouverte ? ['conversation' => $ouverte] : [])->with('succes', 'Discussion renommée.');
    }

    /**
     * Supprime une discussion et tous ses messages.
     */
    public function supprimer(Request $request, int $conversation): RedirectResponse
    {
        $cible = Conversation::query()->find($conversation);
        if (! $cible) {
            return redirect()->route('assistant.index')->with('succes', 'Discussion déjà supprimée.');
        }

        AuditLog::noter('conversation.supprimee', $cible, ['titre' => $cible->titre, 'messages' => $cible->messages()->count()]);
        $cible->delete();

        // Retour sur la discussion ouverte, sauf si c'est celle qui vient d'être supprimée.
        $ouverte = $request->integer('ouverte') ?: null;
        $parametres = $ouverte && $ouverte !== $cible->id ? ['conversation' => $ouverte] : [];

        return redirect()->route('assistant.index', $parametres)->with('succes', 'Discussion supprimée.');
    }

    public function voix(Request $request, SyntheseVocale $synthese): Response
    {
        $texte = $request->validate(['texte' => ['required', 'string', 'max:2500']])['texte'];

        if (! $synthese->estConfiguree()) {
            return response()->noContent();
        }

        try {
            return response($synthese->synthetiser($texte), 200, ['Content-Type' => 'audio/mpeg', 'Cache-Control' => 'private, max-age=86400']);
        } catch (Throwable $exception) {
            Log::warning('Donalde : synthèse vocale indisponible', ['message' => $exception->getMessage()]);

            return response()->noContent();
        }
    }

    /**
     * Texte d'un fichier, en disant clairement s'il est coupé.
     */
    private function extrait(string $texte): string
    {
        $texte = mb_scrub(mb_check_encoding($texte, 'UTF-8') ? $texte : mb_convert_encoding($texte, 'UTF-8', 'Windows-1252'));
        $longueur = mb_strlen($texte);

        return $longueur <= self::CARACTERES_MAX
            ? $texte
            : mb_substr($texte, 0, self::CARACTERES_MAX)."\n[Fichier coupé ici : ".self::CARACTERES_MAX." caractères lus sur {$longueur}.]";
    }

    private function extraireTexteOffice(string $chemin, string $ext): string
    {
        $zip = new \ZipArchive;
        if ($zip->open($chemin) !== true) {
            return '';
        }

        try {
            if ($ext === 'docx') {
                $xml = $zip->getFromName('word/document.xml');

                return $xml ? trim((string) preg_replace(['/[^\S\n]+/', '/\n\s*\n+/'], [' ', "\n"], html_entity_decode(strip_tags(str_replace(['</w:p>', '</w:tc>'], ["\n", ' | '], $xml)), ENT_QUOTES | ENT_XML1))) : '';
            }

            // .xlsx : lecture des chaînes partagées puis des feuilles de calcul.
            $chaines = [];
            if (($shared = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
                preg_match_all('/<t[^>]*>(.*?)<\/t>/s', $shared, $m);
                $chaines = array_map('html_entity_decode', $m[1] ?? []);
            }

            $lignes = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $nomFichier = (string) $zip->getNameIndex($i);
                if (! preg_match('/^xl\/worksheets\/sheet\d+\.xml$/', $nomFichier)) {
                    continue;
                }
                $xml = $zip->getFromIndex($i);
                if (! $xml) {
                    continue;
                }
                $lignes[] = "[{$nomFichier}]";
                preg_match_all('/<row[^>]*>(.*?)<\/row>/s', $xml, $rows);
                $total = count($rows[1] ?? []);
                if ($total > self::LIGNES_MAX) {
                    $lignes[] = '[Feuille coupée : '.self::LIGNES_MAX." lignes lues sur {$total}.]";
                }
                foreach (array_slice($rows[1] ?? [], 0, self::LIGNES_MAX) as $row) {
                    preg_match_all('/<c([^>]*)>(?:.*?<v>(.*?)<\/v>)?(?:.*?<t[^>]*>(.*?)<\/t>)?.*?<\/c>/s', $row, $cells, PREG_SET_ORDER);
                    $valeurs = [];
                    foreach ($cells as $c) {
                        $attrs = $c[1] ?? '';
                        $v = $c[2] ?? '';
                        $tInline = $c[3] ?? '';
                        if ($tInline !== '') {
                            $valeurs[] = html_entity_decode($tInline);
                        } elseif (str_contains($attrs, 't="s"') && is_numeric($v)) {
                            $valeurs[] = $chaines[(int) $v] ?? $v;
                        } elseif ($v !== '') {
                            $valeurs[] = $v;
                        }
                    }
                    if ($valeurs !== []) {
                        $lignes[] = implode(' | ', $valeurs);
                    }
                }
            }

            return implode("\n", $lignes);
        } finally {
            $zip->close();
        }
    }
}
