{{-- Tâches du jour dans le volet de la discussion : celles commencées d'abord. --}}
@if($taches->isNotEmpty())
    <section aria-label="Vos tâches du jour">
        <h3 class="volet-titre">Vos tâches du jour <a href="{{ route('taches.index') }}">Tout voir</a></h3>
        @foreach($taches as $tache)
            @php($commencee = $tache->statut === \Modules\Taches\Enums\StatutTache::EnCours)
            <div class="volet-ligne volet-simple" data-recherche="{{ $tache->titre }} {{ $tache->interlocuteur }}">
                <form method="POST" action="{{ route('taches.basculer', $tache) }}">
                    @csrf<button class="coche !w-[22px] !h-[22px]" aria-label="Marquer « {{ $tache->titre }} » comme faite"></button>
                </form>
                <a href="{{ route('taches.show', $tache) }}" class="flex-1 min-w-0">
                    <b>{{ $tache->titreCourt() }}</b>
                    <small><em class="{{ $tache->estEnRetard() ? 'text-alerte' : ($commencee ? '' : 'text-gris') }}">{{ $tache->estEnRetard() ? 'En retard' : $tache->statut->libelle() }}</em>@if($tache->interlocuteur) · {{ $tache->interlocuteur }}@endif</small>
                </a>
                @if($tache->aUneHeure() || $tache->estEnRetard())<time>{{ $tache->echeance_at->isToday() ? $tache->echeance_at->format('H\hi') : $tache->echeance_at->translatedFormat('j M') }}</time>@endif
            </div>
        @endforeach
    </section>
@endif
