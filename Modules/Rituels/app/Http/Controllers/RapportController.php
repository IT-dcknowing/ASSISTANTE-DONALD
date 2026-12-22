<?php

namespace Modules\Rituels\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Rituels\Models\Rapport;
use Modules\Rituels\Services\Rituel;

class RapportController extends Controller
{
    public function index(Request $request): View
    {
        $type = array_key_exists((string) $request->query('type'), Rapport::TYPES) ? $request->query('type') : null;

        return view('rituels::pages.index', [
            'rapports' => Rapport::query()->when($type, fn ($q) => $q->where('type', $type))->latest()->paginate(20)->withQueryString(),
            'type' => $type,
        ]);
    }

    public function show(Request $request, Rapport $rapport): View
    {
        return view('rituels::pages.show', ['rapport' => $rapport->pour($request->user())]);
    }

    public function lancer(Request $request, Rituel $rituel): RedirectResponse
    {
        $type = $request->validate(['type' => ['required', 'in:'.implode(',', array_keys(Rapport::TYPES))]])['type'];
        $rapport = $rituel->produire($type, notifier: false);

        return $rapport->conversation_id
            ? redirect()->route('assistant.index', ['conversation' => $rapport->conversation_id])
            : redirect()->route('rituels.show', $rapport);
    }
}
