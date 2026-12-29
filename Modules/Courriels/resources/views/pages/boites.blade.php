<x-core::layouts.app titre="Boîtes mail">
    <div class="mb-4">
        <a href="{{ route('courriels.index') }}" class="btn btn-blanc btn-sm">← Retour aux courriels</a>
    </div>

    <x-core::titre surtitre="Courriels" titre="Boîtes mail" sous="Préparez les adresses ici ; le propriétaire les connecte depuis sa page Connexions." />

    <div class="grid lg:grid-cols-2 gap-6 items-start">
        @include('courriels::partials.ajouter-boite')

        {{-- Section récapitulative : toutes les configurations faites rassemblées --}}
        <div class="carte p-6 flex flex-col gap-4">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-lg m-0">Boîtes configurées</h2>
                @if($boites->where('actif', true)->isNotEmpty() && Gate::allows('lire-courriels'))
                    <form method="POST" action="{{ route('courriels.relever') }}">@csrf<button class="btn btn-noir btn-sm"><x-core::icone nom="report" taille="15" /> Tout relever</button></form>
                @endif
            </div>

            @forelse($boites as $boite)
                <div class="p-4 rounded-xl border border-trait flex flex-col gap-2"
                     x-data="{
                         dossiers: [],
                         ouvert: false,
                         chargement: false,
                         erreur: '',
                         async voirDossiers() {
                             if (this.ouvert && this.dossiers.length > 0) { this.ouvert = false; return; }
                             this.chargement = true;
                             this.erreur = '';
                             this.ouvert = true;
                             try {
                                 const r = await fetch(@js(route('courriels.boites.dossiers')), {
                                     method: 'POST',
                                     headers: {
                                         'Content-Type': 'application/json',
                                         'Accept': 'application/json',
                                         'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
                                     },
                                     body: JSON.stringify({ boite_id: {{ $boite->id }} })
                                 });
                                 const data = await r.json();
                                 if (! r.ok || ! data.ok) {
                                     this.erreur = data.erreur || 'Impossible de lire les dossiers.';
                                 } else {
                                     this.dossiers = data.dossiers || [];
                                 }
                             } catch (e) {
                                 this.erreur = 'Erreur réseau.';
                             } finally {
                                 this.chargement = false;
                             }
                         }
                     }">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2 mb-1">
                                <span class="badge b-noir">{{ \Modules\Courriels\Support\Fournisseur::libelle($boite->fournisseur) }}</span>
                                <span class="font-bold text-sm truncate">{{ $boite->libelle }}</span>
                                <span class="badge {{ $boite->etat()->badge() }}">{{ $boite->etat()->libelle() }}</span>
                            </div>
                            <p class="aide m-0 break-all">{{ $boite->identifiant }} · {{ $boite->serveur }}:{{ $boite->port }} ({{ $boite->dossier }})</p>
                            <p class="aide m-0">{{ $boite->etatEnClair() }}</p>
                        </div>
                        <div class="flex items-center gap-1">
                            @if($boite->aUnAcces())
                                <button type="button" class="btn btn-blanc btn-sm" @click="voirDossiers()" :disabled="chargement">
                                    <span x-text="chargement ? '…' : 'Dossiers'"></span>
                                </button>
                                <form method="POST" action="{{ route('courriels.boites.basculer', $boite) }}">
                                    @csrf
                                    <button class="btn btn-blanc btn-sm">{{ $boite->actif ? 'Pause' : 'Activer' }}</button>
                                </form>
                            @endif
                            <a href="{{ route('courriels.boites.effacer', $boite) }}" class="btn btn-texte btn-sm btn-icone" aria-label="Supprimer {{ $boite->libelle }}" data-sans-prechargement><x-core::icone nom="poubelle" taille="15" /></a>
                        </div>
                    </div>

                    @include('courriels::partials.attente-boite')

                    <div x-show="ouvert" x-cloak class="pt-2 border-t border-trait text-xs">
                        <p x-show="erreur" class="text-red-600 m-0" x-text="erreur"></p>
                        <div x-show="dossiers.length > 0" class="flex flex-wrap gap-1">
                            <template x-for="d in dossiers" :key="d">
                                <span class="badge {{ 'b-neutre' }}" x-text="d"></span>
                            </template>
                        </div>
                    </div>
                </div>
            @empty
                <p class="aide m-0">Aucune boîte enregistrée ici pour le moment. Choisissez <strong>Mail DCK / Autre IMAP</strong> ou <strong>Mail Google</strong> à gauche.</p>
            @endforelse
        </div>
    </div>
</x-core::layouts.app>
