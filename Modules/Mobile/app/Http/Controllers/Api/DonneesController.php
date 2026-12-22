<?php

namespace Modules\Mobile\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Modules\Agenda\Models\Evenement;
use Modules\Finances\Models\Mouvement;
use Modules\Finances\Services\Tresorerie;
use Modules\Mobile\Http\Resources\EvenementResource;
use Modules\Mobile\Http\Resources\MissionResource;
use Modules\Mobile\Http\Resources\TacheResource;
use Modules\Mobile\Http\Resources\TiersResource;
use Modules\Rituels\Models\Rapport;
use Modules\Taches\Models\Tache;
use Modules\Tiers\Enums\TypeMission;
use Modules\Tiers\Enums\TypeTiers;
use Modules\Tiers\Models\Mission;
use Modules\Tiers\Models\Tiers;

/**
 * Lecture des données pour l'application mobile : journée, agenda, trésorerie,
 * clients et missions, rapports. Rien de sensible (numéros de compte, IBAN) ne sort.
 */
class DonneesController extends Controller
{
    public function aujourdhui(Request $request): JsonResponse
    {
        $jour = today();

        return response()->json([
            'date' => $jour->toDateString(),
            'salutation' => $this->salutation($request->user()->name),
            'taches' => TacheResource::collection(Tache::query()->duJour($jour)->parPriorite()->limit(20)->get()),
            'evenements' => EvenementResource::collection(Evenement::query()->entre($jour->copy()->startOfDay(), $jour->copy()->endOfDay())->get()),
            'echeances_clients' => MissionResource::collection(Mission::query()->with('tiers:id,raison_sociale,sigle')->echeantAvant($jour->copy()->addDays(7))->orderBy('prochaine_echeance')->limit(10)->get()),
            'mouvements_a_valider' => Mouvement::query()->where('valide', false)->count(),
            'notifications_non_lues' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function agenda(Request $request): AnonymousResourceCollection
    {
        $donnees = $request->validate(['du' => ['nullable', 'date'], 'au' => ['nullable', 'date', 'after_or_equal:du']]);
        $debut = Carbon::parse($donnees['du'] ?? today())->startOfDay();
        $fin = Carbon::parse($donnees['au'] ?? $debut->copy()->addDays(6))->endOfDay();
        abort_if($debut->diffInDays($fin) > 62, 422, 'Période limitée à deux mois.');

        return EvenementResource::collection(Evenement::query()->entre($debut, $fin)->get());
    }

    public function tresorerie(Tresorerie $tresorerie): JsonResponse
    {
        $soldes = $tresorerie->soldes(now()->startOfMonth(), now()->endOfMonth());

        return response()->json([
            'periode' => ['du' => now()->startOfMonth()->toDateString(), 'au' => now()->endOfMonth()->toDateString()],
            'comptes' => $soldes['comptes']->map(fn (array $ligne): array => [
                'code' => $ligne['compte']->code,
                'libelle' => $ligne['compte']->libelle,
                'perimetre' => $ligne['compte']->perimetre,
                'encaissements' => $ligne['encaissements'],
                'decaissements' => $ligne['decaissements'],
                'solde' => $ligne['cloture'],
            ])->values(),
            'totaux' => $soldes['totaux'],
            'mouvements_a_valider' => Mouvement::query()->where('valide', false)->count(),
        ]);
    }

    public function tiers(Request $request): AnonymousResourceCollection
    {
        $donnees = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::enum(TypeTiers::class)],
            'metier' => ['nullable', Rule::enum(TypeMission::class)],
        ]);

        return TiersResource::collection(Tiers::query()
            ->where('actif', true)
            ->when($donnees['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($donnees['metier'] ?? null, fn ($q, $metier) => $q->whereHas('missions', fn ($m) => $m->actives()->where('type', $metier)))
            ->recherche($donnees['q'] ?? null)
            ->orderBy('raison_sociale')
            ->paginate(30)
            ->withQueryString());
    }

    public function fiche(Tiers $tiers): TiersResource
    {
        return new TiersResource($tiers->load([
            'missions' => fn ($q) => $q->with('responsable:id,name')->orderBy('prochaine_echeance'),
            'interactions' => fn ($q) => $q->limit(10),
        ]));
    }

    public function missions(Request $request): AnonymousResourceCollection
    {
        $donnees = $request->validate([
            'metier' => ['nullable', Rule::enum(TypeMission::class)],
            'jours' => ['nullable', 'integer', 'between:0,365'],
        ]);

        return MissionResource::collection(Mission::query()
            ->with(['tiers:id,raison_sociale,sigle', 'responsable:id,name'])
            ->when(isset($donnees['jours']), fn ($q) => $q->echeantAvant(today()->addDays((int) $donnees['jours'])), fn ($q) => $q->actives())
            ->when($donnees['metier'] ?? null, fn ($q, $metier) => $q->where('type', $metier))
            ->orderByRaw('prochaine_echeance is null')->orderBy('prochaine_echeance')
            ->paginate(30)
            ->withQueryString());
    }

    public function rapports(Request $request): JsonResponse
    {
        return response()->json(['data' => Rapport::query()->latest('jour')->latest('id')->limit(10)->get()->map(fn (Rapport $r): array => [
            'id' => $r->id,
            'type' => $r->type,
            'jour' => $r->jour?->toDateString(),
            'titre' => $r->titre,
            'introduction' => $r->introduction,
            'rubriques' => $r->pour($request->user())->rubriques,
        ])]);
    }

    public function notifications(Request $request): JsonResponse
    {
        $notifications = $request->user()->notifications()->latest()->limit(50)->get();

        return response()->json(['data' => $notifications->map(fn ($n): array => [
            'id' => $n->id,
            'donnees' => $n->data,
            'lue' => $n->read_at !== null,
            'recue_le' => $n->created_at?->toIso8601String(),
        ])]);
    }

    public function toutLu(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return response()->json(['message' => 'Notifications marquées comme lues.']);
    }

    private function salutation(string $nom): string
    {
        $heure = (int) now()->format('G');
        $prenom = explode(' ', trim($nom))[0];

        return ($heure < 13 ? 'Bonjour' : ($heure < 18 ? 'Bon après-midi' : 'Bonsoir')).' '.$prenom;
    }
}
