<x-core::layouts.app :titre="$titre">
    <div x-data="{ ajout: {{ $errors->any() ? 'true' : 'false' }} }">
        <a href="{{ route('taches.index', array_filter(['semaine' => $date?->toDateString(), 'pole' => $pole?->value])) }}" class="btn btn-texte btn-sm mb-4 -ml-3"><x-core::icone nom="retour" /> {{ $date ? 'La semaine' : 'Tâches' }}</a>
        <x-core::titre surtitre="{{ $date?->isToday() ? 'Aujourd’hui' : ($date?->isTomorrow() ? 'Demain' : 'Tâches') }}" :titre="$titre"
            :sous="($ouvertes->isEmpty() ? 'Rien à faire' : $ouvertes->count().' à faire').($faites->isNotEmpty() ? ', '.$faites->count().' déjà fait'.($faites->count() > 1 ? 'es' : 'e') : '').($pole ? ' · '.$pole->libelle() : '').'.'">
            <x-slot:actions>
                @if($date)
                    <a class="btn btn-blanc btn-icone" href="{{ route('taches.jour', array_filter(['jour' => $date->copy()->subDay()->toDateString(), 'pole' => $pole?->value])) }}" aria-label="Jour précédent"><x-core::icone nom="retour" /></a>
                    <a class="btn btn-blanc btn-icone" href="{{ route('taches.jour', array_filter(['jour' => $date->copy()->addDay()->toDateString(), 'pole' => $pole?->value])) }}" aria-label="Jour suivant"><x-core::icone nom="fleche" /></a>
                @endif
                <button type="button" class="btn btn-or" @click="ajout = !ajout"><x-core::icone nom="plus" /> Nouvelle tâche</button>
            </x-slot:actions>
        </x-core::titre>

        <form x-cloak x-show="ajout" x-transition method="POST" action="{{ route('taches.store') }}" class="carte p-6 mb-6">
            @csrf
            @include('taches::partials.formulaire', ['echeance' => $date?->copy()->setTime(17, 0)])
            <div class="flex justify-end gap-2 mt-4">
                <button type="button" class="btn btn-blanc" @click="ajout = false">Annuler</button>
                <button class="btn btn-noir"><x-core::icone nom="check" /> Ajouter</button>
            </div>
        </form>

        <div class="grid {{ $evenements->isNotEmpty() ? 'lg:grid-cols-[1fr_360px]' : '' }} gap-6 items-start">
            <section class="carte overflow-hidden" aria-label="Tâches">
                @forelse($ouvertes as $tache)
                    @include('taches::partials.ligne', ['detail' => true])
                @empty
                    <x-core::vide icone="check" :texte="$date ? 'Aucune tâche à faire ce jour-là.' : 'Rien ici.'" />
                @endforelse
                @if($faites->isNotEmpty())
                    <p class="micro px-4 pt-5 pb-2 text-gris border-t border-trait">Faites</p>
                    @foreach($faites as $tache)
                        @include('taches::partials.ligne')
                    @endforeach
                @endif
            </section>

            @if($evenements->isNotEmpty())
                <section class="carte overflow-hidden" aria-label="Rendez-vous">
                    <div class="flex items-center justify-between gap-3 p-4 border-b border-trait">
                        <p class="font-bold">Rendez-vous</p>
                        <a href="{{ route('agenda.jour', $date->toDateString()) }}" class="btn btn-blanc btn-sm">Agenda</a>
                    </div>
                    @foreach($evenements as $evenement)
                        @include('agenda::partials.evenement')
                    @endforeach
                </section>
            @endif
        </div>
    </div>
</x-core::layouts.app>
