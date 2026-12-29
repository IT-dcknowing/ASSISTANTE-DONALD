@php($total = $groupes->flatten(1)->count())
<x-core::layouts.app titre="À suivre">
    <x-core::titre surtitre="Suivi de Donalde" titre="À suivre" sous="Ce qui compte vraiment, classé par temps restant : tâches, agenda, clients, paiements, courriels et messages. Touchez une ligne pour voir le détail et agir.">
        <x-slot:actions><a href="{{ route('core.reglages') }}" class="btn btn-blanc btn-sm"><x-core::icone nom="horloge" taille="15" /> Heures des rappels</a></x-slot:actions>
    </x-core::titre>

    @if($total > 0)
        <nav class="grid grid-cols-5 gap-1.5 md:gap-3 mb-6" aria-label="Temps restant">
            @foreach($tranches as $cle => [$titre, $aide])
                @php($nombre = $groupes->get($cle)?->count() ?? 0)
                <a @if($nombre) href="#{{ $cle }}" @endif class="carte !rounded-2xl px-0.5 py-3 md:p-4 text-center md:text-left no-underline text-black block {{ $nombre ? 'souleve' : 'opacity-50' }} {{ $cle === 'retard' && $nombre ? '!border-alerte' : '' }}">
                    <span class="chiffre text-2xl leading-none block {{ $cle === 'retard' && $nombre ? 'text-alerte' : '' }}">{{ $nombre }}</span>
                    <span class="font-bold text-[10.5px] tracking-tight md:tracking-normal md:text-sm leading-tight block mt-2">{{ $titre }}</span>
                </a>
            @endforeach
        </nav>
    @endif

    <div class="grid gap-6">
        @forelse($groupes as $cle => $liste)
            <section class="carte overflow-hidden scroll-mt-24" id="{{ $cle }}">
                <header class="p-5 border-b border-trait flex items-center justify-between gap-3">
                    <div><h2 class="text-lg">{{ $tranches[$cle][0] }}</h2><p class="aide mt-1">{{ $tranches[$cle][1] }}</p></div>
                    <span class="badge {{ $cle === 'retard' ? 'b-alerte' : '' }}">{{ $liste->count() }}</span>
                </header>
                @foreach($liste->take(6) as $point)
                    @include('core::partials.point-ligne')
                @endforeach
                @if($liste->count() > 6)
                    <details class="deplie-suite">
                        <summary>Voir les {{ $liste->count() - 6 }} autres</summary>
                        @foreach($liste->slice(6) as $point)
                            @include('core::partials.point-ligne')
                        @endforeach
                    </details>
                @endif
            </section>
        @empty
            <div class="carte">
                <x-core::vide icone="check" texte="Rien en retard, rien à confirmer et aucune échéance dans les dix prochains jours." />
                <p class="aide text-center px-6 pb-6 -mt-4">J’ai regardé : {{ mb_strtolower(implode(', ', $domaines)) }}. S’il manque quelque chose, vérifiez vos <a href="{{ route('core.mes-connexions') }}" class="underline text-black">connexions</a>.</p>
            </div>
        @endforelse

        @if($reportes->isNotEmpty())
            <details class="carte overflow-hidden">
                <summary class="p-5 cursor-pointer font-semibold">Pour plus tard ({{ $reportes->count() }})</summary>
                @foreach($reportes as $point)
                    @include('core::partials.point-ligne')
                @endforeach
            </details>
        @endif
    </div>
</x-core::layouts.app>
