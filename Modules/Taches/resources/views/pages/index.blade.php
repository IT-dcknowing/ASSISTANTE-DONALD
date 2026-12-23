<x-core::layouts.app titre="Tâches">
    <div x-data="{ ajout: {{ $errors->any() ? 'true' : 'false' }} }">
        <x-core::titre surtitre="Organisation" titre="Semaine du {{ $debut->translatedFormat('j F') }}" sous="Cabinet, famille, Église, études, vie sociale : vos tâches jour par jour, comme votre agenda.">
            <x-slot:actions>
                <a class="btn btn-blanc btn-icone" href="{{ request()->fullUrlWithQuery(['semaine' => $debut->copy()->subWeek()->toDateString()]) }}" aria-label="Semaine précédente"><x-core::icone nom="retour" /></a>
                <a class="btn btn-blanc" href="{{ request()->fullUrlWithQuery(['semaine' => null]) }}">Cette semaine</a>
                <a class="btn btn-blanc btn-icone" href="{{ request()->fullUrlWithQuery(['semaine' => $debut->copy()->addWeek()->toDateString()]) }}" aria-label="Semaine suivante"><x-core::icone nom="fleche" /></a>
                <button type="button" class="btn btn-or" @click="ajout = !ajout"><x-core::icone nom="plus" /> Nouvelle tâche</button>
            </x-slot:actions>
        </x-core::titre>

        <form x-cloak x-show="ajout" x-transition method="POST" action="{{ route('taches.store') }}" class="carte p-6 mb-6">
            @csrf
            @include('taches::partials.formulaire')
            <div class="flex justify-end gap-2 mt-4">
                <button type="button" class="btn btn-blanc" @click="ajout = false">Annuler</button>
                <button class="btn btn-noir"><x-core::icone nom="check" /> Ajouter</button>
            </div>
        </form>

        <div class="flex flex-wrap gap-2 mb-3">
            @foreach(['semaine' => 'Semaine', 'jour' => "Aujourd'hui", 'faites' => 'Faites', 'toutes' => 'Toutes'] as $cle => $libelle)
                <a href="{{ request()->fullUrlWithQuery(['vue' => $cle]) }}" class="seg {{ $vue === $cle ? 'actif' : '' }}">{{ $libelle }}</a>
            @endforeach
        </div>
        <div class="flex gap-2 mb-6 overflow-x-auto pb-1 -mx-4 px-4 md:mx-0 md:px-0">
            <a href="{{ request()->fullUrlWithQuery(['pole' => null]) }}" class="seg {{ $pole ? '' : 'actif-or' }}">Tous les pôles</a>
            @foreach(\Modules\Core\Enums\Pole::cases() as $p)
                <a href="{{ request()->fullUrlWithQuery(['pole' => $p->value]) }}" class="seg {{ $pole === $p ? 'actif-or' : '' }}">{{ $p->court() }}</a>
            @endforeach
        </div>

        <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4 items-start">
            @for($jour = $debut->copy(); $jour->lte($fin); $jour->addDay())
                @php($liste = $tachesParJour->get($jour->toDateString(), collect()))
                <section class="carte {{ $jour->isToday() ? 'ring-2 ring-or' : '' }}">
                    <div class="flex items-center gap-3 p-4 border-b border-trait">
                        <span class="grid place-items-center w-12 h-12 rounded-xl {{ $jour->isToday() ? 'lingot' : 'border border-black' }} font-display font-extrabold italic text-xl">{{ $jour->format('d') }}</span>
                        <div>
                            <p class="font-bold m-0">{{ ucfirst($jour->translatedFormat('l')) }}</p>
                            <p class="aide m-0">{{ $liste->count() }} tâche{{ $liste->count() > 1 ? 's' : '' }}</p>
                        </div>
                    </div>
                    @forelse($liste as $tache)
                        @include('taches::partials.ligne')
                    @empty
                        <p class="aide p-4 m-0">Aucune tâche.</p>
                    @endforelse
                </section>
            @endfor

            @if($enRetard->isNotEmpty())
                <section class="carte ring-2 ring-alerte/40">
                    <div class="flex items-center gap-3 p-4 border-b border-trait">
                        <span class="grid place-items-center w-12 h-12 rounded-xl border border-alerte text-alerte font-display font-extrabold italic text-xl">!</span>
                        <div>
                            <p class="font-bold m-0">En retard</p>
                            <p class="aide m-0">{{ $enRetard->count() }} tâche{{ $enRetard->count() > 1 ? 's' : '' }}</p>
                        </div>
                    </div>
                    @foreach($enRetard as $tache)
                        @include('taches::partials.ligne')
                    @endforeach
                </section>
            @endif

            @if($sansDate->isNotEmpty())
                <section class="carte">
                    <div class="flex items-center gap-3 p-4 border-b border-trait">
                        <span class="grid place-items-center w-12 h-12 rounded-xl border border-black font-display font-extrabold italic text-xl">•</span>
                        <div>
                            <p class="font-bold m-0">Sans échéance</p>
                            <p class="aide m-0">{{ $sansDate->count() }} tâche{{ $sansDate->count() > 1 ? 's' : '' }}</p>
                        </div>
                    </div>
                    @foreach($sansDate as $tache)
                        @include('taches::partials.ligne')
                    @endforeach
                </section>
            @endif
        </div>
    </div>
</x-core::layouts.app>
