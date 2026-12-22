<x-core::layouts.app titre="Tâches">
    <div x-data="{ ajout: {{ $errors->any() ? 'true' : 'false' }} }">
        <x-core::titre surtitre="Organisation" titre="Tous vos engagements" sous="Cabinet, famille, Église, études, vie sociale : classés en cartes comme votre agenda.">
            <x-slot:actions>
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
            @foreach(['jour' => "Aujourd'hui", 'ouvertes' => 'Ouvertes', 'faites' => 'Faites', 'toutes' => 'Toutes'] as $cle => $libelle)
                <a href="{{ request()->fullUrlWithQuery(['vue' => $cle, 'page' => null]) }}" class="seg {{ $vue === $cle ? 'actif' : '' }}">{{ $libelle }}</a>
            @endforeach
        </div>
        <div class="flex gap-2 mb-6 overflow-x-auto pb-1 -mx-4 px-4 md:mx-0 md:px-0">
            <a href="{{ request()->fullUrlWithQuery(['pole' => null, 'page' => null]) }}" class="seg {{ $pole ? '' : 'actif-or' }}">Tous les pôles</a>
            @foreach(\Modules\Core\Enums\Pole::cases() as $p)
                <a href="{{ request()->fullUrlWithQuery(['pole' => $p->value, 'page' => null]) }}" class="seg {{ $pole === $p ? 'actif-or' : '' }}">{{ $p->court() }}</a>
            @endforeach
        </div>

        @php
            $collection = $taches->getCollection();
            $enRetard = $collection->filter(fn ($t) => $t->statut !== \Modules\Taches\Enums\StatutTache::Faite && $t->estEnRetard());
            $aujourdhui = $collection->filter(fn ($t) => $t->statut !== \Modules\Taches\Enums\StatutTache::Faite && ! $t->estEnRetard() && $t->echeance_at?->isToday());
            $aVenir = $collection->filter(fn ($t) => $t->statut !== \Modules\Taches\Enums\StatutTache::Faite && $t->echeance_at && $t->echeance_at->isFuture() && ! $t->echeance_at->isToday());
            $sansDate = $collection->filter(fn ($t) => $t->statut !== \Modules\Taches\Enums\StatutTache::Faite && ! $t->echeance_at);
            $faites = $collection->filter(fn ($t) => $t->statut === \Modules\Taches\Enums\StatutTache::Faite);

            $sections = collect([
                ['titre' => 'En retard', 'badge' => '!', 'style' => 'border border-alerte text-alerte', 'anneau' => 'ring-2 ring-alerte/40', 'items' => $enRetard, 'toujours' => false],
                ['titre' => "Aujourd'hui", 'badge' => now()->format('d'), 'style' => 'lingot', 'anneau' => 'ring-2 ring-or', 'items' => $aujourdhui, 'toujours' => $vue !== 'faites'],
                ['titre' => 'À venir', 'badge' => '→', 'style' => 'border border-black', 'anneau' => '', 'items' => $aVenir, 'toujours' => $vue !== 'faites' && $vue !== 'jour'],
                ['titre' => 'Sans échéance', 'badge' => '•', 'style' => 'border border-black', 'anneau' => '', 'items' => $sansDate, 'toujours' => false],
                ['titre' => 'Terminées', 'badge' => '✓', 'style' => 'border border-ok text-ok', 'anneau' => '', 'items' => $faites, 'toujours' => $vue === 'faites'],
            ])->filter(fn (array $s) => $s['toujours'] || $s['items']->isNotEmpty());
        @endphp

        @if($collection->isEmpty() && $vue !== 'jour')
            <div class="carte">
                <x-core::vide icone="tache" texte="Aucune tâche ici. Dictez-en une à Donald ou ajoutez-la." />
            </div>
        @else
            <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4 items-start">
                @foreach($sections as $section)
                    <section class="carte {{ $section['anneau'] }}">
                        <div class="flex items-center gap-3 p-4 border-b border-trait">
                            <span class="grid place-items-center w-12 h-12 rounded-xl {{ $section['style'] }} font-display font-extrabold italic text-xl">{{ $section['badge'] }}</span>
                            <div>
                                <p class="font-bold m-0">{{ $section['titre'] }}</p>
                                <p class="aide m-0">{{ $section['items']->count() }} tâche{{ $section['items']->count() > 1 ? 's' : '' }}</p>
                            </div>
                        </div>
                        @forelse($section['items'] as $tache)
                            @include('taches::partials.ligne')
                        @empty
                            <p class="aide p-4 m-0">Aucune tâche dans cette section.</p>
                        @endforelse
                    </section>
                @endforeach
            </div>
        @endif
        <div class="mt-4">{{ $taches->links() }}</div>
    </div>
</x-core::layouts.app>
