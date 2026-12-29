<x-core::layouts.app titre="Tâches">
    <div x-data="{ ajout: {{ $errors->any() ? 'true' : 'false' }} }">
        <x-core::titre surtitre="Organisation" titre="Semaine du {{ $debut->translatedFormat('j F') }}" sous="Cabinet, famille, Église, études, vie sociale : vos tâches jour par jour. Touchez un jour pour l’ouvrir, puis une tâche pour tout voir.">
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

        @php
            $ligne = fn (\Modules\Taches\Models\Tache $t, bool $dater = false): array => [
                'titre' => $t->titreCourt(),
                'heure' => $dater ? $t->echeance_at?->translatedFormat('j M') : ($t->aUneHeure() ? $t->echeance_at->format('H\hi') : null),
                'feu' => $t->priorite->feu(),
                'fait' => $t->statut === \Modules\Taches\Enums\StatutTache::Faite,
                'alerte' => $t->statut->estOuverte() && $t->reste()?->estDepasse(),
            ];
            $compte = fn (int $n, string $vide = 'Aucune tâche'): string => $n === 0 ? $vide : $n.' tâche'.($n > 1 ? 's' : '');
        @endphp
        <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-3 md:gap-4">
            @if($enRetard->isNotEmpty())
                <x-core::carte-jour :lien="route('taches.jour', ['jour' => 'en-retard', 'pole' => $pole?->value])" pastille="!" titre="En retard" :sous="$compte($enRetard->count())" alerte
                    :lignes="$enRetard->map(fn ($t) => $ligne($t, true))->values()->all()" />
            @endif
            @for($jour = $debut->copy(); $jour->lte($fin); $jour->addDay())
                @php($liste = $tachesParJour->get($jour->toDateString(), collect()))
                @php($faites = $vue === 'faites' ? 0 : $liste->filter(fn ($t) => $t->statut === \Modules\Taches\Enums\StatutTache::Faite)->count())
                <x-core::carte-jour :lien="route('taches.jour', ['jour' => $jour->toDateString(), 'pole' => $pole?->value])" :pastille="$jour->format('d')" :titre="ucfirst($jour->translatedFormat('l'))"
                    :sous="$compte($liste->count()).($faites ? ', dont '.$faites.' faite'.($faites > 1 ? 's' : '') : '')" :aujourdhui="$jour->isToday()"
                    :lignes="$liste->map(fn ($t) => $ligne($t))->values()->all()" vide="Journée libre." />
            @endfor
            @if($sansDate->isNotEmpty())
                <x-core::carte-jour :lien="route('taches.jour', ['jour' => 'sans-date', 'pole' => $pole?->value])" pastille="•" titre="Sans échéance" :sous="$compte($sansDate->count())"
                    :lignes="$sansDate->map(fn ($t) => $ligne($t))->values()->all()" />
            @endif
        </div>
    </div>
</x-core::layouts.app>
