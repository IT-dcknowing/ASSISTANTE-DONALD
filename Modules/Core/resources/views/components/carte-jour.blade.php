{{--
    Carte d'un jour, entièrement cliquable : elle ouvre la page du jour.
    $lignes : liste de ['titre', 'heure' => ?, 'feu' => ?classe, 'fait' => ?bool, 'alerte' => ?bool]. Au-delà de $max, le reste est compté.
--}}
@props(['lien', 'pastille', 'titre', 'sous', 'lignes' => [], 'vide' => '', 'max' => 4, 'aujourdhui' => false, 'alerte' => false])
@php($reste = count($lignes) - $max)
<a href="{{ $lien }}" {{ $attributes->merge(['class' => 'carte carte-jour souleve'.($aujourdhui ? ' ring-2 ring-or' : '').($alerte ? ' ring-2 ring-alerte/40' : '')]) }}>
    <span class="carte-jour-tete">
        <span class="carte-jour-pastille {{ $aujourdhui ? 'lingot' : ($alerte ? 'border border-alerte text-alerte' : 'border border-black') }}">{{ $pastille }}</span>
        <span class="flex-1 min-w-0">
            <b class="block">{{ $titre }}</b>
            <span class="aide block">{{ $sous }}</span>
        </span>
        <x-core::icone nom="fleche" taille="16" class="text-gris" />
    </span>
    @if($lignes === [])
        <span class="aide carte-jour-vide">{{ $vide }}</span>
    @else
        <span class="carte-jour-lignes">
            @foreach(array_slice($lignes, 0, $max) as $ligne)
                <span class="carte-jour-ligne {{ ($ligne['fait'] ?? false) ? 'fait' : '' }}">
                    @if(isset($ligne['feu']))<span class="feu {{ $ligne['feu'] }}"></span>@endif
                    <span class="flex-1 min-w-0 truncate">{{ $ligne['titre'] }}</span>
                    @if($ligne['heure'] ?? null)<time class="{{ ($ligne['alerte'] ?? false) ? 'text-alerte' : '' }}">{{ $ligne['heure'] }}</time>@endif
                </span>
            @endforeach
            @if($reste > 0)<span class="carte-jour-reste">+ {{ $reste }} autre{{ $reste > 1 ? 's' : '' }}</span>@endif
        </span>
    @endif
</a>
