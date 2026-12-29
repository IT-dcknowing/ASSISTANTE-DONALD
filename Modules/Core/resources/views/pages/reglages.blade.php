<x-core::layouts.app titre="Réglages">
    <x-core::titre surtitre="Réglages" titre="Vos rendez-vous avec Donalde" sous="Choisissez l’heure de chaque rendez-vous automatique, ou coupez-le. Vous pouvez aussi le dire à Donalde : « mets le briefing à 4 h du matin »." />
    <div class="grid lg:grid-cols-[1fr_360px] gap-6 items-start">
        <div class="min-w-0">
        <form method="POST" action="{{ route('core.reglages.update') }}" class="grid gap-6">
            @csrf @method('PUT')
            <section class="carte overflow-hidden" aria-label="Rendez-vous automatiques">
                @foreach($rendezVous as $rdv => $fiche)
                    @php($champs = collect($reglages)->filter(fn ($r) => ($r['rdv'] ?? null) === $rdv))
                    @php($cleActif = $champs->search(fn ($r) => $r['type'] === 'bool'))
                    @php($nomActif = str_replace('.', '__', $cleActif))
                    @php($actif = filter_var(old($nomActif, $champs[$cleActif]['valeur']), FILTER_VALIDATE_BOOL))
                    <div class="reglage-rdv" id="rdv-{{ $rdv }}" x-data="{ actif: @js($actif) }">
                        <span class="reglage-rdv-icone" :class="actif || 'opacity-40'"><x-core::icone :nom="$fiche['icone']" /></span>
                        <div class="flex-1 min-w-0">
                            <p class="font-bold leading-snug">{{ $fiche['titre'] }}</p>
                            <p class="aide">{{ $fiche['aide'] }}</p>
                            <div class="flex flex-wrap gap-3 mt-3" x-show="actif">
                                @foreach($champs->except($cleActif) as $cle => $reglage)
                                    <div class="w-[136px]"><x-core::champ :nom="str_replace('.', '__', $cle)" :libelle="$reglage['champ']" :type="$reglage['type']" :options="$reglage['type'] === 'jour' ? \Modules\Core\Http\Controllers\ReglagesController::JOURS : null" :valeur="$reglage['valeur']" :aria-label="$reglage['libelle']" /></div>
                                @endforeach
                            </div>
                            <p class="aide mt-2" x-cloak x-show="! actif">Coupé.</p>
                        </div>
                        <input type="hidden" name="{{ $nomActif }}" value="0">
                        <label class="bascule"><input type="checkbox" name="{{ $nomActif }}" value="1" x-model="actif" @checked($actif) aria-label="{{ $fiche['titre'] }}, activé"><span></span></label>
                    </div>
                @endforeach
            </section>
            <section class="carte p-6 grid sm:grid-cols-2 gap-4" aria-label="Alertes et seuils">
                <h2 class="text-lg sm:col-span-2">Alertes et seuils</h2>
                @foreach($reglages as $cle => $reglage)
                    @continue(isset($reglage['rdv']))
                    <x-core::champ :nom="str_replace('.', '__', $cle)" :libelle="$reglage['libelle']" :type="$reglage['type']" :valeur="$reglage['valeur']" requis />
                @endforeach
            </section>
            <div class="flex flex-wrap items-center justify-between gap-3">@can('suivre')<a href="{{ route('core.alertes') }}" class="btn btn-blanc"><x-core::icone nom="cloche" /> Alertes sur mes appareils</a>@endcan <button class="btn btn-noir"><x-core::icone nom="check" /> Enregistrer</button></div>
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
