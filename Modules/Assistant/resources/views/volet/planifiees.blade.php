{{-- Agenda, tâches datées, paiements et passages de Donalde des sept prochains jours. --}}
@forelse($jours as $jour => $prevus)
    @php($date = \Illuminate\Support\Carbon::parse($jour))
    <section>
        <h3 class="volet-titre">{{ $date->isToday() ? 'Aujourd’hui' : ($date->isTomorrow() ? 'Demain' : ucfirst($date->translatedFormat('l j F'))) }} <span>{{ $prevus->count() }}</span></h3>
        @foreach($prevus as $prevu)
            <div class="volet-ligne volet-simple" data-recherche="{{ $prevu->titre }} {{ $prevu->detail }} {{ $prevu->domaine }}">
                <span class="text-gris"><x-core::icone :nom="$prevu->icone" taille="17" /></span>
                <a href="{{ $prevu->lien }}" class="flex-1 min-w-0">
                    <b>{{ $prevu->titre }}</b>
                    <small><em class="text-gris">{{ $prevu->domaine }}</em>@if($prevu->detail) · {{ $prevu->detail }}@endif</small>
                </a>
                <time>{{ $prevu->touteLaJournee ? 'Journée' : $prevu->quand->format('H\hi') }}</time>
            </div>
        @endforeach
    </section>
@empty
    <p class="aide px-4 pb-3">Rien de planifié sur les sept prochains jours.</p>
@endforelse
