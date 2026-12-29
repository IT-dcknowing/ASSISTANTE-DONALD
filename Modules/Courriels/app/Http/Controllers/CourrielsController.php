<?php

namespace Modules\Courriels\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Assistant\Services\VueFichier;
use Modules\Courriels\Contracts\BoiteMail;
use Modules\Courriels\Contracts\Resumeur;
use Modules\Courriels\Enums\CategorieCourriel;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Models\PropositionCourriel;
use Modules\Courriels\Services\Decisions;
use Modules\Courriels\Services\Releve;
use Modules\Courriels\Services\Reponses;
use Modules\Courriels\Services\Tri;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Courriels du propriétaire, regroupés par expéditeur, avec les résumés de Donalde.
 */
class CourrielsController extends Controller
{
    public function index(Request $request, BoiteMail $boite, Resumeur $resumeur): View
    {
        $periode = $request->query('periode') === 'toutes' ? 'toutes' : $this->periode($request);
        $boiteActive = $request->filled('boite') ? (int) $request->query('boite') : null;
        $dateDebut = trim((string) $request->query('date_debut', ''));
        $dateFin = trim((string) $request->query('date_fin', ''));
        $categorie = CategorieCourriel::tryFrom((string) $request->query('categorie', ''));
        $aTraiter = $request->boolean('a_traiter');

        $requete = Courriel::query()
            ->when($boiteActive !== null, fn ($q) => $q->where('boite_mail_id', $boiteActive));

        if ($aTraiter) {
            $requete->aTraiter();
        } elseif ($dateDebut !== '' || $dateFin !== '') {
            if ($dateDebut !== '') {
                $requete->where('recu_le', '>=', Carbon::parse($dateDebut)->startOfDay());
            }
            if ($dateFin !== '') {
                $requete->where('recu_le', '<=', Carbon::parse($dateFin)->endOfDay());
            }
        } elseif ($periode !== 'toutes') {
            $requete->recusDepuis(Courriel::PERIODES[$periode]);
        }

        $parCategorie = (clone $requete)->whereNotNull('categorie')->toBase()->selectRaw('categorie, count(*) as nombre')->groupBy('categorie')->pluck('nombre', 'categorie');

        /** @var Collection<string, Collection<int, Courriel>> $expediteurs  par tranche d'échéance pour « À traiter », sinon par expéditeur */
        $expediteurs = $requete
            ->when($categorie, fn ($q) => $q->where('categorie', $categorie->value))
            ->when($aTraiter, fn ($q) => $q->parEcheance(), fn ($q) => $q->latest('recu_le'))
            ->limit(300)
            ->get()
            ->groupBy(fn (Courriel $c): string => $aTraiter ? $c->trancheEcheance() : $c->expediteur_email);

        return view('courriels::pages.index', [
            'periode' => $periode,
            'boiteActive' => $boiteActive,
            'dateDebut' => $dateDebut,
            'dateFin' => $dateFin,
            'boites' => BoiteMailConfig::query()->orderBy('fournisseur')->orderBy('id')->get(),
            'expediteurs' => $expediteurs,
            'total' => $expediteurs->sum(fn (Collection $messages): int => $messages->count()),
            'configuree' => $boite->estConfiguree() || BoiteMailConfig::query()->where('actif', true)->exists(),
            'moteur' => $resumeur->estDisponible(),
            'derniere' => Courriel::query()->max('created_at'),
            'categorie' => $categorie,
            'parCategorie' => $parCategorie,
            'aTraiter' => $aTraiter,
            'nombreATraiter' => Courriel::query()->aTraiter()->count(),
        ]);
    }

    public function show(Courriel $courriel): View
    {
        return view('courriels::pages.show', [
            'courriel' => $courriel->load('propositions'),
            'categories' => CategorieCourriel::options(),
        ]);
    }

    /**
     * Suivi dans Donalde : traité, remis à traiter ou reclassé. La boîte réelle n'est pas modifiée.
     */
    public function suivre(Request $request, Courriel $courriel, Decisions $decisions): RedirectResponse
    {
        $donnees = $request->validate([
            'action' => ['required', Rule::in(['traite', 'rouvrir', 'classer'])],
            'categorie' => ['required_if:action,classer', Rule::enum(CategorieCourriel::class)],
        ]);

        match ($donnees['action']) {
            'traite' => $decisions->marquerTraite($courriel),
            'rouvrir' => $decisions->rouvrir($courriel),
            'classer' => $decisions->reclasser($courriel, CategorieCourriel::from($donnees['categorie'])),
        };

        return back()->with('succes', match ($donnees['action']) {
            'traite' => 'Courriel marqué comme traité.',
            'rouvrir' => 'Courriel remis à traiter.',
            'classer' => 'Classement corrigé : j’en tiendrai compte pour les prochains messages de cet expéditeur.',
        });
    }

    /**
     * Relit un message avec ses documents, quand ils n'ont pas été lus à la réception.
     */
    public function lireDocuments(Courriel $courriel, Tri $tri): RedirectResponse
    {
        return $tri->relireAvecDocuments($courriel)
            ? back()->with('succes', 'Message et documents lus.')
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

        return redirect()->route('courriels.index', ['periode' => $periode])
            ->with('synthese', ['expediteur' => $donnees['expediteur'], 'texte' => $synthese]);
    }

    private function periode(Request $request): string
    {
        $periode = (string) $request->query('periode', 'semaine');

        return array_key_exists($periode, Courriel::PERIODES) ? $periode : 'semaine';
    }
}
