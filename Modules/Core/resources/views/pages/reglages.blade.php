<x-core::layouts.app titre="Réglages">
    <x-core::titre surtitre="Réglages" titre="Vos rendez-vous avec Donalde" sous="Heures des rituels (fuseau Africa/Abidjan) et seuils financiers. Les changements prennent effet au prochain passage du planificateur." />
    <div class="grid lg:grid-cols-[1fr_380px] gap-6 items-start">
        <div class="min-w-0">
        <form method="POST" action="{{ route('core.reglages.update') }}" class="carte p-6 grid sm:grid-cols-2 gap-4">
            @csrf @method('PUT')
            @foreach($reglages as $cle => $reglage)
                <x-core::champ :nom="str_replace('.', '__', $cle)" :libelle="$reglage['libelle']" :type="$reglage['type']" :valeur="$reglage['valeur']" requis />
            @endforeach
            <div class="sm:col-span-2 flex flex-wrap items-center justify-between gap-3">@can('suivre')<a href="{{ route('core.alertes') }}" class="btn btn-blanc"><x-core::icone nom="cloche" /> Alertes sur mes appareils</a>@endcan <button class="btn btn-noir"><x-core::icone nom="check" /> Enregistrer</button></div>
        </form>
        @can('suivre')
            @foreach($panneaux as $panneau)@include($panneau['vue'], $panneau['donnees'])@endforeach
        @endcan
        </div>
        <section class="carte">
            <div class="p-5 border-b border-trait"><p class="micro">Journal d'audit</p><h2 class="text-lg mt-1">Dernières actions</h2></div>
            @forelse($journal as $entree)
                <div class="ligne text-sm">
                    <span class="flex-1 min-w-0"><span class="block font-semibold">{{ $entree->libelle() }}</span><span class="aide block">{{ $entree->auteur() }} · {{ $entree->created_at->diffForHumans() }}</span></span>
                </div>
            @empty
                <x-core::vide icone="rapports" texte="Rien pour l'instant." />
            @endforelse
        </section>
    </div>
</x-core::layouts.app>
