{{-- Une tâche en résumé : coche, titre court, début du détail. Toute la ligne ouvre la fiche. --}}
@php($faite = $tache->statut === \Modules\Taches\Enums\StatutTache::Faite)
@php($reste = $faite ? null : $tache->reste())
<div class="ligne ligne-ouvrable items-start {{ $faite ? 'opacity-60' : '' }}">
    <form method="POST" action="{{ route('taches.basculer', $tache) }}" class="relative z-[1]">
        @csrf
        <button class="coche {{ $faite ? 'faite' : '' }}" aria-label="{{ $faite ? 'Rouvrir' : 'Marquer comme faite' }}">@if($faite)<x-core::icone nom="check" taille="16" />@endif</button>
    </form>
    <div class="flex-1 min-w-0">
        <a href="{{ route('taches.show', $tache) }}" class="ligne-lien font-semibold leading-snug {{ $faite ? 'line-through' : '' }}">{{ $tache->titreCourt() }}</a>
        @if($detail ?? false)
            @if(filled($tache->description) || $tache->titreCourt() !== $tache->titre)<p class="text-sm muted mt-1 line-clamp-2">{{ $tache->titreCourt() !== $tache->titre ? $tache->titre : $tache->description }}</p>@endif
        @endif
        <div class="flex flex-wrap items-center gap-2 mt-1.5 text-xs muted">
            <x-core::pole :pole="$tache->pole" />
            <span class="inline-flex items-center gap-1"><span class="feu {{ $tache->priorite->feu() }}"></span>{{ $tache->priorite->libelle() }}</span>
            @if($reste && ($reste->estDepasse() || $reste->jours() > 0))<span class="{{ $reste->estDepasse() ? 'text-alerte font-bold' : '' }}">{{ $reste->enClair() }}</span>@endif
            @if($tache->reports > 1)<span class="badge b-attention">Reportée {{ $tache->reports }}×</span>@endif
            @if($tache->interlocuteur)<span class="truncate max-w-full">· {{ $tache->interlocuteur }}</span>@endif
        </div>
    </div>
    @if($tache->aUneHeure())<time class="chiffre text-sm flex-none">{{ $tache->echeance_at->format('H\hi') }}</time>@endif
</div>
