<?php

namespace Modules\Courriels\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Courriels\Contracts\BoiteMail;
use Modules\Courriels\Contracts\Resumeur;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Services\Releve;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Courriels du propriétaire, regroupés par expéditeur, avec les résumés de Donald.
 */
class CourrielsController extends Controller
{
    public function index(Request $request, BoiteMail $boite, Resumeur $resumeur): View
    {
        $periode = $request->query('periode') === 'toutes' ? 'toutes' : $this->periode($request);
        $boiteActive = $request->filled('boite') ? (int) $request->query('boite') : null;
        $dateDebut = trim((string) $request->query('date_debut', ''));
        $dateFin = trim((string) $request->query('date_fin', ''));

        $requete = Courriel::query()
            ->when($boiteActive !== null, fn ($q) => $q->where('boite_mail_id', $boiteActive));

        if ($dateDebut !== '' || $dateFin !== '') {
            if ($dateDebut !== '') {
                $requete->where('recu_le', '>=', Carbon::parse($dateDebut)->startOfDay());
            }
            if ($dateFin !== '') {
                $requete->where('recu_le', '<=', Carbon::parse($dateFin)->endOfDay());
            }
        } elseif ($periode !== 'toutes') {
            $requete->recusDepuis(Courriel::PERIODES[$periode]);
        }

        /** @var Collection<string, Collection<int, Courriel>> $expediteurs */
        $expediteurs = $requete
            ->latest('recu_le')
            ->limit(300)
            ->get()
            ->groupBy('expediteur_email');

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
        ]);
    }

    public function telechargerPiece(Courriel $courriel, int $index): StreamedResponse
    {
        $piece = ($courriel->pieces_jointes ?? [])[$index] ?? abort(404);
        $chemin = (string) ($piece['chemin'] ?? '');
        abort_unless($chemin !== '' && Storage::disk('local')->exists($chemin), 404);

        return Storage::disk('local')->download($chemin, (string) ($piece['nom'] ?? 'piece-jointe'));
    }

    public function relever(Request $request, Releve $releve, BoiteMail $boite): RedirectResponse
    {
        $multi = BoiteMailConfig::query()->where('actif', true)->exists();
        if (! $boite->estConfiguree() && ! $multi) {
            return back()->with('alerte', 'Aucune boîte mail configurée : ajoutez vos boîtes (Mail DCK / Mail Google) ou renseignez la console.');
        }

        try {
            $nouveaux = $releve->releverTout();
            $releve->resumerEnAttente(10);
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
            return back()->with('alerte', 'Donald ne peut pas rédiger la synthèse : le cerveau Claude n’est pas branché ou ne répond pas.');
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
