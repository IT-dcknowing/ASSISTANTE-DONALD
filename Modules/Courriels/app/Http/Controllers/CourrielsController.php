<?php

namespace Modules\Courriels\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Assistant\Services\VueFichier;
use Modules\Courriels\Contracts\BoiteMail;
use Modules\Courriels\Contracts\Resumeur;
use Modules\Courriels\Enums\CategorieCourriel;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Models\PropositionCourriel;
use Modules\Courriels\Models\ResumeAnciens;
use Modules\Courriels\Services\AnciensCourriels;
use Modules\Courriels\Services\Classement;
use Modules\Courriels\Services\Decisions;
use Modules\Courriels\Services\Releve;
use Modules\Courriels\Services\Reponses;
use Modules\Courriels\Services\Reprise;
use Modules\Courriels\Services\Tri;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Courriels du propriétaire, avec les explications de Donalde.
 */
class CourrielsController extends Controller
{
    private const PAR_PAGE = 40;

    public function index(Request $request, BoiteMail $boite, Resumeur $resumeur, Reprise $reprise): View
    {
        $filtres = $this->filtres($request);
        $aTraiter = $filtres['a_traiter'] !== null;
        $categorie = CategorieCourriel::tryFrom((string) $filtres['categorie']);

        // Chaque nombre affiché est celui de la liste qu'il ouvre : mêmes boîte, recherche et période.
        $base = Courriel::query()
            ->when($filtres['boite'], fn (Builder $q, int $id) => $q->where('boite_mail_id', $id))
            ->when($filtres['expediteur'], fn (Builder $q, string $adresse) => $q->where('expediteur_email', $adresse))
            ->when($filtres['q'], function (Builder $q, string $cherche): void {
                $motif = '%'.addcslashes($cherche, '%_\\').'%';
                $q->where(fn (Builder $q) => $q->where('sujet', 'like', $motif)->orWhere('resume', 'like', $motif)
                    ->orWhere('expediteur_nom', 'like', $motif)->orWhere('expediteur_email', 'like', $motif)->orWhere('extrait', 'like', $motif));
            });
        $surLaPeriode = $this->surLaPeriode(clone $base, $filtres);

        $parCategorie = (clone $surLaPeriode)->toBase()->selectRaw('categorie, count(*) as nombre')->groupBy('categorie')->pluck('nombre', 'categorie');
        $secondaires = CategorieCourriel::secondaires();

        $requete = $aTraiter ? (clone $base)->aTraiter()->parEcheance() : $surLaPeriode->latest('recu_le')->latest('id');
        $requete->when($categorie, fn (Builder $q) => $q->where('categorie', $categorie->value))
            // Vue de départ : ce que des personnes ont écrit. Le reste est compté juste à côté.
            ->when(! $aTraiter && $categorie === null && $filtres['tous'] === null && $filtres['expediteur'] === null && $filtres['q'] === null,
                fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('categorie')->orWhereNotIn('categorie', $secondaires)));

        $courriels = $requete->paginate(self::PAR_PAGE)->withQueryString();
        $clients = (clone $surLaPeriode)->where('categorie', CategorieCourriel::Client->value)->toBase()->distinct()->pluck('expediteur_email');

        return view('courriels::pages.index', [
            'filtres' => $filtres,
            'categorie' => $categorie,
            'aTraiter' => $aTraiter,
            'courriels' => $courriels,
            'groupes' => $courriels->getCollection()->groupBy(fn (Courriel $c): string => $aTraiter ? $c->trancheEcheance() : $c->jourEnClair()),
            'parCategorie' => $parCategorie,
            'nombreClients' => Classement::compter($clients),
            'nombreATraiter' => (clone $base)->aTraiter()->count(),
            'nombreTotal' => $parCategorie->sum(),
            'nombrePrincipal' => $parCategorie->except($secondaires)->sum(),
            'boites' => BoiteMailConfig::query()->orderBy('identifiant')->get(),
            'mois' => $this->moisPresents(),
            'configuree' => $boite->estConfiguree() || BoiteMailConfig::query()->where('actif', true)->exists(),
            'moteur' => $resumeur->estDisponible(),
            'derniere' => BoiteMailConfig::query()->max('derniere_releve_at') ?? Courriel::query()->max('created_at'),
            'reprise' => $reprise->etat(),
            'anciens' => ResumeAnciens::dernier(),
            'expediteur' => $filtres['expediteur'] === null ? null : (clone $base)->latest('recu_le')->first(),
        ]);
    }

    /**
     * @return array{boite: ?int, q: ?string, periode: string, date_debut: ?string, date_fin: ?string, categorie: ?string, a_traiter: ?int, tous: ?int, expediteur: ?string}
     */
    private function filtres(Request $request): array
    {
        $texte = fn (string $cle, int $maximum = 120): ?string => is_string($v = $request->query($cle)) && trim($v) !== '' ? mb_substr(trim($v), 0, $maximum) : null;
        $date = fn (string $cle): ?string => Carbon::canBeCreatedFromFormat((string) $texte($cle), 'Y-m-d') ? $texte($cle) : null;
        $periode = (string) $texte('periode');
        $connue = in_array($periode, ['toutes', 'dates', ...array_keys(Courriel::PERIODES)], true) || Carbon::canBeCreatedFromFormat($periode, 'Y-m');

        return [
            'boite' => $request->integer('boite') ?: null,
            'q' => $texte('q'),
            'periode' => $date('date_debut') || $date('date_fin') ? 'dates' : ($connue && $periode !== 'dates' ? $periode : 'mois'),
            'date_debut' => $date('date_debut'),
            'date_fin' => $date('date_fin'),
            'categorie' => CategorieCourriel::tryFrom((string) $texte('categorie'))?->value,
            'a_traiter' => $request->boolean('a_traiter') ? 1 : null,
            'tous' => $request->boolean('tous') ? 1 : null,
            'expediteur' => $texte('expediteur', 255),
        ];
    }

    /**
     * @param  Builder<Courriel>  $requete
     * @param  array<string, mixed>  $filtres
     * @return Builder<Courriel>
     */
    private function surLaPeriode(Builder $requete, array $filtres): Builder
    {
        $periode = $filtres['periode'];

        return match (true) {
            $periode === 'toutes' => $requete,
            $periode === 'dates' => $requete
                ->when($filtres['date_debut'], fn (Builder $q, string $d) => $q->where('recu_le', '>=', Carbon::parse($d)->startOfDay()))
                ->when($filtres['date_fin'], fn (Builder $q, string $d) => $q->where('recu_le', '<=', Carbon::parse($d)->endOfDay())),
            isset(Courriel::PERIODES[$periode]) => $requete->recusDepuis(Courriel::PERIODES[$periode]),
            default => $requete->whereBetween('recu_le', [($debut = Carbon::createFromFormat('!Y-m', $periode)), $debut->copy()->endOfMonth()]),
        };
    }

    /**
     * Mois où il y a des messages, du plus récent au plus ancien.
     *
     * @return array<string, string>
     */
    private function moisPresents(): array
    {
        $premier = Courriel::query()->min('recu_le');
        $mois = [];
        for ($m = today()->startOfMonth(); $premier !== null && count($mois) < 6 && $m->copy()->endOfMonth()->gte($premier); $m->subMonth()) {
            $mois[$m->format('Y-m')] = ucfirst($m->translatedFormat('F Y'));
        }

        return $mois;
    }

    /**
     * Tous les messages déjà là quand les boîtes ont été reliées, en un seul résumé.
     */
    public function anciens(AnciensCourriels $anciens, Reprise $reprise): View
    {
        $resume = ResumeAnciens::dernier();
        if ($resume !== null && $resume->vu_le === null) {
            $resume->update(['vu_le' => now()]);
        }

        return view('courriels::pages.anciens', [
            'resume' => $resume,
            'attente' => $anciens->enAttente()->limit(30)->get(),
            'nombre' => $anciens->enAttente()->count(),
            'reprise' => $reprise->etat(),
        ]);
    }

    public function show(Courriel $courriel): View
    {
        return view('courriels::pages.show', [
            'courriel' => $courriel->load('propositions'),
            'categories' => CategorieCourriel::options(),
            'domaine' => Classement::domainePropre($courriel->expediteur_email),
        ]);
    }

    /**
     * Suivi dans Donalde : traité, remis à traiter ou reclassé. La boîte réelle n'est pas modifiée.
     */
    public function suivre(Request $request, Courriel $courriel, Decisions $decisions): RedirectResponse
    {
        $donnees = $request->validate([
            'action' => ['required', Rule::in(['traite', 'rouvrir', 'classer'])],
            'categorie' => ['required_if:action,classer', Rule::in(array_keys(CategorieCourriel::options()))],
            'domaine' => ['nullable', 'boolean'],
        ]);

        $nombre = 0;
        match ($donnees['action']) {
            'traite' => $decisions->marquerTraite($courriel),
            'rouvrir' => $decisions->rouvrir($courriel),
            'classer' => $nombre = $decisions->reclasser($courriel, CategorieCourriel::from($donnees['categorie']), $request->has('domaine') ? $request->boolean('domaine') : null),
        };

        return back()->with('succes', match ($donnees['action']) {
            'traite' => 'Courriel marqué comme traité.',
            'rouvrir' => 'Courriel remis à traiter.',
            'classer' => ($nombre > 1 ? "{$nombre} messages reclassés" : 'Message reclassé').'. Les prochains de cet expéditeur le seront aussi.',
        });
    }

    /**
     * Explique un message à la demande, avec ses documents : ancien message, ou documents pas lus à la réception.
     */
    public function lireDocuments(Courriel $courriel, Tri $tri): RedirectResponse
    {
        return $tri->relireAvecDocuments($courriel)
            ? back()->with('succes', empty($courriel->pieces_jointes) ? 'Mail expliqué.' : 'Mail et documents lus.')
            : back()->with('alerte', 'Lecture impossible pour le moment : le cerveau Claude n’est pas branché ou ne répond pas.');
    }

    public function decider(Request $request, PropositionCourriel $proposition, Decisions $decisions): RedirectResponse
    {
        $decision = $request->validate(['decision' => ['required', Rule::in(['accepter', 'ecarter'])]])['decision'];

        if ($decision === 'ecarter') {
            return $decisions->ecarter($proposition)
                ? back()->with('succes', 'Proposition écartée.')
                : back()->with('alerte', 'Cette proposition a déjà été traitée.');
        }

        $reponse = $decisions->accepter($proposition);
        $retour = $reponse['ok'] && ($reponse['resultat']['ouvrir'] ?? false) ? redirect()->route('messages.index') : back();

        return $retour->with($reponse['ok'] ? 'succes' : 'alerte', $reponse['message']);
    }

    /**
     * Document joint : ouvert à droite ou téléchargé.
     */
    public function piece(Request $request, Courriel $courriel, int $index, VueFichier $vues): Response
    {
        $piece = ($courriel->pieces_jointes ?? [])[$index] ?? abort(404);

        return $vues->servir($request, (string) ($piece['chemin'] ?? ''), (string) ($piece['nom'] ?? 'document'), (string) ($piece['type'] ?? ''), $courriel->suspect);
    }

    public function relever(Releve $releve, BoiteMail $boite, Tri $tri, Reponses $reponses): RedirectResponse
    {
        $multi = BoiteMailConfig::query()->where('actif', true)->exists();
        if (! $boite->estConfiguree() && ! $multi) {
            return back()->with('alerte', 'Aucune boîte mail configurée : ajoutez vos boîtes (Mail DCK / Mail Google) ou renseignez la console.');
        }

        try {
            $nouveaux = $releve->releverTout();
            // Quelques messages tout de suite ; le planificateur analyse la suite dans les dix minutes.
            $tri->trierEnAttente(5);
            $reponses->rapprocher();
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('alerte', 'Relève impossible pour le moment : vérifiez les réglages de la boîte mail.');
        }

        return back()->with('succes', $nouveaux === 0 ? 'Aucun nouveau courriel.' : "{$nouveaux} nouveau(x) courriel(s).");
    }

    public function synthetiser(Request $request, Resumeur $resumeur): RedirectResponse
    {
        $donnees = $request->validate([
            'expediteur' => ['required', 'email', 'max:255'],
            'periode' => ['nullable', Rule::in(array_keys(Courriel::PERIODES))],
        ]);
        $periode = $donnees['periode'] ?? 'semaine';

        $courriels = Courriel::query()
            ->where('expediteur_email', $donnees['expediteur'])
            ->recusDepuis(Courriel::PERIODES[$periode])
            ->latest('recu_le')
            ->limit(20)
            ->get();

        if ($courriels->isEmpty()) {
            return back()->with('alerte', 'Aucun courriel de cet expéditeur sur la période.');
        }

        $synthese = $resumeur->synthetiser($courriels->first()->expediteur(), $courriels->map(fn (Courriel $c): array => [
            'date' => (string) $c->recu_le?->format('d/m/Y H:i'),
            'sujet' => (string) $c->sujet,
            'texte' => (string) ($c->corps ?: $c->extrait),
        ])->values()->all());

        if ($synthese === null) {
            return back()->with('alerte', 'Donalde ne peut pas rédiger la synthèse : le cerveau Claude n’est pas branché ou ne répond pas.');
        }

        return redirect()->route('courriels.index', ['expediteur' => $donnees['expediteur'], 'periode' => $periode])
            ->with('synthese', ['expediteur' => $donnees['expediteur'], 'texte' => $synthese]);
    }
}
