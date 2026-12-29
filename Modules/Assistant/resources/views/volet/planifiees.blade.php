{{-- Agenda, tâches datées, paiements et passages de Donalde des sept prochains jours. Un clic déplie la ligne, sans quitter la discussion. --}}
@forelse($jours as $jour => $prevus)
    @php($date = \Illuminate\Support\Carbon::parse($jour))
    <section>
        <h3 class="volet-titre">{{ $date->isToday() ? 'Aujourd’hui' : ($date->isTomorrow() ? 'Demain' : ucfirst($date->translatedFormat('l j F'))) }} @if(Route::has('taches.jour'))<a href="{{ route('taches.jour', $jour) }}">Ouvrir le jour</a>@else<span>{{ $prevus->count() }}</span>@endif</h3>
        @foreach($prevus as $prevu)
            @php($court = \Modules\Core\Support\TitreCourt::de($prevu->titre))
            <details class="volet-ligne" data-cle="prevu-{{ $prevu->cle() }}" data-recherche="{{ $prevu->titre }} {{ $prevu->detail }} {{ $prevu->domaine }}">
                <summary>
                    <span class="text-gris"><x-core::icone :nom="$prevu->icone" taille="17" /></span>
                    <span class="flex-1 min-w-0">
                        <b>{{ $court }}</b>
                        <small><em class="text-gris">{{ $prevu->domaine }}</em>@if($prevu->detail) · {{ $prevu->detail }}@endif</small>
                    </span>
                    <time>{{ $prevu->touteLaJournee ? 'Journée' : $prevu->quand->format('H\hi') }}</time>
                </summary>
                <div class="volet-detail">
                    @if($court !== $prevu->titre)<p class="text-sm font-semibold">{{ $prevu->titre }}</p>@endif
                    @if(filled($prevu->texte))<p class="text-sm whitespace-pre-line line-clamp-6">{{ $prevu->texte }}</p>@endif
                    <a href="{{ $prevu->lien }}" class="btn btn-blanc btn-sm">{{ $prevu->bouton }}</a>
                </div>
            </details>
        @endforeach
    </section>
@empty
    <p class="aide px-4 pb-3">Rien de planifié sur les sept prochains jours.</p>
@endforelse
