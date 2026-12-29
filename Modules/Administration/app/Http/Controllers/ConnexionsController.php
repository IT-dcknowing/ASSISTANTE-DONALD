<?php

namespace Modules\Administration\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Administration\Services\Connexions;
use Modules\Core\Models\AuditLog;
use Modules\Courriels\Models\BoiteMailConfig;

/**
 * Gestion des connexions (clés API, jetons, adresses) : chiffrées en base,
 * jamais réaffichées, chaque modification journalisée.
 */
class ConnexionsController extends Controller
{
    public function index(Connexions $connexions): View
    {
        $services = collect($connexions->catalogue())->map(fn (array $service): array => [
            ...$service,
            'champs' => collect($service['champs'])->map(fn (array $champ, string $cle): array => [
                ...$champ,
                'nom' => str_replace('.', '__', $cle),
                'source' => $connexions->source($cle),
                'valeur' => $champ['secret'] ? null : config($cle),
            ])->all(),
        ]);

        $boitesMail = BoiteMailConfig::query()->orderBy('fournisseur')->orderBy('id')->get();

        return view('administration::pages.connexions', compact('services', 'boitesMail'));
    }

    public function update(Request $request, Connexions $connexions, string $service): RedirectResponse
    {
        $champs = $connexions->catalogue()[$service]['champs'] ?? abort(404);

        $regles = ['effacer' => ['array'], 'effacer.*' => ['string']];
        foreach ($champs as $cle => $champ) {
            $nom = str_replace('.', '__', $cle);
            $regles[$nom] = str_ends_with($cle, '.url')
                ? ['nullable', 'url:https', 'max:255']
                : ['nullable', 'string', 'max:8000'];
        }

        // Erreur courante : coller « Secret ID » (un identifiant) à la place de la colonne « Value ».
        $identifiant = '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i';
        if (isset($regles['courriels__microsoft__client_id'])) {
            $regles['courriels__microsoft__client_id'][] = 'regex:'.$identifiant;
            $regles['courriels__microsoft__client_secret'][] = 'not_regex:'.$identifiant;
        }

        $donnees = $request->validate($regles, [
            'courriels__microsoft__client_id.regex' => 'L’ID d’application est une suite comme 1a2b3c4d-…, copiée sur la page Overview.',
            'courriels__microsoft__client_secret.not_regex' => 'C’est « Secret ID ». Il faut la colonne « Value », visible seulement à la création du secret.',
        ]);
        $valeurs = [];
        foreach (array_keys($champs) as $cle) {
            $valeurs[$cle] = $donnees[str_replace('.', '__', $cle)] ?? null;
        }
        $effacer = array_values(array_intersect(array_map(fn (string $n): string => str_replace('__', '.', $n), $donnees['effacer'] ?? []), array_keys($champs)));

        $connexions->enregistrer($service, $valeurs, $effacer, $request->user()->id);

        $parametres = array_filter([
            'section' => $request->input('_section'),
            'sous' => $request->input('_sous'),
        ]);

        return redirect()->route('admin.connexions.index', $parametres)->with('succes', 'Connexion « '.$connexions->catalogue()[$service]['libelle'].' » enregistrée.');
    }

    public function delier(Request $request, Connexions $connexions, string $service): RedirectResponse
    {
        $champs = $connexions->catalogue()[$service]['champs'] ?? abort(404);

        $connexions->enregistrer($service, [], array_keys($champs), $request->user()->id);

        $parametres = array_filter([
            'section' => $request->input('_section'),
            'sous' => $request->input('_sous'),
        ]);

        return redirect()->route('admin.connexions.index', $parametres)->with('succes', 'Connexion « '.$connexions->catalogue()[$service]['libelle'].' » déliée.');
    }

    public function reveler(Request $request, Connexions $connexions): JsonResponse
    {
        $donnees = $request->validate(['cle' => ['required', 'string', 'max:120']]);
        $cle = $donnees['cle'];

        $autorise = collect($connexions->catalogue())
            ->flatMap(fn (array $service): array => array_keys($service['champs'] ?? []))
            ->contains($cle);

        if (! $autorise) {
            abort(404);
        }

        AuditLog::noter('connexion.revelation', null, ['cle' => $cle]);

        return response()->json([
            'valeur' => (string) (config($cle) ?? ''),
        ]);
    }
}
