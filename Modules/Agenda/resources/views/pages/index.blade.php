<x-core::layouts.app titre="Agenda">
    <div x-data="{ ajout: {{ $errors->any() ? 'true' : 'false' }} }">
        <x-core::titre surtitre="Agenda unifié" titre="Semaine du {{ $debut->translatedFormat('j F') }}" sous="Un calendrier par pôle, synchronisé avec Google Calendar lorsqu'il est relié.">
            <x-slot:actions>
                <a class="btn btn-blanc btn-icone" href="{{ request()->fullUrlWithQuery(['semaine' => $debut->copy()->subWeek()->toDateString()]) }}" aria-label="Semaine précédente"><x-core::icone nom="retour" /></a>
                <a class="btn btn-blanc" href="{{ request()->fullUrlWithQuery(['semaine' => null]) }}">Cette semaine</a>
                <a class="btn btn-blanc btn-icone" href="{{ request()->fullUrlWithQuery(['semaine' => $debut->copy()->addWeek()->toDateString()]) }}" aria-label="Semaine suivante"><x-core::icone nom="fleche" /></a>
                <button type="button" class="btn btn-or" @click="ajout = !ajout"><x-core::icone nom="plus" /> Événement</button>
            </x-slot:actions>
        </x-core::titre>

        <form x-cloak x-show="ajout" x-transition method="POST" action="{{ route('agenda.store') }}" class="carte p-6 mb-6 grid sm:grid-cols-2 gap-4">
            @csrf
            <div class="sm:col-span-2"><x-core::champ nom="titre" libelle="Intitulé" requis placeholder="Ex. RDV banque NSIA" /></div>
            <x-core::champ nom="pole" libelle="Pôle" :options="\Modules\Core\Enums\Pole::options()" :valeur="request('pole', 'cabinet')" requis />
            <x-core::champ nom="lieu" libelle="Lieu" />
            <x-core::champ nom="debut_at" libelle="Début" type="datetime-local" requis />
            <x-core::champ nom="fin_at" libelle="Fin" type="datetime-local" />
            <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="creneau_protege" value="1" class="accent-black w-4 h-4"> Créneau protégé (lecture biblique, sport, cours…) : Donalde le défend contre les rendez-vous</label>
            <div class="sm:col-span-2 flex justify-end gap-2">
                <button type="button" class="btn btn-blanc" @click="ajout = false">Annuler</button>
                <button class="btn btn-noir"><x-core::icone nom="check" /> Ajouter</button>
            </div>
        </form>

        <div class="flex gap-2 mb-6 overflow-x-auto pb-1 -mx-4 px-4 md:mx-0 md:px-0">
            <a href="{{ request()->fullUrlWithQuery(['pole' => null]) }}" class="seg {{ $pole ? '' : 'actif-or' }}">Tous les pôles</a>
            @foreach(\Modules\Core\Enums\Pole::cases() as $p)
                <a href="{{ request()->fullUrlWithQuery(['pole' => $p->value]) }}" class="seg {{ $pole === $p ? 'actif-or' : '' }}">{{ $p->court() }}</a>
            @endforeach
        </div>

        <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4 items-start">
            @for($jour = $debut->copy(); $jour->lte($fin); $jour->addDay())
                @php($liste = $evenements->get($jour->toDateString(), collect()))
                <section class="carte {{ $jour->isToday() ? 'ring-2 ring-or' : '' }}">
                    <div class="flex items-center gap-3 p-4 border-b border-trait">
                        <span class="grid place-items-center w-12 h-12 rounded-xl {{ $jour->isToday() ? 'lingot' : 'border border-black' }} font-display font-extrabold italic text-xl">{{ $jour->format('d') }}</span>
                        <div>
                            <p class="font-bold">{{ ucfirst($jour->translatedFormat('l')) }}</p>
                            <p class="aide">{{ $liste->count() }} événement{{ $liste->count() > 1 ? 's' : '' }}</p>
                        </div>
                    </div>
                    @forelse($liste as $evenement)
                        @include('agenda::partials.evenement', ['supprimable' => true])
                    @empty
                        <p class="aide p-4">Journée libre.</p>
                    @endforelse
                </section>
            @endfor
        </div>
    </div>
</x-core::layouts.app>
