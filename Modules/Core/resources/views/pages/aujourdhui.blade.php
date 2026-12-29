<x-core::layouts.app titre="Aujourd'hui">
    @php($maintenant = now())
    @php($heure = (int) $maintenant->format('G'))
    <div class="flex flex-wrap items-end justify-between gap-4 mb-8">
        <div>
            <p class="micro mb-2">{{ ucfirst($maintenant->translatedFormat('l j F Y')) }}</p>
            <h1 class="text-3xl md:text-5xl">{{ $heure < 12 ? 'Bonjour' : ($heure < 18 ? 'Bon après-midi' : 'Bonsoir') }}, {{ str(auth()->user()->name)->explode(' ')->last() }}.</h1>
            <p class="muted mt-2">Voici votre journée, tous pôles confondus.</p>
        </div>
    </div>

    @if(Route::has('assistant.envoyer'))
        <form method="POST" action="{{ route('assistant.envoyer') }}" class="carte p-2 pl-4 flex items-center gap-2 mb-8 apparait" data-saisie-libre>
            @csrf
            <x-core::icone nom="donalde" class="text-or-brun" />
            <input name="message" class="flex-1 min-w-0 bg-transparent outline-none text-[15px] py-3" placeholder="Écrivez ou dictez une tâche, un rendez-vous, un courriel…" autocomplete="off" required>
            <button type="button" class="btn btn-blanc btn-icone" data-dictee aria-label="Dicter"><x-core::icone nom="micro" /></button>
            <button class="btn btn-noir"><span class="hidden sm:inline">Confier à Donalde</span><x-core::icone nom="fleche" /></button>
        </form>
    @endif

    <div class="grid lg:grid-cols-[1fr_360px] gap-6 items-start">
        <div class="flex flex-col gap-6 min-w-0">
            @forelse($principaux as $panneau)
                @include($panneau['vue'], $panneau['donnees'])
            @empty
                <div class="carte"><x-core::vide texte="Aucun module n'a encore de panneau à afficher." /></div>
            @endforelse
        </div>
        <aside class="flex flex-col gap-6 min-w-0">
            @foreach($lateraux as $panneau)
                @include($panneau['vue'], $panneau['donnees'])
            @endforeach
        </aside>
    </div>
</x-core::layouts.app>
