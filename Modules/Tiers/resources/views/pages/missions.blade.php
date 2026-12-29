<x-core::layouts.app titre="Missions">
    <x-core::titre surtitre="Portefeuille du cabinet" titre="Missions clients" sous="Comptabilité, fiscalité, audit, paie… : qui suit quoi, et les prochaines échéances. Donalde les rappelle dans le briefing du matin.">
        <x-slot:actions><a href="{{ route('tiers.create', ['type' => 'client']) }}" class="btn btn-or"><x-core::icone nom="plus" /> Nouveau client</a></x-slot:actions>
    </x-core::titre>

    <div class="grid sm:grid-cols-3 gap-4 mb-6">
        <div class="carte p-5"><p class="micro">Missions actives</p><p class="chiffre text-3xl mt-2">{{ $parType->sum() }}</p></div>
        <a href="{{ route('tiers.missions.index', ['echeance' => 'retard']) }}" class="carte souleve p-5 no-underline text-black"><p class="micro">Échéances en retard</p><p class="chiffre text-3xl mt-2 {{ $enRetard ? 'text-alerte' : '' }}">{{ $enRetard }}</p></a>
        <div class="carte p-5"><p class="micro">Honoraires par période (en cours)</p><p class="chiffre text-3xl mt-2">@fcfa($honoraires)</p></div>
    </div>

    <div class="flex flex-wrap gap-2 mb-4">
        <a href="{{ route('tiers.missions.index', array_filter(['statut' => $filtres['statut'] === 'actives' ? null : $filtres['statut'], 'echeance' => $filtres['echeance'] ?? null])) }}" class="seg {{ empty($filtres['type']) ? 'actif' : '' }}">Tous les métiers</a>
        @foreach(\Modules\Tiers\Enums\TypeMission::cases() as $t)
            @if(($parType[$t->value] ?? 0) > 0 || ($filtres['type'] ?? null) === $t->value)
                <a href="{{ route('tiers.missions.index', array_filter(['type' => $t->value, 'statut' => $filtres['statut'] === 'actives' ? null : $filtres['statut'], 'echeance' => $filtres['echeance'] ?? null])) }}" class="seg {{ ($filtres['type'] ?? null) === $t->value ? 'actif' : '' }}">{{ $t->libelle() }} <span class="muted">{{ $parType[$t->value] ?? 0 }}</span></a>
            @endif
        @endforeach
    </div>

    <form class="flex flex-wrap gap-2 mb-6">
        @if(! empty($filtres['type']))<input type="hidden" name="type" value="{{ $filtres['type'] }}">@endif
        <select name="statut" class="saisie max-w-[180px]" data-soumission-auto aria-label="Statut">
            <option value="actives" @selected($filtres['statut'] === 'actives')>Actives</option>
            @foreach(\Modules\Tiers\Enums\StatutMission::options() as $valeur => $libelle)
                <option value="{{ $valeur }}" @selected($filtres['statut'] === $valeur)>{{ $libelle }}</option>
            @endforeach
            <option value="toutes" @selected($filtres['statut'] === 'toutes')>Toutes</option>
        </select>
        <select name="echeance" class="saisie max-w-[200px]" data-soumission-auto aria-label="Échéance">
            <option value="">Toutes les échéances</option>
            <option value="retard" @selected(($filtres['echeance'] ?? null) === 'retard')>En retard</option>
            <option value="7" @selected(($filtres['echeance'] ?? null) === '7')>Sous 7 jours</option>
            <option value="30" @selected(($filtres['echeance'] ?? null) === '30')>Sous 30 jours</option>
        </select>
    </form>

    <section class="carte">
        @forelse($missions as $mission)
            @include('tiers::partials.mission-ligne', ['avecClient' => true])
        @empty
            <x-core::vide icone="dossier" texte="Aucune mission ne correspond. Ajoutez-en depuis la fiche d'un client." />
        @endforelse
    </section>
    <div class="mt-4">{{ $missions->links() }}</div>
</x-core::layouts.app>
