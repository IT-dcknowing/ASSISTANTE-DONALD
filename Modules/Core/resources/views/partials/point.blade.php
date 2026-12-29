{{-- Un point à suivre : ce qui se passe, puis la prochaine étape proposée. $compact : sans les boutons secondaires. --}}
@php($compact ??= false)
@php($reste = $point->reste())
<article class="ligne items-start">
    <span class="feu {{ $point->haute ? 'feu-rouge' : 'feu-orange' }} mt-2 flex-none"></span>
    <div class="flex-1 min-w-0">
        <a href="{{ $point->lien }}" @if($point->bouton) data-navigation="complete" data-sans-prechargement @endif class="font-semibold leading-snug text-black no-underline hover:underline block">{{ $compact ? \Modules\Core\Support\TitreCourt::de($point->titre, 90) : $point->titre }}</a>
        @if($reste)<span class="badge {{ $reste->badge() }} mt-1">{{ $reste->enClair() }}</span>@endif
        @if($point->detail)<p class="text-sm muted mt-1 {{ $compact ? 'line-clamp-2' : '' }}">{{ $point->detail }}</p>@endif
        @if($point->reporteAu)<p class="aide mt-1">Je vous en reparle {{ $point->reporteAu->translatedFormat('l j F') }}.</p>@endif

        @unless($compact) @include('core::partials.point-propositions') @endunless
        @include('core::partials.point-gestes')
    </div>
</article>
