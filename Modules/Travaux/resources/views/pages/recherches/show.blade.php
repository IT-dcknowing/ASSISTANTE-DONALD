@php
    $fiches = $recherche->fiches ?? [];
    $jour = fn (?string $date): ?string => $date ? \Illuminate\Support\Carbon::parse($date)->translatedFormat('j F Y') : null;
    $enCours = in_array($recherche->statut, [\Modules\Travaux\Enums\StatutRecherche::EnAttente, \Modules\Travaux\Enums\StatutRecherche::EnCours], true);
@endphp
<x-core::layouts.app titre="Veille">
    <x-core::titre :surtitre="$recherche->type->libelle().' · '.$recherche->created_at->translatedFormat('l j F Y, H\hi')" :titre="\Illuminate\Support\Str::limit($recherche->question, 110)"
                   :sous="$enCours ? 'Donalde cherche. Actualisez cette page dans une à trois minutes.' : count($fiches).' élément(s) · coût estimé '.$recherche->coutAffiche()">
        <x-slot:actions>
            <a href="{{ route('travaux.recherches.index') }}" class="btn btn-blanc btn-sm"><x-core::icone nom="retour" taille="15" /> Veille</a>
            @if($enCours)
                <a href="{{ route('travaux.recherches.show', $recherche) }}" class="btn btn-or btn-sm">Actualiser</a>
            @endif
        </x-slot:actions>
    </x-core::titre>

    @if($recherche->erreur)
        <div class="carte p-5 mb-6 t-alerte flex gap-3 items-start">
            <x-core::icone nom="alerte" />
            <p class="text-sm">{{ $recherche->erreur }}</p>
        </div>
    @endif

    <div class="flex flex-col gap-4">
        @foreach($fiches as $fiche)
            @php($niveau = \Modules\Travaux\Enums\NiveauPreuve::from($fiche['niveau']))
            <article class="carte p-6">
                <div class="flex flex-wrap items-center gap-2 mb-2">
                    <span class="badge {{ $niveau->badge() }}">{{ $niveau->libelle() }}</span>
                    @if($fiche['echeance'])<span class="badge b-attention">Échéance : {{ $jour($fiche['echeance']) }}</span>@endif
                </div>
                <h2 class="font-bold">{{ $fiche['titre'] }}</h2>
                <p class="aide mb-3">{{ collect([$fiche['organisme'], $fiche['nature'], $jour($fiche['date_publication']) ?? 'date non trouvée à la source', $fiche['date_effet'] ? 'effet : '.$jour($fiche['date_effet']) : null])->filter()->join(' · ') }}</p>
                <p class="text-sm mb-2"><b>Ce qui change :</b> {{ $fiche['ce_qui_change'] }}</p>
                @if($fiche['pour_qui'])<p class="text-sm mb-2"><b>Pour qui :</b> {{ $fiche['pour_qui'] }}</p>@endif
                @if($fiche['passage'])<p class="text-sm mb-2"><b>Écrit à la source :</b> « {{ $fiche['passage'] }} »</p>@endif
                @if($fiche['motif'] || $fiche['reserve'])<p class="text-sm mb-2"><b>À savoir :</b> {{ trim($fiche['motif'].' '.$fiche['reserve']) }}</p>@endif
                @if($fiche['a_controler'] !== [])<p class="text-sm mb-2"><b>À contrôler dans le PDF :</b> {{ implode(' ; ', $fiche['a_controler']) }}</p>@endif
                <div class="flex flex-wrap items-center justify-between gap-3 mt-4">
                    <div class="flex flex-col gap-1 min-w-0">
                        @foreach($fiche['sources'] as $source)
                            <a href="{{ $source['adresse'] }}" target="_blank" rel="noopener noreferrer" class="text-sm underline truncate">{{ $source['titre'] }} ({{ parse_url($source['adresse'], PHP_URL_HOST) }}){{ $source['lue'] ? '' : ', non ouverte' }}</a>
                        @endforeach
                    </div>
                    @can('gerer-memoire')
                        <form method="POST" action="{{ route('travaux.recherches.garder', $recherche) }}">
                            @csrf
                            <input type="hidden" name="numero" value="{{ $loop->iteration }}">
                            <button class="btn btn-blanc btn-sm"><x-core::icone nom="dossier" taille="15" /> Garder en mémoire</button>
                        </form>
                    @endcan
                </div>
            </article>
        @endforeach

        @if(! $enCours && $fiches === [] && ! $recherche->erreur)
            <div class="carte"><x-core::vide icone="recherche" texte="Rien de nouveau trouvé." /></div>
        @endif
        @if($recherche->bilan || $recherche->ecartees)
            <p class="aide">{{ $recherche->bilan }}@if($recherche->ecartees) {{ $recherche->ecartees }} élément(s) retiré(s) faute de source.@endif</p>
        @endif
    </div>
</x-core::layouts.app>
