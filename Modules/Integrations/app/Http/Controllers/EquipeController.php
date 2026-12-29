<?php

namespace Modules\Integrations\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Modules\Integrations\Models\RapportEquipe;
use Modules\Integrations\Services\SuiviEquipe;
use Throwable;

/**
 * Suivi des collaborateurs, réservé au propriétaire (Gate « suivre »).
 */
class EquipeController extends Controller
{
    public function __construct(private SuiviEquipe $suivi) {}

    public function index(Request $request): View
    {
        $request->validate(['semaine' => ['nullable', 'date_format:Y-m-d']]);
        $lundi = Carbon::parse($request->query('semaine') ?? 'today')->startOfWeek();

        return view('integrations::pages.equipe', [
            'configure' => $this->suivi->estConfigure(),
            'rapport' => $this->suivi->semaine($lundi),
            'panne' => $this->suivi->panne(),
            'lundi' => $lundi,
            'enCours' => $lundi->isSameDay(now()->startOfWeek()),
            'semaines' => RapportEquipe::query()->latest('semaine_du')->limit(8)->pluck('semaine_du'),
            'suivi' => $this->suivi,
        ]);
    }

    public function relever(): RedirectResponse
    {
        if (! $this->suivi->estConfigure()) {
            return back()->with('alerte', 'TaskFlow : configuration pas terminée.');
        }

        try {
            $this->suivi->relever();
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('alerte', 'Relève impossible : '.($this->suivi->panne()['raison'] ?? 'TASKFLOW n’a pas répondu').'.');
        }

        return back()->with('succes', 'Équipe à jour.');
    }

    public function relancer(int $employe): RedirectResponse
    {
        $resultat = $this->suivi->relancer($employe);

        return back()->with($resultat['ok'] ? 'succes' : 'alerte', $resultat['resume'] ?? $resultat['message'] ?? '');
    }
}
