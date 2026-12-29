@php($titre = $type?->pluriel() ?? 'Tiers')
<x-core::layouts.app :titre="$titre">
    <div x-data="{ tiroirOuvert: {{ $errors->any() ? 'true' : 'false' }} }">
    <x-core::titre surtitre="Base de données" :titre="$type === \Modules\Tiers\Enums\TypeTiers::Fournisseur ? 'Vos fournisseurs' : ($type ? 'Vos clients' : 'Clients, fournisseurs, partenaires')" sous="Fiches, contacts, historique des échanges. Donalde s'en sert pour rédiger vos relances et préparer vos rendez-vous.">
        <x-slot:actions>
            <button type="button" @click="tiroirOuvert = true" class="btn btn-or">
                <x-core::icone nom="plus" /> {{ $type?->libelle() ?? 'Tiers' }}
            </button>
        </x-slot:actions>
    </x-core::titre>

    {{-- Fenêtre coulissante depuis la droite vers le centre --}}
    <div x-show="tiroirOuvert" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-[1px]" @keydown.escape.window="tiroirOuvert = false">
        <div class="carte w-full max-w-lg p-6 shadow-2xl"
             @click.outside="tiroirOuvert = false"
             x-show="tiroirOuvert"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="translate-x-full opacity-0"
             x-transition:enter-end="translate-x-0 opacity-100"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="translate-x-0 opacity-100"
             x-transition:leave-end="translate-x-full opacity-0">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg m-0">Nouveau {{ $type?->libelle() ?? 'Tiers' }}</h2>
                <button type="button" class="btn btn-texte btn-sm btn-icone" @click="tiroirOuvert = false" aria-label="Fermer">✕</button>
            </div>
            <form method="POST" action="{{ route('tiers.store') }}" class="flex flex-col gap-3">
                @csrf
                <x-core::champ nom="type" libelle="Catégorie" :options="\Modules\Tiers\Enums\TypeTiers::options()" :valeur="$type?->value ?? 'client'" requis />
                <x-core::champ nom="raison_sociale" libelle="Nom ou raison sociale" requis />
                <div class="grid sm:grid-cols-2 gap-3">
                    <x-core::champ nom="telephone" libelle="Téléphone" />
                    <x-core::champ nom="email" libelle="E-mail" type="email" />
                </div>
                <div class="grid sm:grid-cols-2 gap-3">
                    <x-core::champ nom="ville" libelle="Ville" valeur="Abidjan" />
                    <x-core::champ nom="secteur" libelle="Secteur" />
                </div>
                <div class="flex justify-end gap-2 mt-2">
                    <button type="button" class="btn btn-blanc" @click="tiroirOuvert = false">Annuler</button>
                    <button class="btn btn-or"><x-core::icone nom="plus" /> Enregistrer</button>
                </div>
            </form>
        </div>
    </div>

    <div class="flex flex-wrap gap-2 mb-4">
        <a href="{{ route('tiers.clients') }}" class="seg {{ $type === \Modules\Tiers\Enums\TypeTiers::Client ? 'actif' : '' }}">Clients <span class="muted">{{ $compteurs['client'] ?? 0 }}</span></a>
        <a href="{{ route('tiers.fournisseurs') }}" class="seg {{ $type === \Modules\Tiers\Enums\TypeTiers::Fournisseur ? 'actif' : '' }}">Fournisseurs <span class="muted">{{ $compteurs['fournisseur'] ?? 0 }}</span></a>
        <a href="{{ route('tiers.index', ['type' => 'prospect']) }}" class="seg {{ $type === \Modules\Tiers\Enums\TypeTiers::Prospect ? 'actif' : '' }}">Prospects <span class="muted">{{ $compteurs['prospect'] ?? 0 }}</span></a>
        <a href="{{ route('tiers.index', ['type' => 'partenaire']) }}" class="seg {{ $type === \Modules\Tiers\Enums\TypeTiers::Partenaire ? 'actif' : '' }}">Partenaires <span class="muted">{{ $compteurs['partenaire'] ?? 0 }}</span></a>
        <a href="{{ route('tiers.index') }}" class="seg {{ $type === null ? 'actif' : '' }}">Tous</a>
    </div>

    <form class="flex flex-wrap gap-2 mb-6">
        @if($type && ! request()->routeIs('tiers.clients', 'tiers.fournisseurs'))<input type="hidden" name="type" value="{{ $type->value }}">@endif
        <div class="relative flex-1 min-w-[220px] max-w-md">
            <x-core::icone nom="recherche" class="absolute left-3 top-1/2 -translate-y-1/2 muted" />
            <input name="q" value="{{ $recherche }}" class="saisie !pl-10 w-full" placeholder="Raison sociale, contact, ville, secteur…" aria-label="Rechercher">
        </div>
        @if($type === \Modules\Tiers\Enums\TypeTiers::Client || $mission)
            <select name="mission" class="saisie max-w-[220px]" data-soumission-auto aria-label="Métier suivi">
                <option value="">Tous les métiers</option>
                @foreach(\Modules\Tiers\Enums\TypeMission::options() as $valeur => $libelle)
                    <option value="{{ $valeur }}" @selected($mission?->value === $valeur)>Suivis en {{ mb_strtolower($libelle) }}</option>
                @endforeach
            </select>
        @endif
        <select name="statut" class="saisie max-w-[160px]" data-soumission-auto aria-label="Statut">
            <option value="actifs" @selected($statut === 'actifs')>Actifs</option>
            <option value="inactifs" @selected($statut === 'inactifs')>Inactifs</option>
            <option value="tous" @selected($statut === 'tous')>Tous</option>
        </select>
        <button class="btn btn-blanc">Rechercher</button>
    </form>

    <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4">
        @forelse($tiers as $t)
            <a href="{{ route('tiers.show', $t) }}" class="carte souleve p-5 flex flex-col gap-3 text-black no-underline">
                <div class="flex items-center gap-3">
                    <span class="avatar-carre">{{ $t->initiales() }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="font-bold truncate m-0">{{ $t->nomAffiche() }}</p>
                        <p class="aide m-0 truncate">{{ collect([$t->forme_juridique, $t->secteur, $t->ville])->filter()->implode(' · ') ?: $t->type->libelle() }}</p>
                    </div>
                    @unless($t->actif)<span class="badge">Inactif</span>@endunless
                </div>
                <div class="text-sm flex flex-col gap-1">
                    @if($t->contact_nom)<span class="flex items-center gap-2"><x-core::icone nom="utilisateurs" taille="14" /> {{ $t->contact_nom }}@if($t->contact_fonction) <span class="muted">· {{ $t->contact_fonction }}</span>@endif</span>@endif
                    @if($t->telephone)<span class="flex items-center gap-2"><x-core::icone nom="telephone" taille="14" /> {{ $t->telephone }}</span>@endif
                </div>
                @if($t->missions->isNotEmpty())
                    <div class="flex flex-wrap gap-1">
                        @foreach($t->missions->pluck('type')->unique() as $typeMission)<span class="badge b-contour text-[11px]">{{ $typeMission->libelle() }}</span>@endforeach
                    </div>
                @endif
                <div class="flex items-center justify-between mt-auto pt-2 border-t border-trait text-xs">
                    <span class="badge {{ $t->type === \Modules\Tiers\Enums\TypeTiers::Client ? 'b-or' : 'b-contour' }}">{{ $t->type->libelle() }}</span>
                    <span class="muted">{{ $t->interactions_count }} échange(s)</span>
                </div>
            </a>
        @empty
            <div class="carte sm:col-span-2 xl:col-span-3"><x-core::vide :icone="$type === \Modules\Tiers\Enums\TypeTiers::Fournisseur ? 'fournisseurs' : 'clients'" texte="Aucune fiche pour l'instant." /></div>
        @endforelse
    </div>
    <div class="mt-4">{{ $tiers->links() }}</div>
    </div>
</x-core::layouts.app>
