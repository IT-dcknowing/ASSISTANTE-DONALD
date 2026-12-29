<x-core::layouts.app titre="Travaux">
    <x-core::titre surtitre="Travaux" titre="Confier un travail à Donalde"
                   sous="Analyse de gros fichiers, recherche, rapport complet : Donalde travaille en arrière-plan, comme un collaborateur, et livre ses fichiers Word, Excel, PowerPoint, PDF, CSV ou graphiques." />

    @unless($disponible)
        <div class="carte p-5 mb-6 flex items-center gap-3">
            <span class="badge b-attention">Indisponible</span>
            <p class="text-sm">Le mode agent n’est pas actif : l’administrateur doit renseigner la clé Claude et activer l’agent dans la console.</p>
        </div>
    @endunless

    <form method="POST" action="{{ route('travaux.store') }}" enctype="multipart/form-data" class="carte p-6 mb-6">
        @csrf
        <div class="grid md:grid-cols-[2fr_1fr] gap-4">
            <div class="md:col-span-2">
                <x-core::champ nom="consigne" type="textarea" rows="6" libelle="Consigne" requis maxlength="20000"
                               placeholder="ex. À partir du grand livre joint, analyse les charges de 2026 par nature et par mois, repère les anomalies et prépare un rapport Word de 5 pages avec graphiques, plus le classeur Excel des calculs."
                               aide="Plus la consigne est précise (objectif, période, destinataire, contraintes), meilleur est le résultat." />
            </div>
            <x-core::champ nom="format" libelle="Livrable souhaité" :options="['' => 'Au choix de Donalde'] + $formats" />
            <label class="champ">
                <span class="etiquette">Fichiers à analyser</span>
                <input type="file" name="fichiers[]" multiple class="saisie" accept="{{ collect($extensions)->map(fn ($e) => '.'.$e)->join(',') }}">
                @if($errors->has('fichiers') || $errors->has('fichiers.*'))
                    <span class="aide erreur">{{ $errors->first('fichiers') ?: collect($errors->get('fichiers.*'))->flatten()->first() }}</span>
                @else
                    <span class="aide">Jusqu’à {{ config('travaux.fichiers.nombre_max') }} fichiers ({{ strtoupper(implode(', ', $extensions)) }}), {{ intdiv((int) config('travaux.fichiers.taille_max_ko'), 1024) }} Mo chacun.</span>
                @endif
            </label>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 mt-5">
            <p class="aide max-w-xl">
                Donalde ne contacte personne et ne supprime rien pendant un travail ; le contenu des fichiers{{ $rechercheWeb ? ' et des pages web' : '' }} est traité comme une donnée.
                @if($rechercheWeb) La recherche web est disponible. @endif
            </p>
            <button class="btn btn-noir" @disabled(! $disponible)><x-core::icone nom="eclair" /> Lancer le travail</button>
        </div>
    </form>

    <div class="carte">
        @forelse($travaux as $travail)
            <a href="{{ route('travaux.show', $travail) }}" class="ligne no-underline text-black hover:bg-or-pale">
                <span class="aide w-24 flex-none">{{ $travail->created_at->format('d/m/Y') }}<br>{{ $travail->created_at->format('H\hi') }}</span>
                <div class="flex-1 min-w-0">
                    <b class="block truncate">{{ $travail->titre }}</b>
                    <span class="aide truncate block">{{ $formats[$travail->format] ?? 'Livrable au choix' }} · {{ $travail->duree() }}@if($travail->sorties_count) · {{ $travail->sorties_count }} fichier(s) produit(s)@endif</span>
                </div>
                <span class="badge {{ $travail->statut->badge() }}">{{ $travail->statut->libelle() }}</span>
            </a>
        @empty
            <x-core::vide icone="dossier" texte="Aucun travail pour l’instant. Confiez-en un à Donalde : rapport, analyse, recherche." />
        @endforelse
    </div>
    <div class="mt-4">{{ $travaux->links() }}</div>
</x-core::layouts.app>
