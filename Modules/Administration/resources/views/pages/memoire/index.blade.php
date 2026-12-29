<x-core::layouts.app titre="Mémoire de Donalde">
    <x-core::titre :surtitre="$prefixeRoute === 'admin.memoire' ? 'Super administration' : 'Administration'" titre="Mémoire de Donalde" sous="Injectez vos données cloisonnées par type de mémoire (WhatsApp, Église, Clients, Sorties…). Chaque entrée génère un fichier texte (.txt) consultable par Donalde sans mélanger les sources." />

    <div class="grid lg:grid-cols-3 gap-6 items-start mb-8">
        {{-- Créer un type de mémoire --}}
        <form method="POST" action="{{ route($prefixeRoute.'.categories.store') }}" class="carte p-6 flex flex-col gap-4">
            @csrf
            <h2 class="text-lg m-0">Nouveau type de mémoire</h2>
            <x-core::champ nom="nom" libelle="Nom de la mémoire" placeholder="Ex. Mémoire WhatsApp, Mémoire Église, Mémoire Clients" requis />
            <x-core::champ nom="description" libelle="Description (facultatif)" placeholder="Ex. Extractions de conversations par compte" />
            <div>
                <label class="micro block mb-1.5" for="icone">Icône</label>
                <select id="icone" name="icone" class="saisie">
                    <option value="dossier">Dossier</option>
                    <option value="message">WhatsApp / Messages</option>
                    <option value="utilisateurs">Clients / Personnes</option>
                    <option value="soleil">Église / Spirituel</option>
                    <option value="calendrier">Sorties / Temps</option>
                    <option value="journal">Notes / Procédures</option>
                </select>
            </div>
            <button class="btn btn-or w-full"><x-core::icone nom="plus" /> Créer cette mémoire</button>
        </form>

        {{-- Recherche transversale dans la mémoire --}}
        <div class="carte p-6 lg:col-span-2 flex flex-col gap-4">
            <h2 class="text-lg m-0">Rechercher dans toutes les mémoires</h2>
            <form method="GET" action="{{ route($prefixeRoute.'.index') }}" class="flex flex-wrap gap-2">
                <label for="recherche-memoire" class="sr-only">Rechercher</label>
                <input id="recherche-memoire" name="q" value="{{ $recherche }}" placeholder="Nom de client, compte WhatsApp, mot-clé, identifiant (MEM-…)…" class="saisie flex-1 min-w-[220px]">
                <button class="btn btn-noir">Rechercher</button>
                @if($recherche !== '')
                    <a href="{{ route($prefixeRoute.'.index') }}" class="btn btn-blanc">Effacer</a>
                @endif
            </form>

            @if($recherche !== '')
                <div class="flex flex-col gap-2 pt-2 border-t border-trait">
                    @forelse($resultats as $entree)
                        <a href="{{ route($prefixeRoute.'.show', $entree->categorie) }}" class="p-3 rounded-xl border border-trait hover:border-black no-underline text-black flex flex-col gap-1">
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <span class="badge b-noir font-mono">{{ $entree->identifiant }}</span>
                                <span class="badge b-or">{{ $entree->categorie?->nom }}</span>
                                @if($entree->source)<span class="badge b-neutre">{{ $entree->source }}</span>@endif
                            </div>
                            <p class="font-bold text-sm m-0">{{ $entree->titre }}</p>
                            <p class="aide m-0 line-clamp-2">{{ $entree->contenu }}</p>
                        </a>
                    @empty
                        <p class="aide m-0">Aucune entrée ne correspond à « {{ $recherche }} ».</p>
                    @endforelse
                </div>
            @else
                <p class="aide m-0">Cliquez sur une carte ci-dessous pour consulter ou injecter des données (comptes WhatsApp séparés, fiches clients, etc.).</p>
            @endif
        </div>
    </div>

    {{-- Cartes cliquables des types de mémoire --}}
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        @forelse($categories as $categorie)
            <div class="carte p-5 flex flex-col gap-3 hover:border-black transition">
                <div class="flex items-start justify-between gap-3">
                    <a href="{{ route($prefixeRoute.'.show', $categorie) }}" class="flex items-start gap-3 flex-1 min-w-0 no-underline text-black">
                        <span class="avatar-carre flex-none"><x-core::icone :nom="$categorie->icone" /></span>
                        <div class="min-w-0">
                            <h3 class="text-base font-bold m-0 truncate">{{ $categorie->nom }}</h3>
                            <p class="aide m-0 mt-0.5">{{ $categorie->description ?: 'Ouvrir pour ajouter des données' }}</p>
                        </div>
                    </a>
                    <form method="POST" action="{{ route($prefixeRoute.'.categories.destroy', $categorie) }}" data-confirmer="Supprimer « {{ $categorie->nom }} » et toutes ses entrées ?">
                        @csrf @method('DELETE')
                        <button class="btn btn-texte btn-sm btn-icone" aria-label="Supprimer {{ $categorie->nom }}"><x-core::icone nom="poubelle" taille="15" /></button>
                    </form>
                </div>
                <div class="flex items-center justify-between pt-2 border-t border-trait text-xs">
                    <span class="muted">{{ $categorie->entrees_actives_count }} active(s) / {{ $categorie->entrees_count }} total</span>
                    <a href="{{ route($prefixeRoute.'.show', $categorie) }}" class="font-bold text-black underline decoration-or decoration-2 underline-offset-4">Ouvrir →</a>
                </div>
            </div>
        @empty
            <div class="carte p-8 text-center sm:col-span-2 lg:col-span-3">
                <p class="font-bold m-0">Aucune mémoire créée pour le moment.</p>
                <p class="aide mt-1 mb-0">Commencez par créer une carte à gauche : par exemple « Mémoire WhatsApp », « Mémoire Église » ou « Mémoire Clients ».</p>
            </div>
        @endforelse
    </div>
</x-core::layouts.app>
