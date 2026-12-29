<?php

namespace Modules\Finances\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Core\Models\AuditLog;
use Modules\Core\Models\Setting;
use Modules\Core\Support\Fcfa;
use Modules\Finances\Enums\Nature;
use Modules\Finances\Enums\Sens;
use Modules\Finances\Models\Compte;
use Modules\Finances\Models\Mouvement;
use Modules\Finances\Services\Tresorerie;

class FinancesController extends Controller
{
    public function __construct(private Tresorerie $tresorerie) {}

    public function index(Request $request): View
    {
        $vue = in_array($request->query('vue'), ['jour', 'mois', 'an'], true) ? $request->query('vue') : 'mois';
        $reference = Carbon::parse($request->query('date', now()->toDateString()));
        [$debut, $fin] = match ($vue) {
            'jour' => [$reference->copy()->startOfDay(), $reference->copy()->endOfDay()],
            'an' => [$reference->copy()->startOfYear(), $reference->copy()->endOfYear()],
            default => [$reference->copy()->startOfMonth(), $reference->copy()->endOfMonth()],
        };

        $soldes = $this->tresorerie->soldes($debut, $fin);
        $seuil = (int) Setting::lire('finances.seuil_alerte', 100000);
        $plafond = (int) Setting::lire('finances.plafond_tirages', 2000000);

        return view('finances::pages.index', [
            'vue' => $vue,
            'debut' => $debut,
            'fin' => $fin,
            'soldes' => $soldes,
            'seuil' => $seuil,
            'tirages' => $this->tresorerie->tiragesDeLAnnee(),
            'plafond' => $plafond,
            'comptes' => Compte::query()->orderBy('id')->get(),
            'aValider' => Mouvement::query()->with('compte')->where('valide', false)->latest()->get(),
            'mouvements' => Mouvement::query()->with('compte')->where('valide', true)->whereBetween('date', [$debut->toDateString(), $fin->toDateString()])->latest('date')->latest('id')->limit(50)->get(),
        ]);
    }

    public function storeMouvement(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'compte_id' => ['required', 'exists:comptes,id'],
            'date' => ['required', 'date'],
            'sens' => ['required', Rule::enum(Sens::class)],
            'montant' => ['required', 'integer', 'min:1'],
            'poste' => ['nullable', 'string', 'max:255'],
            'tiers' => ['nullable', 'string', 'max:255'],
            'piece' => ['nullable', 'string', 'max:255'],
            'nature' => ['required', Rule::enum(Nature::class)],
            'type_financement' => ['nullable', 'in:apport,emprunt,tirage'],
        ]);

        if (($donnees['type_financement'] ?? null) === 'tirage') {
            $plafond = (int) Setting::lire('finances.plafond_tirages', 2000000);
            if ($this->tresorerie->tiragesDeLAnnee() + $donnees['montant'] > $plafond) {
                return back()->withInput()->with('alerte', 'Ce tirage dépasse le plafond annuel fixé ('.Fcfa::format($plafond).'). Ajustez le plafond dans les réglages si vous le validez.');
            }
        }

        $mouvement = Mouvement::query()->create($donnees);
        AuditLog::noter('mouvement.cree', $mouvement, ['montant' => $mouvement->montant]);

        return back()->with('succes', 'Mouvement enregistré : '.Fcfa::format($mouvement->montantSigne(), true).'.');
    }

    public function valider(Mouvement $mouvement): RedirectResponse
    {
        $mouvement->valider();
        AuditLog::noter('mouvement.valide', $mouvement);

        return back()->with('succes', 'Mouvement validé.');
    }

    public function destroyMouvement(Mouvement $mouvement): RedirectResponse
    {
        $mouvement->retirer();
        AuditLog::noter('mouvement.supprime', $mouvement);

        return back()->with('succes', 'Mouvement retiré.');
    }

    public function transfert(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'source_id' => ['required', 'exists:comptes,id', 'different:destination_id'],
            'destination_id' => ['required', 'exists:comptes,id'],
            'montant' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date'],
        ], [], ['source_id' => 'compte de départ', 'destination_id' => 'compte d\'arrivée']);

        $source = Compte::query()->findOrFail($donnees['source_id']);
        $destination = Compte::query()->findOrFail($donnees['destination_id']);

        if ($source->perimetre !== $destination->perimetre) {
            return back()->with('alerte', 'Un transfert interne reste dans le même périmètre. Entre cabinet et perso, enregistrez un tirage (financement externe).');
        }

        $this->tresorerie->transfert($source, $destination, (int) $donnees['montant'], Carbon::parse($donnees['date']));
        AuditLog::noter('transfert.interne', null, $donnees);

        return back()->with('succes', 'Transfert enregistré.');
    }
}
