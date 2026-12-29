@php
    $etat = match ($remplissage->statut) {
        'fait' => 'rempli le '.$remplissage->fait_le?->translatedFormat('j F Y à H\hi'),
        'annule' => 'remis comme avant le '.$remplissage->annule_le?->translatedFormat('j F Y à H\hi'),
        default => 'à confirmer dans la discussion : rien n’est encore écrit',
    };
@endphp
<x-core::layouts.app titre="Fichier rempli">
    <x-core::titre surtitre="Fichier rempli sur votre ordre" :titre="$remplissage->nom"
                   :sous="count($remplissage->modifs).' case(s) écrite(s), '.count($remplissage->vides).' laissée(s) vide(s) · '.$etat">
        <x-slot:actions>
            <a href="{{ route('integrations.remplissages.index') }}" class="btn btn-blanc btn-sm"><x-core::icone nom="retour" taille="15" /> Fichiers remplis</a>
            @if($remplissage->lien)
                <a href="{{ $remplissage->lien }}" target="_blank" rel="noopener noreferrer" class="btn btn-or btn-sm">Ouvrir le fichier</a>
            @endif
            @if($remplissage->resultat)
                <a href="{{ route('integrations.remplissages.telecharger', [$remplissage, 'apres']) }}" class="btn btn-blanc btn-sm">Ouvrir le fichier rempli</a>
            @endif
            <a href="{{ route('integrations.remplissages.telecharger', [$remplissage, 'avant']) }}" class="btn btn-blanc btn-sm">Ouvrir la copie d’avant</a>
        </x-slot:actions>
    </x-core::titre>

    @if($remplissage->modifs !== [])
        <h2 class="micro mb-3">{{ $remplissage->statut === 'propose' ? 'À écrire' : 'Écrit' }}</h2>
        <div class="carte mb-6">
            @foreach($remplissage->modifs as $m)
                <div class="ligne">
                    <span class="aide w-24 flex-none">{{ $m['cellule'] }}<br>{{ \Illuminate\Support\Str::limit($m['feuille'], 14) }}</span>
                    <div class="flex-1 min-w-0">
                        <b class="block">{{ $m['libelle'] }} : {{ $m['affiche'] }}</b>
                        <span class="aide block">Origine : {{ $m['origine'] ?: 'votre message' }}@if($m['avant']['type'] !== 'vide') · avant : « {{ $m['avant']['affiche'] }} »@endif</span>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if($remplissage->vides !== [])
        <h2 class="micro mb-3">Laissé vide</h2>
        <div class="carte mb-6">
            @foreach($remplissage->vides as $v)
                <div class="ligne">
                    <span class="aide w-24 flex-none">{{ $v['cellule'] }}<br>{{ \Illuminate\Support\Str::limit($v['feuille'], 14) }}</span>
                    <div class="flex-1 min-w-0">
                        <b class="block">{{ $v['libelle'] }}</b>
                        <span class="aide block">{{ ucfirst($v['raison']) }}</span>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if($annulable)
        <form method="POST" action="{{ route('integrations.remplissages.annuler', $remplissage) }}" class="carte p-6 flex flex-wrap items-center justify-between gap-3">
            @csrf
            <p class="aide max-w-xl">Les cases écrites par Donalde reprennent ce qu’elles contenaient. Celles que quelqu’un a changées depuis ne sont pas touchées.</p>
            <button class="btn btn-blanc">Remettre comme avant</button>
        </form>
    @elseif(! $remplissage->chezGoogle())
        <p class="aide">Votre fichier d’origine n’a pas été modifié : Donalde vous a remis une copie remplie.</p>
    @endif
</x-core::layouts.app>
