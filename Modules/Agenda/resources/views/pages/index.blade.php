<x-core::layouts.app titre="Agenda">
    <div x-data="{ ajout: {{ $errors->any() ? 'true' : 'false' }} }">
        <x-core::titre surtitre="Agenda unifié" titre="Semaine du {{ $debut->translatedFormat('j F') }}" sous="Touchez un jour pour l’ouvrir, puis un rendez-vous pour tout voir. Synchronisé avec Google Calendar lorsqu’il est relié.">
            <x-slot:actions>
                <a class="btn btn-blanc btn-icone" href="{{ request()->fullUrlWithQuery(['semaine' => $debut->copy()->subWeek()->toDateString()]) }}" aria-label="Semaine précédente"><x-core::icone nom="retour" /></a>
                <a class="btn btn-blanc" href="{{ request()->fullUrlWithQuery(['semaine' => null]) }}">Cette semaine</a>
                <a class="btn btn-blanc btn-icone" href="{{ request()->fullUrlWithQuery(['semaine' => $debut->copy()->addWeek()->toDateString()]) }}" aria-label="Semaine suivante"><x-core::icone nom="fleche" /></a>
                <button type="button" class="btn btn-or" @click="ajout = !ajout"><x-core::icone nom="plus" /> Événement</button>
            </x-slot:actions>
        </x-core::titre>

        <form x-cloak x-show="ajout" x-transition method="POST" action="{{ route('agenda.store') }}" class="carte p-6 mb-6 grid sm:grid-cols-2 gap-4">
            @csrf
            @include('agenda::partials.formulaire')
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

        <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-3 md:gap-4">
            @foreach($evenements as $cle => $liste)
                @php($jour = \Illuminate\Support\Carbon::parse($cle))
                <x-core::carte-jour :lien="route('agenda.jour', ['jour' => $cle, 'pole' => $pole?->value])" :pastille="$jour->format('d')" :titre="ucfirst($jour->translatedFormat('l'))"
                    :sous="$liste->isEmpty() ? 'Aucun rendez-vous' : $liste->count().' événement'.($liste->count() > 1 ? 's' : '')" :aujourdhui="$jour->isToday()" vide="Journée libre."
                    :lignes="$liste->map(fn ($e) => [
                        'titre' => $e->titreCourt(),
                        'heure' => $e->toute_journee || ! $e->debut_at->isSameDay($jour) ? 'Journée' : $e->debut_at->format('H\hi'),
                        'feu' => $e->creneau_protege ? 'bg-black' : 'bg-or',
                    ])->all()" />
            @endforeach
        </div>
    </div>
</x-core::layouts.app>
