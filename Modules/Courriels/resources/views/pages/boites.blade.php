<x-core::layouts.app titre="Boîtes mail">
    <div class="mb-4">
        <a href="{{ route('courriels.index') }}" class="btn btn-blanc btn-sm">← Retour aux courriels</a>
    </div>

    <x-core::titre surtitre="Courriels" titre="Configurer vos boîtes mail" sous="Ajoutez autant de boîtes que nécessaire : connexion Google en 1 clic ou configuration IMAP pour Mail DCK et autres serveurs." />

    <div class="grid lg:grid-cols-2 gap-6 items-start">
        {{-- Configuration d'une boîte : Mail DCK / Mail Google --}}
        <div class="carte p-6 flex flex-col gap-5"
             x-data="{
                 fournisseur: 'dck',
                 libelle: 'Mail DCK',
                 serveur: 'mail.dc-knowing.com',
                 port: 993,
                 dossier: 'INBOX',
                 dossiersEnLigne: [],
                 chargementDossiers: false,
                 erreurDossiers: '',
                 choisir(type) {
                     this.fournisseur = type;
                     this.dossiersEnLigne = [];
                     this.erreurDossiers = '';
                     if (type === 'dck') {
                         this.libelle = 'Mail DCK';
                         this.serveur = 'mail.dc-knowing.com';
                         this.port = 993;
                     } else {
                         this.libelle = 'Mail Google';
                         this.serveur = 'imap.gmail.com';
                         this.port = 993;
                     }
                 },
                 async listerDossiers(formEl) {
                     this.chargementDossiers = true;
                     this.erreurDossiers = '';
                     this.dossiersEnLigne = [];
                     try {
                         const fd = new FormData(formEl);
                         const r = await fetch(@js(route('courriels.boites.dossiers')), {
                             method: 'POST',
                             headers: {
                                 'Content-Type': 'application/json',
                                 'Accept': 'application/json',
                                 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
                             },
                             body: JSON.stringify({
                                 serveur: this.serveur,
                                 port: this.port,
                                 identifiant: fd.get('identifiant') || '',
                                 mot_de_passe: fd.get('mot_de_passe') || ''
                             })
                         });
                         const data = await r.json();
                         if (! r.ok || ! data.ok) {
                             this.erreurDossiers = data.erreur || data.message || 'Impossible de lister les dossiers en ligne.';
                         } else {
                             this.dossiersEnLigne = data.dossiers || [];
                         }
                     } catch (e) {
                         this.erreurDossiers = 'Erreur réseau lors de la lecture des dossiers IMAP.';
                     } finally {
                         this.chargementDossiers = false;
                     }
                 }
             }">
            <div>
                <h2 class="text-lg m-0 mb-2">Ajouter une boîte ({{ $boites->count() }} configurée{{ $boites->count() > 1 ? 's' : '' }})</h2>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="seg" :class="fournisseur === 'dck' && 'actif'" @click="choisir('dck')">Mail DCK / Autre IMAP</button>
                    <button type="button" class="seg" :class="fournisseur === 'google' && 'actif'" @click="choisir('google')">Mail Google (Gmail)</button>
                </div>
            </div>

            {{-- Mode Google 1 clic --}}
            <div x-show="fournisseur === 'google'" x-cloak class="flex flex-col gap-4">
                <p class="aide m-0">Connectez n’importe quel compte Google (@gmail.com ou Google Workspace) en un clic, sans mot de passe d’application.</p>
                <a href="{{ route('google.oauth.rediriger', 'mail') }}" class="btn btn-or w-full">
                    <x-core::icone nom="courriel" /> Connecter avec Google (1 clic)
                </a>

                <details class="border-t border-trait pt-3">
                    <summary class="cursor-pointer text-sm font-medium text-gris">Ou configurer manuellement par mot de passe d’application</summary>
                    <form method="POST" action="{{ route('courriels.boites.store') }}" class="flex flex-col gap-4 mt-4" autocomplete="off">
                        @csrf
                        <input type="hidden" name="fournisseur" value="google">
                        <x-core::champ nom="libelle" libelle="Nom de la boîte" valeur="Mail Google" requis />
                        <input type="hidden" name="serveur" value="imap.gmail.com">
                        <input type="hidden" name="port" value="993">
                        <x-core::champ nom="identifiant" libelle="Adresse Gmail" type="email" autocomplete="new-password" readonly data-sans-autofill requis />
                        <x-core::champ nom="mot_de_passe" libelle="Mot de passe d’application Google" type="password" autocomplete="new-password" readonly data-sans-autofill requis />
                        <x-core::champ nom="dossier" libelle="Dossier à lire" valeur="INBOX" />
                        <button class="btn btn-noir w-full"><x-core::icone nom="plus" /> Enregistrer manuellement</button>
                    </form>
                </details>
            </div>

            {{-- Mode DCK / autre IMAP --}}
            <form x-show="fournisseur === 'dck'" x-ref="formDck" method="POST" action="{{ route('courriels.boites.store') }}" class="flex flex-col gap-4" autocomplete="off">
                @csrf
                <input type="hidden" name="fournisseur" value="dck">

                <div>
                    <label class="micro block mb-1" for="libelle">Nom de la boîte</label>
                    <input id="libelle" name="libelle" x-model="libelle" required class="saisie">
                </div>

                <div class="grid sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2">
                        <label class="micro block mb-1" for="serveur">Serveur IMAP</label>
                        <input id="serveur" name="serveur" x-model="serveur" required class="saisie">
                    </div>
                    <div>
                        <label class="micro block mb-1" for="port">Port</label>
                        <input id="port" type="number" name="port" x-model="port" required class="saisie">
                    </div>
                </div>

                <x-core::champ nom="identifiant" libelle="Adresse e-mail" type="email" autocomplete="new-password" readonly data-sans-autofill requis />
                <x-core::champ nom="mot_de_passe" libelle="Mot de passe" type="password" autocomplete="new-password" readonly data-sans-autofill requis />

                <div>
                    <div class="flex items-center justify-between gap-2 mb-1">
                        <label class="micro m-0" for="dossier">Dossier à lire (INBOX par défaut)</label>
                        <button type="button" class="btn btn-blanc btn-sm" @click="listerDossiers($refs.formDck)" :disabled="chargementDossiers">
                            <span x-text="chargementDossiers ? 'Lecture en ligne…' : 'Voir les dossiers en ligne'"></span>
                        </button>
                    </div>
                    <input id="dossier" name="dossier" x-model="dossier" class="saisie" placeholder="INBOX">

                    <p x-show="erreurDossiers" x-cloak class="aide text-red-600 mt-1" x-text="erreurDossiers"></p>

                    <div x-show="dossiersEnLigne.length > 0" x-cloak class="mt-2 p-3 rounded-xl border border-trait bg-fond flex flex-col gap-2">
                        <span class="micro">Dossiers détectés en ligne (<span x-text="dossiersEnLigne.length"></span>) — cliquez pour choisir :</span>
                        <div class="flex flex-wrap gap-1.5">
                            <template x-for="d in dossiersEnLigne" :key="d">
                                <button type="button" class="seg !min-h-[28px] text-xs" :class="dossier === d && 'actif'" @click="dossier = d" x-text="d"></button>
                            </template>
                        </div>
                    </div>
                </div>

                <button class="btn btn-or w-full"><x-core::icone nom="plus" /> Enregistrer cette boîte</button>
            </form>
        </div>

        {{-- Section récapitulative : toutes les configurations faites rassemblées --}}
        <div class="carte p-6 flex flex-col gap-4">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-lg m-0">Boîtes configurées</h2>
                @if($boites->where('actif', true)->isNotEmpty())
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
                                <span class="badge {{ $boite->fournisseur === 'dck' ? 'b-noir' : 'b-or' }}">{{ $boite->fournisseur === 'dck' ? 'DCK' : 'Google' }}</span>
                                <span class="font-bold text-sm truncate">{{ $boite->libelle }}</span>
                                <span class="badge {{ $boite->actif ? 'b-ok' : 'b-neutre' }}">{{ $boite->actif ? 'Active' : 'En pause' }}</span>
                            </div>
                            <p class="aide m-0 truncate">{{ $boite->identifiant }} · {{ $boite->serveur }}:{{ $boite->port }} ({{ $boite->dossier }})</p>
                            @if($boite->derniere_releve_at)
                                <p class="aide m-0">Dernier relevé : {{ $boite->derniere_releve_at->diffForHumans() }}</p>
                            @endif
                        </div>
                        <div class="flex items-center gap-1">
                            <button type="button" class="btn btn-blanc btn-sm" @click="voirDossiers()" :disabled="chargement">
                                <span x-text="chargement ? '…' : 'Dossiers'"></span>
                            </button>
                            <form method="POST" action="{{ route('courriels.boites.basculer', $boite) }}">
                                @csrf
                                <button class="btn btn-blanc btn-sm">{{ $boite->actif ? 'Pause' : 'Activer' }}</button>
                            </form>
                            <form method="POST" action="{{ route('courriels.boites.destroy', $boite) }}" data-confirmer="Supprimer la boîte « {{ $boite->libelle }} » ?">
                                @csrf @method('DELETE')
                                <button class="btn btn-texte btn-sm btn-icone" aria-label="Supprimer {{ $boite->libelle }}"><x-core::icone nom="poubelle" taille="15" /></button>
                            </form>
                        </div>
                    </div>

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
