@php($titre = ucfirst($date->translatedFormat('l j F')))
<x-core::layouts.app :titre="$titre">
    <div x-data="{ ajout: {{ $errors->any() ? 'true' : 'false' }} }">
        <a href="{{ route('agenda.index', array_filter(['semaine' => $date->toDateString(), 'pole' => $pole?->value])) }}" class="btn btn-texte btn-sm mb-4 -ml-3"><x-core::icone nom="retour" /> La semaine</a>
        <x-core::titre surtitre="{{ $date->isToday() ? 'Aujourd’hui' : ($date->isTomorrow() ? 'Demain' : 'Agenda') }}" :titre="$titre"
            :sous="$evenements->isEmpty() ? 'Aucun rendez-vous ce jour-là.' : $evenements->count().' événement'.($evenements->count() > 1 ? 's' : '').'.'">
            <x-slot:actions>
                <a class="btn btn-blanc btn-icone" href="{{ route('agenda.jour', array_filter(['jour' => $date->copy()->subDay()->toDateString(), 'pole' => $pole?->value])) }}" aria-label="Jour précédent"><x-core::icone nom="retour" /></a>
                <a class="btn btn-blanc btn-icone" href="{{ route('agenda.jour', array_filter(['jour' => $date->copy()->addDay()->toDateString(), 'pole' => $pole?->value])) }}" aria-label="Jour suivant"><x-core::icone nom="fleche" /></a>
                <a class="btn btn-blanc" href="{{ route('taches.jour', $date->toDateString()) }}"><x-core::icone nom="tache" /> Tâches</a>
                <button type="button" class="btn btn-or" @click="ajout = !ajout"><x-core::icone nom="plus" /> Événement</button>
            </x-slot:actions>
        </x-core::titre>

        <form x-cloak x-show="ajout" x-transition method="POST" action="{{ route('agenda.store') }}" class="carte p-6 mb-6 grid sm:grid-cols-2 gap-4">
            @csrf
            @include('agenda::partials.formulaire', ['debutPropose' => $date->copy()->setTime(9, 0)])
            <div class="sm:col-span-2 flex justify-end gap-2">
                <button type="button" class="btn btn-blanc" @click="ajout = false">Annuler</button>
                <button class="btn btn-noir"><x-core::icone nom="check" /> Ajouter</button>
            </div>
        </form>

        <section class="carte overflow-hidden">
            @forelse($evenements as $evenement)
                @include('agenda::partials.evenement', ['detail' => true])
            @empty
                <x-core::vide icone="agenda" texte="Journée libre." />
            @endforelse
        </section>
    </div>
</x-core::layouts.app>
