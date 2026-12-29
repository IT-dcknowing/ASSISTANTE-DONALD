<x-core::layouts.app :titre="$travail->titre">
    @php($statut = $travail->statut)
    @php($sorties = $travail->fichiers->where('sens', \Modules\Travaux\Models\FichierTravail::SORTIE))
    @php($entrees = $travail->fichiers->where('sens', \Modules\Travaux\Models\FichierTravail::ENTREE))

    <x-core::titre :surtitre="'Travail · '.$travail->created_at->translatedFormat('l j F Y, H\hi')" :titre="\Illuminate\Support\Str::limit($travail->titre, 90)"
                   :sous="($formats[$travail->format] ?? 'Livrable au choix de Donalde').' · '.$travail->duree().($travail->coutAffiche() ? ' · coût '.$travail->coutAffiche() : '')">
        <x-slot:actions>
            <a href="{{ route('travaux.index') }}" class="btn btn-blanc btn-sm"><x-core::icone nom="retour" taille="15" /> Travaux</a>
            @if($statut->estFini())
                <form method="POST" action="{{ route('travaux.destroy', $travail) }}" data-confirmer="Supprimer ce travail et ses fichiers ?">
                    @csrf @method('DELETE')
                    <button class="btn btn-blanc btn-sm"><x-core::icone nom="poubelle" taille="15" /> Supprimer</button>
                </form>
            @else
                <form method="POST" action="{{ route('travaux.annuler', $travail) }}" data-confirmer="Arrêter ce travail ?">
                    @csrf
                    <button class="btn btn-blanc btn-sm"><x-core::icone nom="fermer" taille="15" /> Annuler</button>
                </form>
            @endif
        </x-slot:actions>
    </x-core::titre>

    <div class="grid lg:grid-cols-[1fr_320px] gap-6 items-start">
        <div class="flex flex-col gap-6 min-w-0">
            @unless($statut->estFini())
                <section class="carte p-6" x-data="travailSuivi({ urlEtat: @js(route('travaux.etat', $travail)), statut: @js($statut->value) })">
                    <div class="flex items-center gap-3 mb-4">
                        <span class="onde text-or-brun"><i></i><i></i><i></i><i></i></span>
                        <p class="flex-1">Donalde travaille. Vous pouvez fermer cette page : le travail continue et cette page se met à jour toute seule.</p>
                        <span class="badge {{ $statut->badge() }}" x-text="libelle">{{ $statut->libelle() }}</span>
                    </div>
                    <ol class="flex flex-col gap-1.5 text-sm max-h-[420px] overflow-y-auto" x-ref="journal">
                        @foreach(array_slice($travail->journal ?? [], -50) as $etape)
                            <li class="flex gap-3" x-show="! charge"><span class="aide flex-none w-16">{{ $etape['heure'] }}</span><span>{{ $etape['texte'] }}</span></li>
                        @endforeach
                        <template x-for="(etape, index) in etapes" :key="index">
                            <li class="flex gap-3"><span class="aide flex-none w-16" x-text="etape.heure"></span><span :class="etape.type === 'erreur' ? 'text-red-700' : ''" x-text="etape.texte"></span></li>
                        </template>
                    </ol>
                </section>
            @endunless

            @if($travail->erreur)
                <div class="carte p-5 t-alerte flex gap-3 items-start">
                    <x-core::icone nom="alerte" />
                    <p class="text-sm">{{ $travail->erreur }}</p>
                </div>
            @endif

            @if($statut->estFini() && filled($travail->reponse))
                <article class="carte p-6 md:p-8">
                    <p class="micro mb-3">Réponse de Donalde</p>
                    <div class="texte-riche">{!! \Illuminate\Support\Str::markdown($travail->reponse, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>
                    <p class="aide mt-6">Rédigé par Donalde{{ $travail->fin_at ? ' le '.$travail->fin_at->format('d/m/Y à H\hi') : '' }} : relisez avant de diffuser.</p>
                </article>
            @endif

            <details class="carte p-5">
                <summary class="cursor-pointer font-bold">Consigne</summary>
                <p class="whitespace-pre-line mt-3 text-sm">{{ $travail->consigne }}</p>
            </details>
        </div>

        <aside class="flex flex-col gap-4">
            <div class="carte p-5 flex flex-col gap-3">
                <p class="micro">Fichiers produits</p>
                @forelse($sorties as $fichier)
                    <a href="{{ route('travaux.fichier', [$travail, $fichier]) }}" class="btn btn-or btn-sm justify-start w-full">
                        <x-core::icone nom="rapports" taille="15" />
                        <span class="truncate flex-1 text-left">{{ $fichier->nom }}</span>
                        <span class="aide flex-none">{{ $fichier->tailleAffichee() }}</span>
                    </a>
                @empty
                    <p class="aide">{{ $statut->estFini() ? 'Aucun fichier produit.' : 'Les fichiers apparaîtront ici à la fin du travail.' }}</p>
                @endforelse
            </div>
            @if($entrees->isNotEmpty())
                <div class="carte p-5 flex flex-col gap-2">
                    <p class="micro">Fichiers fournis</p>
                    @foreach($entrees as $fichier)
                        <a href="{{ route('travaux.fichier', [$travail, $fichier]) }}" class="text-sm flex gap-2 items-center">
                            <x-core::icone nom="dossier" taille="14" /><span class="truncate flex-1">{{ $fichier->nom }}</span><span class="aide">{{ $fichier->tailleAffichee() }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
            @if($statut->estFini() && $travail->journal)
                <details class="carte p-5">
                    <summary class="cursor-pointer micro">Étapes ({{ count($travail->journal) }})</summary>
                    <ol class="flex flex-col gap-1.5 text-sm mt-3 max-h-[420px] overflow-y-auto">
                        @foreach($travail->journal as $etape)
                            <li class="flex gap-3"><span class="aide flex-none w-16">{{ $etape['heure'] }}</span><span>{{ $etape['texte'] }}</span></li>
                        @endforeach
                    </ol>
                </details>
            @endif
        </aside>
    </div>
</x-core::layouts.app>
