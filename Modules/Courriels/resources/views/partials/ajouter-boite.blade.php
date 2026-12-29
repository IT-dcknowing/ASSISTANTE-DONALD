{{-- Ajout d'une boîte par le super administrateur ; $connexions : affiché dans la console des connexions. --}}
@php($prefixe = ($connexions ?? false) ? 'conn-' : '')
<div class="carte p-6 flex flex-col gap-5"
     x-data="{
         fournisseur: 'dck',
         serveur: '',
         serveurSaisi: false,
         port: 993,
         dossier: 'INBOX',
         dossiersEnLigne: [],
         chargementDossiers: false,
         erreurDossiers: '',
         proposer(adresse) {
             const domaine = (adresse.split('@')[1] || '').trim().toLowerCase();
             if (! this.serveurSaisi && domaine) this.serveur = 'mail.' + domaine;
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
                 this.erreurDossiers = 'Erreur réseau lors de la lecture des dossiers.';
             } finally {
                 this.chargementDossiers = false;
             }
         }
     }">
    <div>
        <h2 class="text-lg m-0 mb-1">Préparer une adresse</h2>
        <p class="aide m-0 mb-3">Elle apparaît sur la page Connexions du propriétaire, qui la relie lui-même. Aucun mot de passe n’est nécessaire ici.</p>
        <div class="flex flex-wrap gap-2">
            <button type="button" class="seg" :class="fournisseur === 'dck' && 'actif'" @click="fournisseur = 'dck'">Avec mot de passe (cPanel)</button>
            <button type="button" class="seg" :class="fournisseur === 'google' && 'actif'" @click="fournisseur = 'google'">Google</button>
            <button type="button" class="seg" :class="fournisseur === 'microsoft' && 'actif'" @click="fournisseur = 'microsoft'">Hotmail, Outlook.com</button>
        </div>
    </div>

    @foreach(['google' => ['imap.gmail.com', 'Adresse Google'], 'microsoft' => ['outlook.office365.com', 'Adresse Hotmail ou Outlook.com']] as $type => [$serveur, $etiquette])
        <form x-show="fournisseur === '{{ $type }}'" x-cloak method="POST" action="{{ route('courriels.boites.store') }}" class="flex flex-col gap-4" autocomplete="off">
            @csrf
            @if($prefixe)<input type="hidden" name="_retour" value="connexions">@endif
            <input type="hidden" name="fournisseur" value="{{ $type }}">
            <input type="hidden" name="serveur" value="{{ $serveur }}">
            <input type="hidden" name="port" value="993">
            <x-core::champ nom="identifiant" :libelle="$etiquette" type="email" autocomplete="off" requis />
            <x-core::champ nom="libelle" libelle="Nom affiché" :valeur="$type === 'google' ? 'Mail Google' : 'Mail Microsoft'" requis />
            <button class="btn btn-or w-full"><x-core::icone nom="plus" /> Préparer cette adresse</button>
        </form>
    @endforeach

    <form x-show="fournisseur === 'dck'" x-ref="formDck" method="POST" action="{{ route('courriels.boites.store') }}" class="flex flex-col gap-4" autocomplete="off">
        @csrf
        @if($prefixe)<input type="hidden" name="_retour" value="connexions">@endif
        <input type="hidden" name="fournisseur" value="dck">
        <x-core::champ nom="identifiant" libelle="Adresse e-mail" type="email" autocomplete="off" requis x-on:input="proposer($event.target.value)" />
        <x-core::champ nom="libelle" libelle="Nom affiché" valeur="Mail DCK" requis />

        <div class="grid sm:grid-cols-3 gap-3">
            <div class="sm:col-span-2">
                <label class="micro block mb-1" for="{{ $prefixe }}serveur">Serveur entrant (IMAP)</label>
                <input id="{{ $prefixe }}serveur" name="serveur" x-model="serveur" @input="serveurSaisi = true" required class="saisie" placeholder="Proposé d’après l’adresse">
            </div>
            <div>
                <label class="micro block mb-1" for="{{ $prefixe }}port">Port</label>
                <input id="{{ $prefixe }}port" type="number" name="port" x-model="port" required class="saisie">
            </div>
        </div>
        <p class="aide m-0">Le vrai nom est dans cPanel : Comptes de messagerie, « Connecter des appareils », ligne « Serveur entrant ».</p>

        <x-core::champ nom="mot_de_passe" libelle="Mot de passe (facultatif)" type="password" autocomplete="new-password" aide="Laissez vide : le propriétaire le saisira lui-même." />

        <div>
            <div class="flex items-center justify-between gap-2 mb-1">
                <label class="micro m-0" for="{{ $prefixe }}dossier">Dossier à lire (INBOX par défaut)</label>
                <button type="button" class="btn btn-blanc btn-sm" @click="listerDossiers($refs.formDck)" :disabled="chargementDossiers">
                    <span x-text="chargementDossiers ? 'Lecture en ligne…' : 'Voir les dossiers en ligne'"></span>
                </button>
            </div>
            <input id="{{ $prefixe }}dossier" name="dossier" x-model="dossier" class="saisie" placeholder="INBOX">

            <p x-show="erreurDossiers" x-cloak class="aide erreur mt-1" x-text="erreurDossiers"></p>

            <div x-show="dossiersEnLigne.length > 0" x-cloak class="mt-2 p-3 rounded-xl border border-trait bg-fond flex flex-col gap-2">
                <span class="micro">Dossiers détectés en ligne (<span x-text="dossiersEnLigne.length"></span>), cliquez pour choisir :</span>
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
