<x-core::layouts.app titre="Mémoire de Donalde">
    @include('administration::partials.memoire-onglets', ['actif' => 'savoir'])

    <div x-data data-cote-a-cote>
    <div class="flex flex-wrap items-center gap-3 mb-5">
        <h1 class="text-2xl md:text-3xl mr-auto">{{ $categorie?->nom ?? 'Ce que Donalde sait' }}</h1>
        <button type="button" class="btn btn-or btn-sm" @click="$refs.ajout.showModal()"><x-core::icone nom="plus" taille="16" /> Ajouter</button>
    </div>

    <div class="memoire">
        <nav class="memoire-rayons" aria-label="Mémoires">
            <a href="{{ route($prefixeRoute.'.index') }}" class="rayon {{ $categorie ? '' : 'actif' }}" @if(! $categorie) aria-current="page" @endif><span>Tout</span><b>{{ $total }}</b></a>
            @foreach($categories as $c)
                <a href="{{ route($prefixeRoute.'.show', $c) }}" class="rayon {{ $categorie?->is($c) ? 'actif' : '' }}" @if($categorie?->is($c)) aria-current="page" @endif title="{{ $c->description }}"><span>{{ $c->nom }}</span><b>{{ $c->entrees_count }}</b></a>
            @endforeach
            <button type="button" class="rayon rayon-nouveau" @click="$refs.nouvelle.showModal()"><x-core::icone nom="plus" taille="15" /> Nouvelle mémoire</button>
        </nav>

        <div class="min-w-0">
            <form method="GET" action="{{ url()->current() }}" class="flex flex-wrap gap-2 mb-3" role="search" data-recherche-vive="#memoire-liste">
                <span class="recherche">
                    <x-core::icone nom="recherche" />
                    <input type="search" name="q" value="{{ $recherche }}" class="saisie" autocomplete="off" placeholder="Chercher un nom ou un mot…" aria-label="Chercher dans la mémoire">
                </span>
                @if($sources->count() > 1)
                    <select name="source" class="saisie !w-auto max-w-full" data-soumission-auto aria-label="Filtrer par source">
                        <option value="">Toutes les sources</option>
                        @foreach($sources as $s)<option value="{{ $s }}" @selected($source === $s)>{{ $s }}</option>@endforeach
                    </select>
                @endif
                <button class="sr-only">Chercher</button>
            </form>

            <div id="memoire-liste">
                @if($total === 0)
                    <div class="carte p-6 flex flex-col items-start gap-3">
                        <p class="font-bold">La mémoire est vide.</p>
                        <p class="muted text-sm">Donalde a une mémoire de base, tirée du cahier des charges : vos habitudes, les règles du cabinet, les finances et le classement des documents.</p>
                        <form method="POST" action="{{ route($prefixeRoute.'.charger-base') }}">@csrf<button class="btn btn-or btn-sm">Charger la mémoire de base</button></form>
                    </div>
                @elseif($entrees->isEmpty())
                    <div class="carte p-6"><p class="muted">{{ $recherche !== '' ? "Rien ne correspond à « {$recherche} »." : 'Cette mémoire est encore vide.' }}</p></div>
                @else
                    @if($recherche !== '')<p class="aide mb-2" role="status">{{ $entrees->total() }} {{ $entrees->total() > 1 ? 'résultats' : 'résultat' }}</p>@endif
                    <div class="carte overflow-hidden">
                        @foreach($entrees as $entree)
                            <article class="entree" x-data="memoireEntree(@js(route($prefixeRoute.'.entrees.show', [$entree->categorie, $entree])))">
                                <button type="button" class="entree-tete" @click="basculer()" :aria-expanded="ouverte" aria-expanded="false" aria-controls="entree-{{ $entree->id }}">
                                    <span class="min-w-0 flex-1">
                                        <span class="entree-titre" x-ref="titre">{{ $entree->titre }}</span>
                                        <span class="entree-extrait" x-ref="extrait" x-show="!ouverte">{{ $entree->extrait() }}</span>
                                    </span>
                                    @if(! $categorie)<span class="badge b-neutre hidden sm:inline-flex">{{ $entree->categorie?->nom }}</span>@endif
                                    <span class="badge b-attention" x-ref="pause" @if($entree->actif) hidden @endif>En pause</span>
                                    <span class="entree-chevron" :class="ouverte && 'ouvert'"><x-core::icone nom="chevron" taille="18" /></span>
                                </button>
                                <div id="entree-{{ $entree->id }}" x-cloak x-show="ouverte" x-ref="corps" class="entree-corps" @submit="enregistrer($event)"><p class="aide">Un instant…</p></div>
                            </article>
                        @endforeach
                    </div>
                    @if($entrees->hasPages())<div class="mt-4">{{ $entrees->links() }}</div>@endif
                @endif
            </div>

            @if($categorie)
                <form method="POST" action="{{ route($prefixeRoute.'.categories.destroy', $categorie) }}" class="mt-6" data-confirmer="Supprimer la mémoire « {{ $categorie->nom }} » et ses {{ $categorie->entrees()->count() }} entrées ?">
                    @csrf @method('DELETE')
                    <button class="btn btn-texte btn-sm text-gris"><x-core::icone nom="poubelle" taille="15" /> Supprimer cette mémoire</button>
                </form>
            @endif
        </div>
    </div>

    <dialog class="boite" x-ref="ajout" aria-labelledby="titre-ajout" @if($errors->hasAny(['titre', 'contenu', 'source', 'fichier'])) x-init="$el.showModal()" @endif>
        @if($categories->isEmpty())
            <p class="mb-4">Créez d’abord une mémoire, par exemple « Clients ».</p>
            <button type="button" class="btn btn-or btn-sm" @click="$refs.ajout.close(); $refs.nouvelle.showModal()">Nouvelle mémoire</button>
        @else
            <form method="POST" x-data="{ adresse: @js(route($prefixeRoute.'.entrees.store', $categorie ?? $categories->first())) }" :action="adresse" action="{{ route($prefixeRoute.'.entrees.store', $categorie ?? $categories->first()) }}" enctype="multipart/form-data" class="flex flex-col gap-4">
                @csrf
                <h2 id="titre-ajout" class="text-xl">Ajouter à la mémoire</h2>
                <label class="champ"><span class="etiquette">Mémoire</span>
                    <select class="saisie" x-model="adresse">
                        @foreach($categories as $c)<option value="{{ route($prefixeRoute.'.entrees.store', $c) }}" @selected(($categorie ?? $categories->first())->is($c))>{{ $c->nom }}</option>@endforeach
                    </select>
                </label>
                <x-core::champ nom="titre" libelle="Nom" placeholder="Ex. Préférences de rendez-vous" maxlength="180" requis />
                <x-core::champ nom="contenu" libelle="Texte" type="textarea" rows="6" placeholder="Ce que Donalde doit savoir" />
                <x-core::champ nom="source" libelle="Client, compte ou source (facultatif)" maxlength="140" />
                <x-core::champ nom="fichier" libelle="Ou un fichier texte (.txt, .md, .csv)" type="file" accept=".txt,.md,.csv,.json,.log" class="py-2" />
                <div class="flex justify-end gap-2"><button type="button" class="btn btn-texte btn-sm" @click="$refs.ajout.close()">Annuler</button><button class="btn btn-or btn-sm">Enregistrer</button></div>
            </form>
        @endif
    </dialog>

    <dialog class="boite" x-ref="nouvelle" aria-labelledby="titre-nouvelle" @if($errors->hasAny(['nom', 'description'])) x-init="$el.showModal()" @endif>
        <form method="POST" action="{{ route($prefixeRoute.'.categories.store') }}" class="flex flex-col gap-4">
            @csrf
            <h2 id="titre-nouvelle" class="text-xl">Nouvelle mémoire</h2>
            <x-core::champ nom="nom" libelle="Nom" placeholder="Ex. Clients, Église" maxlength="120" requis />
            <x-core::champ nom="description" libelle="À quoi elle sert (facultatif)" maxlength="255" />
            <div class="flex justify-end gap-2"><button type="button" class="btn btn-texte btn-sm" @click="$refs.nouvelle.close()">Annuler</button><button class="btn btn-or btn-sm">Créer</button></div>
        </form>
    </dialog>
    </div>
</x-core::layouts.app>
