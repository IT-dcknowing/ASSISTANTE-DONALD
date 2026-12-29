<?php

namespace Modules\Rituels\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Modules\Courriels\Enums\SuiviCourriel;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Services\Reprise;
use Modules\Rituels\Models\Bilan;
use Modules\Rituels\Services\BilanDuMois;
use Modules\Rituels\Services\EnvoiBilan;
use Modules\Rituels\Services\PdfBilan;

class BilanController extends Controller
{
    public function index(Request $request, Reprise $reprise, EnvoiBilan $envoi): View
    {
        $mois = $this->mois($request->query('mois'));
        $bilans = Bilan::query()->orderByDesc('mois')->get();
        $bilan = $mois === null ? $bilans->first() : $bilans->firstWhere('mois', $mois->format('Y-m'));
        $mois ??= $bilan?->debut() ?? now()->startOfMonth();

        if ($bilan !== null && $bilan->vu_le === null) {
            $bilan->update(['vu_le' => now()]);
        }

        $courriels = $bilan === null ? collect() : Courriel::query()
            ->whereIn('id', collect($bilan->contenu['urgents'])->merge($bilan->contenu['non_traites'])->merge($bilan->contenu['traites'])->merge($bilan->contenu['planning'])->map(fn (array $l): ?int => $l['id'] ?? $l['courriel_id'] ?? null)->filter()->unique())
            ->pluck('suivi', 'id');

        return view('rituels::bilan.index', [
            'bilan' => $bilan,
            'mois' => $mois,
            'choix' => $this->choix($bilans),
            'suivis' => $courriels->map(fn (SuiviCourriel $s): bool => $s === SuiviCourriel::ATraiter),
            'adresse' => $envoi->adresse(),
            'reprise' => $reprise->etat(),
        ]);
    }

    /**
     * Les faits s'affichent tout de suite ; la synthèse s'écrit ensuite.
     */
    public function faire(Request $request, BilanDuMois $bilans): RedirectResponse
    {
        $mois = $this->mois($request->input('mois')) ?? now()->startOfMonth();
        $bilan = $bilans->produire($mois, Bilan::DEMANDE, rediger: false);
        $bilan->update(['vu_le' => now()]);
        if ($bilan->seRedige()) {
            defer(fn () => app(BilanDuMois::class)->rediger($bilan))->always();
        }

        return redirect()->route('bilans.index', ['mois' => $bilan->mois])->with('succes', $bilan->titre().' fait.');
    }

    public function planning(Request $request, Bilan $bilan, BilanDuMois $bilans): RedirectResponse
    {
        $cle = $request->validate(['cle' => ['nullable', 'string', 'max:60']])['cle'] ?? null;
        $places = $bilans->placer($bilan, $cle);

        return redirect()->to(route('bilans.index', ['mois' => $bilan->mois]).'#planning')->with(...match ($places) {
            0 => ['alerte', 'Rien à ajouter : c’est déjà prévu ou déjà réglé.'],
            1 => ['succes', 'Ajouté à vos tâches.'],
            default => ['succes', "{$places} points ajoutés à vos tâches."],
        });
    }

    public function pdf(Request $request, Bilan $bilan, PdfBilan $pdf): JsonResponse|Response
    {
        // Ouvert à droite par un clic, comme tout document (resources/js/lecteur.js).
        if ($request->boolean('vue')) {
            return response()->json(['nom' => $bilan->nomDuFichier(), 'vue' => 'pdf', 'url' => $request->url()]);
        }

        return response($pdf->fabriquer($bilan), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('voir') ? 'inline' : 'attachment').'; filename="'.$bilan->nomDuFichier().'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function envoyer(Bilan $bilan, EnvoiBilan $envoi): RedirectResponse
    {
        $resultat = $envoi->envoyer($bilan);

        return back()->with($resultat['ok'] ? 'succes' : 'alerte', $resultat['message']);
    }

    public function adresse(Request $request, EnvoiBilan $envoi): RedirectResponse
    {
        $adresse = $request->validate(['adresse' => ['nullable', 'string', 'max:255']])['adresse'] ?? null;
        if (! $envoi->confirmer($adresse)) {
            return back()->with('alerte', 'Cette adresse n’est pas l’une des vôtres. Rien n’a changé.');
        }

        return back()->with('succes', $adresse === null ? 'Le bilan ne partira plus par mail.' : "C’est noté : le bilan de chaque mois partira à {$adresse}.");
    }

    private function mois(mixed $saisie): ?Carbon
    {
        if (! is_string($saisie) || preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $saisie) !== 1) {
            return null;
        }
        $mois = Carbon::createFromFormat('!Y-m', $saisie);

        return $mois->isFuture() ? null : $mois;
    }

    /**
     * Mois qui ont un bilan, plus le mois en cours et les deux d'avant.
     *
     * @param  Collection<int, Bilan>  $bilans
     * @return array<string, string>
     */
    private function choix(Collection $bilans): array
    {
        return collect(range(0, 2))->map(fn (int $n): string => now()->startOfMonth()->subMonths($n)->format('Y-m'))
            ->merge($bilans->pluck('mois'))->unique()->sortDesc()
            ->mapWithKeys(fn (string $m): array => [$m => ucfirst(Carbon::createFromFormat('!Y-m', $m)->translatedFormat('F Y'))])->all();
    }
}
