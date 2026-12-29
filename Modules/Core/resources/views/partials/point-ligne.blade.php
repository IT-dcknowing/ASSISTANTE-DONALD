{{-- Un point sur une ligne : temps restant, titre court. Un clic déplie le détail et les gestes. --}}
@php($reste = $point->reste())
<details class="deplie">
    <summary>
        <span class="badge {{ $reste ? $reste->badge() : ($point->haute ? 'b-alerte' : 'b-contour') }} deplie-delai">{{ $reste ? $reste->enClair() : ($point->haute ? 'Urgent' : 'À décider') }}</span>
        <span class="flex-1 min-w-0">
            <b>{{ \Modules\Core\Support\TitreCourt::de($point->titre, 80) }}</b>
            <small>@if($point->haute && $reste)<em>Prioritaire</em> · @endif{{ $point->domaine }}</small>
        </span>
        <x-core::icone nom="chevron" taille="18" class="deplie-chevron" />
    </summary>
    <div class="deplie-corps">
        @if(\Modules\Core\Support\TitreCourt::de($point->titre, 80) !== $point->titre)<p class="font-semibold">{{ $point->titre }}</p>@endif
        @if($point->detail)<p class="text-sm">{{ $point->detail }}</p>@endif
        @if($point->reporteAu)<p class="aide mt-1">Je vous en reparle {{ $point->reporteAu->translatedFormat('l j F') }}.</p>@endif
        @include('core::partials.point-propositions')
        @include('core::partials.point-gestes', ['ouvrir' => true, 'compact' => false])
    </div>
</details>
