<x-core::layouts.app titre="Anciens mails">
    <a href="{{ route('courriels.index') }}" class="btn btn-texte btn-sm mb-4"><x-core::icone nom="retour" /> Mail</a>

    <div class="mb-5">
        <h1 class="text-3xl">Vos anciens mails, en un résumé</h1>
        @if($resume)<p class="aide mt-1.5">{{ ucfirst($resume->periodeEnClair()) }}, toutes boîtes réunies : {{ $resume->nombre }} mail{{ $resume->nombre > 1 ? 's' : '' }}.</p>@endif
    </div>

    @if(! $resume)
        <div class="carte p-6 md:p-8">
            <h2 class="text-xl m-0">Pas encore de résumé</h2>
            <p class="mt-2 mb-0 max-w-[60ch]">
                @if($reprise['commencee'])
                    Je lis encore vos anciens mails : {{ $reprise['lus'] }} relus sur {{ $reprise['total'] }}. Le résumé s’écrira tout seul ensuite.
                @else
                    Il s’écrira tout seul, une fois vos boîtes reliées. <a href="{{ route('core.mes-connexions') }}" class="font-bold text-black">Ouvrir Connexions</a>
                @endif
            </p>
        </div>
    @else
        <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_minmax(320px,400px)] gap-5 items-start">
            <div class="grid grid-cols-1 gap-5 min-w-0">
                <section class="carte p-5 md:p-6">
                    <h2 class="text-xl m-0">Ce qui s’est passé</h2>
                    <p class="mt-3 mb-0 whitespace-pre-line leading-relaxed max-w-[70ch]">{{ $resume->contenu['synthese'] }}</p>
                </section>

                @if($resume->contenu['fait'] !== [])
                    <section class="carte p-5 md:p-6">
                        <h2 class="text-xl m-0">Ce qui a été fait</h2>
                        <ul class="mt-3 grid gap-2.5 list-none p-0 m-0">
                            @foreach($resume->contenu['fait'] as $ligne)
                                <li class="flex items-start gap-2.5"><span class="flex-none mt-1"><x-core::icone nom="check" taille="15" /></span><span class="flex-1 min-w-0 [overflow-wrap:anywhere]">{{ $ligne }}</span></li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>

            <section class="carte min-w-0">
                <div class="flex items-baseline gap-3 p-5 border-b border-trait"><h2 class="text-xl m-0">Ce qui attend encore</h2><span class="aide">{{ $nombre }}</span></div>
                @forelse($attente as $courriel)
                    <a href="{{ route('courriels.show', $courriel) }}" class="block px-5 py-3.5 border-b border-trait last:border-b-0 text-black no-underline hover:bg-or-pale/60">
                        <b class="block [overflow-wrap:anywhere]">{{ $courriel->action ?: $courriel->sujet ?: 'Sans objet' }}</b>
                        <span class="aide block mt-0.5">{{ $courriel->expediteur() }}, reçu le {{ $courriel->recu_le?->translatedFormat('j F') }}</span>
                        @if($courriel->echeance_le)<span class="flex mt-1.5"><span class="badge {{ $courriel->echeance_le->lt(today()) ? 'b-alerte' : 'b-attention' }}">{{ $courriel->echeance_le->lt(today()) ? 'Échéance passée le ' : 'Avant le ' }}{{ $courriel->echeance_le->translatedFormat('j F') }}</span></span>@endif
                    </a>
                @empty
                    <p class="aide p-5 m-0">Rien n’attend de votre part.</p>
                @endforelse
                @if($nombre > $attente->count())<p class="p-5 m-0"><a href="{{ route('courriels.index', ['a_traiter' => 1]) }}" class="font-bold text-black">Voir tous les mails à traiter</a></p>@endif
            </section>
        </div>
        <p class="aide mt-5 px-1">Chaque ancien mail reste dans la liste. Ouvrez-en un pour me demander de l’expliquer en détail.</p>
    @endif
</x-core::layouts.app>
