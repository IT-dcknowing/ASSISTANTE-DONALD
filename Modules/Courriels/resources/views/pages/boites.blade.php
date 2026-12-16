<x-core::layouts.app titre="Boîtes mail">
    <div class="mb-4">
        <a href="{{ route('courriels.index') }}" class="btn btn-blanc btn-sm">← Retour aux courriels</a>
    </div>

    <x-core::titre surtitre="Courriels" titre="Configurer vos boîtes mail" sous="Ajoutez jusqu’à 4 boîtes (Mail DCK ou Mail Google). Choisissez le type à gauche ; toutes vos configurations sont rassemblées à droite." />

    <div class="grid lg:grid-cols-2 gap-6 items-start">
        {{-- Configuration d'une boîte : choix Mail DCK / Mail Google --}}
        <div class="carte p-6 flex flex-col gap-5"
             x-data="{
                 fournisseur: 'dck',
                 libelle: 'Mail DCK',
                 serveur: 'mail.dc-knowing.com',
                 port: 993,
                 choisir(type) {
                     this.fournisseur = type;
                     if (type === 'dck') {
                         this.libelle = 'Mail DCK';
                         this.serveur = 'mail.dc-knowing.com';
                         this.port = 993;
                     } else {
                         this.libelle = 'Mail Google';
                         this.serveur = 'imap.gmail.com';
                         this.port = 993;
                     }
                 }
             }">
            <div>
                <h2 class="text-lg m-0 mb-2">Ajouter une boîte ({{ $boites->count() }}/{{ \Modules\Courriels\Models\BoiteMailConfig::LIMITE }})</h2>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="seg" :class="fournisseur === 'dck' && 'actif'" @click="choisir('dck')">Mail DCK</button>
                    <button type="button" class="seg" :class="fournisseur === 'google' && 'actif'" @click="choisir('google')">Mail Google</button>
                </div>
            </div>

            @if($limiteAtteinte)
                <p class="aide m-0">Vous avez atteint la limite de {{ \Modules\Courriels\Models\BoiteMailConfig::LIMITE }} boîtes. Supprimez-en une à droite pour en ajouter une nouvelle.</p>
            @else
                <form method="POST" action="{{ route('courriels.boites.store') }}" class="flex flex-col gap-4" autocomplete="off">
                    @csrf
                    <input type="hidden" name="fournisseur" x-model="fournisseur">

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
                    <x-core::champ nom="mot_de_passe" libelle="Mot de passe (ou mot de passe d’application Google)" type="password" autocomplete="new-password" readonly data-sans-autofill requis />
                    <x-core::champ nom="dossier" libelle="Dossier à lire" valeur="INBOX" />

                    <button class="btn btn-or w-full"><x-core::icone nom="plus" /> Enregistrer cette boîte</button>
                </form>
            @endif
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
                <div class="p-4 rounded-xl border border-trait flex flex-wrap items-center justify-between gap-3">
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
            @empty
                <p class="aide m-0">Aucune boîte enregistrée ici pour le moment. Choisissez <strong>Mail DCK</strong> ou <strong>Mail Google</strong> à gauche.</p>
            @endforelse
        </div>
    </div>
</x-core::layouts.app>
