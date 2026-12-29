<x-core::layouts.app titre="Administration">
    <x-core::titre surtitre="Super administration" titre="La plateforme, sous contrôle" sous="Connexions, comptes, journal : tout ce qui fait tourner Donalde. Activez la double authentification (menu Sécurité) pour mieux protéger cet espace." />

    @foreach($alertes as $alerte)
        <div class="toast t-alerte mb-3 w-full"><x-core::icone nom="alerte" class="text-alerte" /><span>{{ $alerte }}</span></div>
    @endforeach

    <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
        @foreach($indicateurs as $libelle => $valeur)
            <article class="carte p-5"><p class="micro muted">{{ $libelle }}</p><p class="chiffre text-3xl mt-2">{{ $valeur }}</p></article>
        @endforeach
    </div>

    <div class="grid lg:grid-cols-[1fr_380px] gap-6 items-start">
        <div class="flex flex-col gap-6">
            <section class="carte">
                <div class="p-5 border-b border-trait flex items-center justify-between"><div><p class="micro">Connexions</p><h2 class="text-lg mt-1">État des intégrations</h2></div><a href="{{ route('admin.connexions.index') }}" class="btn btn-blanc btn-sm">Gérer</a></div>
                <div class="grid sm:grid-cols-2">
                    @foreach($services as $service)
                        <div class="ligne text-sm">
                            <x-core::icone :nom="$service['icone']" />
                            <span class="flex-1 min-w-0 truncate font-semibold">{{ $service['libelle'] }}</span>
                            @if($service['complet'])<span class="badge b-ok">Branché</span>@elseif($service['partiel'])<span class="badge b-attention">Incomplet</span>@else<span class="badge">Absent</span>@endif
                        </div>
                    @endforeach
                </div>
            </section>
            <section class="carte">
                <div class="p-5 border-b border-trait flex items-center justify-between"><div><p class="micro">Activité</p><h2 class="text-lg mt-1">Dernières actions</h2></div><a href="{{ route('admin.journal.index') }}" class="btn btn-blanc btn-sm">Journal</a></div>
                @foreach($activite as $entree)
                    <div class="ligne text-sm">
                        <span class="flex-1 min-w-0"><span class="block font-semibold">{{ $entree->libelle() }}</span><span class="aide block">{{ $entree->auteur() }} · {{ $entree->created_at->diffForHumans() }}</span></span>
                    </div>
                @endforeach
            </section>
        </div>
        <section class="carte p-5">
            <p class="micro">Système</p>
            <dl class="mt-3 grid grid-cols-2 gap-y-2 text-sm">
                @foreach($systeme as $libelle => $valeur)<dt class="muted">{{ $libelle }}</dt><dd class="text-right font-semibold">{{ $valeur }}</dd>@endforeach
            </dl>
        </section>
    </div>
</x-core::layouts.app>
