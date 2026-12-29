<x-core::layouts.app :titre="$categorie->nom">
    <div class="mb-4">
        <a href="{{ route($prefixeRoute.'.index') }}" class="btn btn-blanc btn-sm">← Toutes les mémoires</a>
    </div>

    <x-core::titre surtitre="Mémoire cloisonnée" :titre="$categorie->nom" :sous="$categorie->description ?: 'Chaque entrée reçoit un identifiant unique et génère un fichier texte (.txt) distinct par source / compte / client.'" />

    <div class="grid lg:grid-cols-3 gap-6 items-start">
        {{-- Formulaire d'injection --}}
        <form method="POST" action="{{ route($prefixeRoute.'.entrees.store', $categorie) }}" enctype="multipart/form-data" class="carte p-6 flex flex-col gap-4">
            @csrf
            <h2 class="text-lg m-0">Injecter une donnée</h2>
            <p class="aide m-0">L’identifiant unique (<span class="font-mono">MEM-…</span>) est généré automatiquement.</p>

            <x-core::champ nom="source" libelle="Source / Compte / Client" placeholder="Ex. Compte 1 — Cabinet, Client 1 — Entreprise X" />
            <x-core::champ nom="titre" libelle="Titre" placeholder="Ex. Échanges WhatsApp décembre, Historique relation client" requis />

            <div>
                <label class="micro block mb-1.5" for="contenu">Données (texte libre ou collage)</label>
                <textarea id="contenu" name="contenu" rows="7" class="saisie" placeholder="Collez ici les messages, notes, faits marquants…">{{ old('contenu') }}</textarea>
                @error('contenu')<p class="text-xs text-alerte mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="micro block mb-1.5" for="fichier">Ou importer un fichier texte (.txt, .md, .csv)</label>
                <input id="fichier" type="file" name="fichier" accept=".txt,.md,.csv,.json,.log" class="saisie text-xs">
                @error('fichier')<p class="text-xs text-alerte mt-1">{{ $message }}</p>@enderror
            </div>

            <button class="btn btn-or w-full"><x-core::icone nom="plus" /> Enregistrer en mémoire</button>
        </form>

        {{-- Liste des entrées --}}
        <div class="lg:col-span-2 flex flex-col gap-4">
            @if($sources->isNotEmpty())
                <div class="carte p-4 flex flex-wrap items-center gap-2">
                    <span class="micro mr-1">Filtrer par source :</span>
                    <a href="{{ route($prefixeRoute.'.show', $categorie) }}" class="seg !min-h-[32px] text-xs {{ $sourceFiltre === '' ? 'actif' : '' }}">Toutes</a>
                    @foreach($sources as $s)
                        <a href="{{ route($prefixeRoute.'.show', ['categorie' => $categorie, 'source' => $s]) }}" class="seg !min-h-[32px] text-xs {{ $sourceFiltre === $s ? 'actif' : '' }}">{{ $s }}</a>
                    @endforeach
                </div>
            @endif

            @forelse($entrees as $entree)
                <div class="carte p-5 flex flex-col gap-3" x-data="{ edition: false }">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="flex flex-col gap-1 min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="badge b-noir font-mono">{{ $entree->identifiant }}</span>
                                @if($entree->source)<span class="badge b-or">{{ $entree->source }}</span>@endif
                                <span class="badge {{ $entree->actif ? 'b-ok' : 'b-neutre' }}">{{ $entree->actif ? 'Active pour Donalde' : 'En pause' }}</span>
                                @if($entree->estDeBase())<span class="badge b-neutre">{{ $entree->estCorrigee() ? 'Mémoire de base, corrigée par vous' : 'Mémoire de base' }}</span>@endif
                            </div>
                            <h3 class="text-base font-bold m-0 mt-1">{{ $entree->titre }}</h3>
                        </div>
                        <div class="flex items-center gap-1">
                            <a href="{{ route($prefixeRoute.'.entrees.telecharger', [$categorie, $entree]) }}" class="btn btn-blanc btn-sm" title="Télécharger le fichier .txt">.txt</a>
                            <button type="button" class="btn btn-blanc btn-sm" @click="edition = !edition" x-text="edition ? 'Fermer' : 'Modifier'"></button>
                            <form method="POST" action="{{ route($prefixeRoute.'.entrees.destroy', [$categorie, $entree]) }}" data-confirmer="Supprimer définitivement l’entrée {{ $entree->identifiant }} ?">
                                @csrf @method('DELETE')
                                <button class="btn btn-texte btn-sm btn-icone" aria-label="Supprimer {{ $entree->identifiant }}"><x-core::icone nom="poubelle" taille="15" /></button>
                            </form>
                        </div>
                    </div>

                    <div x-show="!edition" class="text-sm whitespace-pre-wrap bg-fond rounded-xl p-3 border border-trait max-h-60 overflow-y-auto">{{ $entree->contenu }}</div>

                    <form x-cloak x-show="edition" method="POST" action="{{ route($prefixeRoute.'.entrees.update', [$categorie, $entree]) }}" class="flex flex-col gap-3 pt-2 border-t border-trait">
                        @csrf @method('PUT')
                        <div class="grid sm:grid-cols-2 gap-3">
                            <div>
                                <label class="micro block mb-1">Source / Compte / Client</label>
                                <input name="source" value="{{ $entree->source }}" class="saisie">
                            </div>
                            <div>
                                <label class="micro block mb-1">Titre</label>
                                <input name="titre" value="{{ $entree->titre }}" required class="saisie">
                            </div>
                        </div>
                        <div>
                            <label class="micro block mb-1">Données</label>
                            <textarea name="contenu" rows="6" required class="saisie">{{ $entree->contenu }}</textarea>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" name="actif" value="1" class="accent-black" @checked($entree->actif)>
                                Visible par Donalde
                            </label>
                            <button class="btn btn-noir btn-sm">Enregistrer les modifications</button>
                        </div>
                    </form>
                </div>
            @empty
                <div class="carte p-8 text-center">
                    <p class="font-bold m-0">Aucune donnée dans cette mémoire.</p>
                    <p class="aide mt-1 mb-0">Ajoutez une première entrée à gauche (par exemple « Compte 1 » ou « Client 1 »).</p>
                </div>
            @endforelse
        </div>
    </div>
</x-core::layouts.app>
