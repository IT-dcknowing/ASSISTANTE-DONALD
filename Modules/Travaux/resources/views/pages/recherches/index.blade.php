<x-core::layouts.app titre="Veille">
    <x-core::titre surtitre="Veille" titre="Chercher sur internet"
                   sous="Notes de la DGI, CGA, concurrence : chaque élément garde sa date, sa source et ce qui n’est pas vérifié." />

    @if($refus)
        <div class="carte p-5 mb-6 t-alerte flex gap-3 items-start">
            <x-core::icone nom="alerte" />
            <p class="text-sm">{{ $refus }}</p>
        </div>
    @endif

    @can('suivre')
        <form method="POST" action="{{ route('travaux.recherches.store') }}" class="carte p-6 mb-6">
            @csrf
            <div class="grid md:grid-cols-[2fr_1fr] gap-4">
                <x-core::champ nom="question" libelle="Que faut-il chercher ?" requis maxlength="1000" placeholder="ex. Les nouvelles notes de service de la DGI sur la facture électronique" />
                <x-core::champ nom="type" libelle="Domaine" :options="$types" />
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3 mt-5">
                <p class="aide max-w-xl">Dépense estimée ce mois-ci : {{ $depense }} sur {{ $plafond }}. Les plafonds se changent dans les Réglages.</p>
                <button class="btn btn-noir" @disabled($refus)><x-core::icone nom="recherche" /> Chercher</button>
            </div>
        </form>
    @endcan

    @if($regulieres->isNotEmpty())
        <h2 class="micro mb-3">Recherches programmées</h2>
        <div class="carte mb-6">
            @foreach($regulieres as $reguliere)
                <div class="ligne flex-wrap">
                    <div class="flex-1 min-w-0 max-sm:basis-full">
                        <b class="block [overflow-wrap:anywhere]">{{ $reguliere->question }}</b>
                        <span class="aide block">{{ ucfirst($reguliere->rythme()) }}@if($reguliere->actif && $reguliere->prochaine_le) · prochaine le {{ $reguliere->prochaine_le->format('d/m à H\hi') }}@endif</span>
                    </div>
                    <span class="badge {{ $reguliere->actif ? 'b-ok' : 'b-contour' }}">{{ $reguliere->actif ? 'Active' : 'Arrêtée' }}</span>
                    <form method="POST" action="{{ route('travaux.recherches.basculer', $reguliere) }}">
                        @csrf
                        <button class="btn btn-blanc btn-sm">{{ $reguliere->actif ? 'Arrêter' : 'Reprendre' }}</button>
                    </form>
                </div>
            @endforeach
        </div>
    @endif

    <h2 class="micro mb-3">Dernières recherches</h2>
    <div class="carte">
        @forelse($recherches as $recherche)
            <a href="{{ route('travaux.recherches.show', $recherche) }}" class="ligne no-underline text-black hover:bg-or-pale">
                <span class="aide w-24 flex-none">{{ $recherche->created_at->format('d/m/Y') }}<br>{{ $recherche->created_at->format('H\hi') }}</span>
                <div class="flex-1 min-w-0">
                    <b class="block truncate">{{ $recherche->question }}</b>
                    <span class="aide truncate block">{{ $recherche->type->libelle() }} · {{ count($recherche->fiches ?? []) }} élément(s) · {{ $recherche->coutAffiche() }}</span>
                </div>
                <span class="badge {{ $recherche->statut->badge() }}">{{ $recherche->statut->libelle() }}</span>
            </a>
        @empty
            <x-core::vide icone="recherche" texte="Rien encore. Écrivez une recherche ici, ou dites à Donalde « cherche les nouvelles notes de la DGI »." />
        @endforelse
    </div>
    <div class="mt-4">{{ $recherches->links() }}</div>
</x-core::layouts.app>
