{{-- Un point à suivre : ce qui se passe, puis la prochaine étape proposée. $compact : sans les boutons secondaires. --}}
@php($compact ??= false)
<article class="ligne items-start">
    <span class="feu {{ $point->haute ? 'feu-rouge' : 'feu-orange' }} mt-2 flex-none"></span>
    <div class="flex-1 min-w-0">
        <a href="{{ $point->lien }}" @if($point->bouton) data-navigation="complete" data-sans-prechargement @endif class="font-semibold leading-snug text-black no-underline hover:underline block">{{ $point->titre }}</a>
        @if($point->detail)<p class="text-sm muted mt-1">{{ $point->detail }}</p>@endif
        @if($point->reporteAu)<p class="aide mt-1">Je vous en reparle {{ $point->reporteAu->translatedFormat('l j F') }}.</p>@endif

        @foreach($point->actions as $action)
            @if($action->apercu && ! $compact)
                <details class="mt-2">
                    <summary class="aide cursor-pointer">Voir ce que je propose : {{ mb_strtolower($action->libelle) }}</summary>
                    <p class="text-sm whitespace-pre-line mt-2 p-3 rounded-xl bg-or-pale">{{ $action->apercu }}</p>
                </details>
            @endif
        @endforeach

        <div class="flex flex-wrap items-center gap-2 mt-3">
            @if($point->reporteAu)
                <form method="POST" action="{{ route('core.suivi.reporter') }}">
                    @csrf<input type="hidden" name="point" value="{{ $point->cle }}"><input type="hidden" name="jours" value="0">
                    <button class="btn btn-blanc btn-sm">Remettre dans la liste</button>
                </form>
            @else
                @if($point->bouton)
                    <a href="{{ $point->lien }}" class="btn btn-or btn-sm" data-navigation="complete" data-sans-prechargement>{{ $point->bouton }}</a>
                @endif
                @foreach($compact ? array_slice($point->actions, 0, 1) : $point->actions as $action)
                    <form method="POST" action="{{ route('core.suivi.agir') }}">
                        @csrf<input type="hidden" name="point" value="{{ $point->cle }}"><input type="hidden" name="action" value="{{ $action->cle }}">
                        <button class="btn {{ $loop->first ? 'btn-or' : 'btn-blanc' }} btn-sm"><x-core::icone :nom="$action->icone" taille="15" /> {{ $action->libelle }}</button>
                    </form>
                @endforeach
                @unless($compact)
                    @if($point->regler)
                        <form method="POST" action="{{ route('core.suivi.agir') }}">
                            @csrf<input type="hidden" name="point" value="{{ $point->cle }}"><input type="hidden" name="action" value="regler">
                            <button class="btn btn-blanc btn-sm"><x-core::icone nom="check" taille="15" /> C’est réglé</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('core.suivi.reporter') }}">
                        @csrf<input type="hidden" name="point" value="{{ $point->cle }}">
                        <select name="jours" class="saisie !w-auto !min-h-[36px] text-xs" aria-label="Me le rappeler plus tard" data-soumission-auto>
                            <option value="" selected disabled>Plus tard…</option>
                            <option value="1">Demain</option>
                            <option value="3">Dans 3 jours</option>
                            <option value="7">Dans une semaine</option>
                        </select>
                    </form>
                    @unless($point->regler)
                        <form method="POST" action="{{ route('core.suivi.ecarter') }}">
                            @csrf<input type="hidden" name="point" value="{{ $point->cle }}">
                            <button class="btn btn-texte btn-sm">N’en parle plus</button>
                        </form>
                    @endunless
                @endunless
            @endif
        </div>
    </div>
</article>
