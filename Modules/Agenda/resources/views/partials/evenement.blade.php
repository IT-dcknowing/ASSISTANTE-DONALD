{{-- Toute la ligne ouvre la fiche du rendez-vous. --}}
<div class="ligne ligne-ouvrable">
    <div class="w-16 text-center flex-none">
        @if($evenement->toute_journee)
            <span class="micro">Journée</span>
        @else
            <span class="chiffre block">{{ $evenement->debut_at->format('H\hi') }}</span>
            <span class="aide">{{ $evenement->finEffective()->format('H\hi') }}</span>
        @endif
    </div>
    <span class="w-1 self-stretch rounded-full {{ $evenement->creneau_protege ? 'bg-black' : 'bg-or' }}"></span>
    <div class="flex-1 min-w-0">
        <a href="{{ route('agenda.show', $evenement) }}" class="ligne-lien font-semibold leading-snug">{{ $evenement->titreCourt() }}</a>
        @if(($detail ?? false) && filled($evenement->description))<p class="text-sm muted mt-1 line-clamp-2">{{ $evenement->description }}</p>@endif
        <div class="flex flex-wrap items-center gap-2 mt-1 text-xs muted">
            <x-core::pole :pole="$evenement->pole" />
            @if($evenement->lieu)<span>{{ $evenement->lieu }}</span>@endif
            @if($evenement->creneau_protege)<span class="badge b-noir"><x-core::icone nom="cadenas" taille="12" /> Protégé</span>@endif
            @if($evenement->source === \Modules\Agenda\Models\Evenement::SOURCE_PLAN)<span class="badge b-or">Placé par Donalde</span>@endif
            @if($evenement->google_event_id)<span class="badge b-ok">Google</span>@endif
        </div>
    </div>
</div>
