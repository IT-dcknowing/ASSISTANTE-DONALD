<x-core::layouts.app titre="Finances">
    <div x-data="{ formulaire: '{{ $errors->any() ? 'mouvement' : '' }}' }">
        <x-core::titre surtitre="Finances · FCFA" titre="Trésorerie" sous="Cabinet et perso restent séparés ; tout passage de l'un à l'autre est tracé.">
            <x-slot:actions>
                <button type="button" class="btn btn-or" @click="formulaire = formulaire === 'mouvement' ? '' : 'mouvement'"><x-core::icone nom="plus" /> Mouvement</button>
                <button type="button" class="btn btn-blanc" @click="formulaire = formulaire === 'transfert' ? '' : 'transfert'"><x-core::icone nom="report" /> Transfert</button>
            </x-slot:actions>
        </x-core::titre>
        @include('finances::partials.onglets')

        <form x-cloak x-show="formulaire === 'mouvement'" x-transition method="POST" action="{{ route('finances.mouvements.store') }}" class="carte p-6 mb-6 grid sm:grid-cols-3 gap-4">
            @csrf
            <x-core::champ nom="compte_id" libelle="Compte" :options="$comptes->pluck('libelle', 'id')->all()" requis />
            <x-core::champ nom="sens" libelle="Sens" :options="['decaissement' => 'Décaissement', 'encaissement' => 'Encaissement']" requis />
            <x-core::champ nom="montant" libelle="Montant (FCFA)" type="number" min="1" requis />
            <x-core::champ nom="date" libelle="Date" type="date" :valeur="now()->toDateString()" requis />
            <x-core::champ nom="poste" libelle="Poste budgétaire" list="postes" />
            <x-core::champ nom="tiers" libelle="Tiers" />
            <x-core::champ nom="nature" libelle="Nature" :options="\Modules\Finances\Enums\Nature::options()" requis />
            <x-core::champ nom="type_financement" libelle="Type de financement" :options="['' => '—', 'apport' => 'Apport de l\'associé', 'emprunt' => 'Emprunt', 'tirage' => 'Tirage sur le cabinet']" />
            <x-core::champ nom="piece" libelle="Pièce justificative" placeholder="N° de reçu, facture…" />
            <datalist id="postes">@foreach(array_unique(array_merge(\Modules\Finances\Enums\Postes::pour('cabinet'), \Modules\Finances\Enums\Postes::pour('perso'))) as $p)<option value="{{ $p }}">@endforeach</datalist>
            <div class="sm:col-span-3 flex justify-end gap-2"><button type="button" class="btn btn-blanc" @click="formulaire = ''">Annuler</button><button class="btn btn-noir"><x-core::icone nom="check" /> Enregistrer</button></div>
        </form>

        <form x-cloak x-show="formulaire === 'transfert'" x-transition method="POST" action="{{ route('finances.transferts.store') }}" class="carte p-6 mb-6 grid sm:grid-cols-4 gap-4 items-end">
            @csrf
            <x-core::champ nom="source_id" libelle="De" :options="$comptes->pluck('libelle', 'id')->all()" requis />
            <x-core::champ nom="destination_id" libelle="Vers" :options="$comptes->pluck('libelle', 'id')->all()" requis />
            <x-core::champ nom="montant" libelle="Montant (FCFA)" type="number" min="1" requis />
            <x-core::champ nom="date" libelle="Date" type="date" :valeur="now()->toDateString()" requis />
            <p class="aide sm:col-span-3">Financement interne (compte 585) : neutre sur la trésorerie totale, hors budget.</p>
            <button class="btn btn-noir"><x-core::icone nom="check" /> Transférer</button>
        </form>

        <div class="flex flex-wrap items-center gap-2 mb-4">
            @foreach(['jour' => 'Jour', 'mois' => 'Mois', 'an' => 'Année'] as $cle => $libelle)
                <a href="{{ request()->fullUrlWithQuery(['vue' => $cle]) }}" class="seg {{ $vue === $cle ? 'actif' : '' }}">{{ $libelle }}</a>
            @endforeach
            <span class="muted text-sm ml-2">{{ $debut->translatedFormat('j M Y') }} → {{ $fin->translatedFormat('j M Y') }}</span>
        </div>

        @if($aValider->isNotEmpty())
            <section class="carte mb-6 border-or">
                <div class="p-5 border-b border-trait flex items-center gap-2"><span class="badge b-or">{{ $aValider->count() }}</span><h2 class="text-lg">Proposés par Donalde, à valider</h2></div>
                @foreach($aValider as $m)
                    <div class="ligne">
                        <span class="flex-1 min-w-0"><b>{{ $m->tiers ?? $m->poste }}</b> <span class="muted text-sm">· {{ $m->compte->libelle }} · {{ $m->poste }} · {{ $m->date->format('d/m') }}</span></span>
                        <span class="chiffre {{ $m->sens->value === 'encaissement' ? 'text-ok' : '' }}">@fcfa($m->montantSigne(), true)</span>
                        <form method="POST" action="{{ route('finances.mouvements.valider', $m) }}">@csrf<button class="btn btn-noir btn-sm"><x-core::icone nom="check" taille="15" /> Valider</button></form>
                        <form method="POST" action="{{ route('finances.mouvements.destroy', $m) }}">@csrf @method('DELETE')<button class="btn btn-texte btn-sm btn-icone" aria-label="Rejeter"><x-core::icone nom="fermer" taille="15" /></button></form>
                    </div>
                @endforeach
            </section>
        @endif

        <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
            @foreach($soldes['comptes'] as $ligne)
                <article class="carte p-5 souleve {{ $ligne['compte']->type === 'banque' ? '' : '' }}">
                    <div class="flex items-center justify-between"><p class="micro">{{ $ligne['compte']->libelle }}</p><span class="pole {{ $ligne['compte']->perimetre === 'cabinet' ? 'pole-cabinet' : 'pole-famille' }}">{{ ucfirst($ligne['compte']->perimetre) }}</span></div>
                    <p class="chiffre text-2xl mt-3 {{ $ligne['cloture'] < $seuil ? 'text-alerte' : '' }}">@fcfa($ligne['cloture'])</p>
                    <dl class="mt-3 text-xs grid grid-cols-2 gap-y-1">
                        <dt class="muted">Ouverture</dt><dd class="text-right chiffre">@fcfa($ligne['ouverture'])</dd>
                        <dt class="muted">Encaissements</dt><dd class="text-right chiffre text-ok">@fcfa($ligne['encaissements'])</dd>
                        <dt class="muted">Décaissements</dt><dd class="text-right chiffre">@fcfa(-$ligne['decaissements'])</dd>
                    </dl>
                    <a href="{{ route('finances.comptes.coordonnees', $ligne['compte']) }}" class="mt-3 flex items-center gap-2 text-xs font-bold text-black no-underline" title="Coordonnées chiffrées — confirmation requise">
                        <x-core::icone nom="cadenas" taille="14" /> {{ $ligne['compte']->numeroMasque() ?? 'Ajouter les coordonnées' }}
                    </a>
                    @if($ligne['cloture'] < $seuil)<p class="aide erreur mt-2">Sous le seuil d'alerte : financement interne d'abord, externe ensuite.</p>@endif
                </article>
            @endforeach
        </div>

        <div class="grid md:grid-cols-3 gap-4 mb-8">
            @foreach($soldes['totaux'] as $perimetre => $total)
                <div class="carte p-5 {{ $perimetre === 'cabinet' ? 'carte-noire' : '' }}">
                    <p class="micro {{ $perimetre === 'cabinet' ? 'text-or' : '' }}">Total {{ $perimetre }}</p>
                    <p class="chiffre text-3xl mt-2">@fcfa($total['cloture'])</p>
                    <p class="text-xs mt-1 opacity-75">Variation : @fcfa($total['encaissements'] - $total['decaissements'], true)</p>
                </div>
            @endforeach
            @php($ratio = $plafond > 0 ? min(100, (int) round($tirages / $plafond * 100)) : 0)
            <div class="carte p-5">
                <p class="micro">Tirages perso sur le cabinet · {{ now()->year }}</p>
                <p class="chiffre text-xl mt-2">@fcfa($tirages) <span class="muted text-sm font-normal">/ @fcfa($plafond)</span></p>
                <div class="barre or mt-3"><i style="width: {{ $ratio }}%"></i></div>
                @if($ratio >= 80)<p class="aide erreur mt-2">Plafond bientôt atteint.</p>@endif
            </div>
        </div>

        <section class="carte overflow-x-auto">
            <div class="p-5 border-b border-trait"><p class="micro">Journal</p><h2 class="text-lg mt-1">Mouvements de la période</h2></div>
            @if($mouvements->isEmpty())
                <x-core::vide icone="finances" texte="Aucun mouvement. Dites à Donalde : « J'ai payé 25 000 de carburant en caisse »." />
            @else
                <table class="tableau">
                    <thead><tr><th>Date</th><th>Compte</th><th>Tiers / poste</th><th>Nature</th><th class="text-right">Montant</th><th></th></tr></thead>
                    <tbody>
                    @foreach($mouvements as $m)
                        <tr>
                            <td class="chiffre">{{ $m->date->format('d/m') }}</td>
                            <td>{{ $m->compte->libelle }}</td>
                            <td><b>{{ $m->tiers ?? '—' }}</b><br><span class="aide">{{ $m->poste }}</span></td>
                            <td><span class="badge {{ $m->nature->value === 'operation' ? '' : 'b-or' }}">{{ $m->nature->libelle() }}</span></td>
                            <td class="text-right chiffre {{ $m->sens->value === 'encaissement' ? 'text-ok' : '' }}">@fcfa($m->montantSigne(), true)</td>
                            <td><form method="POST" action="{{ route('finances.mouvements.destroy', $m) }}" data-confirmer="Retirer ce mouvement ?">@csrf @method('DELETE')<button class="btn btn-texte btn-sm btn-icone" aria-label="Retirer"><x-core::icone nom="poubelle" taille="15" /></button></form></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
</x-core::layouts.app>
