{{-- Boutons d'un point à suivre : la prochaine étape proposée, puis « réglé », « plus tard », « n'en parle plus ». --}}
@php($compact ??= false)
<div class="flex flex-wrap items-center gap-2 mt-3">
    @if($point->reporteAu)
        <form method="POST" action="{{ route('core.suivi.reporter') }}">
            @csrf<input type="hidden" name="point" value="{{ $point->cle }}"><input type="hidden" name="jours" value="0">
            <button class="btn btn-blanc btn-sm">Remettre dans la liste</button>
        </form>
    @else
        @if($point->bouton)
            <a href="{{ $point->lien }}" class="btn btn-or btn-sm" data-navigation="complete" data-sans-prechargement>{{ $point->bouton }}</a>
        @elseif($ouvrir ?? false)
            <a href="{{ $point->lien }}" class="btn btn-noir btn-sm">Ouvrir <x-core::icone nom="fleche" taille="15" /></a>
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
