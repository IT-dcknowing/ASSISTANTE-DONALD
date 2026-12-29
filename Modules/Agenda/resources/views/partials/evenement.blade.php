<div class="ligne">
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
        <p class="font-semibold leading-snug">{{ $evenement->titre }}</p>
        <div class="flex flex-wrap items-center gap-2 mt-1 text-xs muted">
            <x-core::pole :pole="$evenement->pole" />
            @if($evenement->lieu)<span>{{ $evenement->lieu }}</span>@endif
            @if($evenement->creneau_protege)<span class="badge b-noir"><x-core::icone nom="cadenas" taille="12" /> Protégé</span>@endif
            @if($evenement->source === \Modules\Agenda\Models\Evenement::SOURCE_PLAN)<span class="badge b-or">Placé par Donalde</span>@endif
            @if($evenement->google_event_id)<span class="badge b-ok">Google</span>@endif
        </div>
    </div>
    @isset($supprimable)
        <form method="POST" action="{{ route('agenda.destroy', $evenement) }}" data-confirmer="Retirer cet événement ?">
            @csrf @method('DELETE')
            <button class="btn btn-texte btn-sm btn-icone" aria-label="Retirer"><x-core::icone nom="poubelle" taille="15" /></button>
        </form>
    @endisset
</div>
