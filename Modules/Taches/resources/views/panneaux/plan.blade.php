@if($creneaux->isNotEmpty())
    <section class="carte apparait">
        <div class="p-5 border-b border-trait">
            <p class="micro">Organisée par Donalde</p>
            <h2 class="text-xl mt-1">Votre journée</h2>
        </div>
        @foreach($creneaux as $creneau)
            <a href="{{ route('taches.show', $creneau['tache']) }}" class="ligne no-underline text-black hover:bg-or-pale">
                <span class="font-mono text-sm flex-none w-[104px] {{ $creneau['fin']->isPast() ? 'muted' : '' }}">{{ $creneau['debut']->format('H\hi') }}–{{ $creneau['fin']->format('H\hi') }}</span>
                <span class="flex-1 min-w-0 font-semibold truncate">{{ $creneau['tache']->titreCourt() }}</span>
                <span class="hidden sm:inline"><x-core::pole :pole="$creneau['tache']->pole" /></span>
            </a>
        @endforeach
    </section>
@endif
