<x-core::layouts.app titre="Connexions">
    <x-core::titre surtitre="Super administration" titre="Connexions et clés" sous="Les valeurs saisies ici sont chiffrées (AES-256) et priment sur le fichier .env. Cliquez sur une section pour afficher ses réglages." />

    @php
        $sections = [
            'ia' => ['libelle' => '1. IA (Claude)', 'icone' => 'donalde', 'cles' => ['claude', 'agent']],
            'voix' => ['libelle' => '2. Voix (ElevenLabs)', 'icone' => 'son', 'cles' => ['voix']],
            'google' => ['libelle' => '3. Google (Agenda & Drive)', 'icone' => 'dossier', 'cles' => ['google', 'drive']],
            'mail' => ['libelle' => '4. E-mails (SMTP & IMAP)', 'icone' => 'courriel', 'cles' => ['mail', 'boite_mail']],
            'whatsapp' => ['libelle' => '5. WhatsApp & SMS', 'icone' => 'telephone', 'cles' => ['whatsapp', 'sms_infobip', 'fcm']],
            'flow' => ['libelle' => '6. Suite Flow', 'icone' => 'applications', 'cles' => ['contaflow', 'cellflow', 'taskflow', 'legalflow', 'rhflow', 'gpflow']],
        ];
        $nomsSousOnglets = [
            'google' => 'Google Agenda',
            'drive' => 'Google Drive',
            'mail' => 'E-mail (SMTP)',
            'boite_mail' => 'Boîte mail (IMAP · .env)',
            'whatsapp' => 'WhatsApp (Meta)',
            'sms_infobip' => 'SMS (Infobip)',
            'fcm' => 'Notifications Mobile (FCM)',
            'contaflow' => 'COMPTAFLOW',
            'cellflow' => 'SELFLOW',
            'taskflow' => 'TASKFLOW',
            'legalflow' => 'LEGALFLOW',
            'rhflow' => 'RH-FLOW',
            'gpflow' => 'GP-FLOW',
        ];
        $sectionInitiale = request('section');
        if (! is_string($sectionInitiale) || ! array_key_exists($sectionInitiale, $sections)) {
            $sectionInitiale = 'ia';
        }
        $sousInitial = request('sous');
        $sousDefauts = [
            'google' => 'google',
            'mail' => 'mail',
            'whatsapp' => 'whatsapp',
            'flow' => 'contaflow',
        ];
        if (is_string($sousInitial) && $sousInitial !== '' && isset($sousDefauts[$sectionInitiale])) {
            $sousDefauts[$sectionInitiale] = $sousInitial;
        }
    @endphp

    <div class="flex flex-col gap-6"
         x-data="{
             section: @js($sectionInitiale),
             sous: @js($sousDefauts)
         }">
        {{-- Barre des sections principales --}}
        <div class="carte p-3 flex flex-wrap gap-2">
            @foreach($sections as $idSection => $meta)
                <button type="button"
                        class="seg"
                        :class="section === '{{ $idSection }}' && 'actif'"
                        @click="section = '{{ $idSection }}'">
                    <x-core::icone :nom="$meta['icone']" taille="15" />
                    <span>{{ $meta['libelle'] }}</span>
                </button>
            @endforeach
        </div>

        {{-- Contenu de chaque section --}}
        @foreach($sections as $idSection => $meta)
            <div x-show="section === '{{ $idSection }}'" x-cloak class="flex flex-col gap-4">
                {{-- Sous-onglets cliquables pour Google, E-mails, WhatsApp/SMS, Suite Flow --}}
                @if(in_array($idSection, ['google', 'mail', 'whatsapp', 'flow'], true))
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex flex-wrap gap-2">
                            @foreach($meta['cles'] as $cleSous)
                                @if(isset($services[$cleSous]))
                                    <button type="button"
                                            class="seg !min-h-[34px] text-sm"
                                            :class="sous['{{ $idSection }}'] === '{{ $cleSous }}' && 'actif'"
                                            @click="sous['{{ $idSection }}'] = '{{ $cleSous }}'">
                                        {{ $nomsSousOnglets[$cleSous] ?? $services[$cleSous]['libelle'] }}
                                    </button>
                                @endif
                            @endforeach

                            @if($idSection === 'mail')
                                <button type="button"
                                        class="seg !min-h-[34px] text-sm"
                                        :class="sous.mail === 'boites' && 'actif'"
                                        @click="sous.mail = 'boites'">
                                    Boîtes mail (DCK / Google)
                                </button>
                            @endif
                        </div>

                        @if($idSection === 'google')
                            <div class="flex flex-wrap gap-2">
                                <a href="{{ route('google.oauth.rediriger', 'agenda') }}" class="btn btn-noir btn-sm">
                                    <x-core::icone nom="agenda" taille="15" /> Connecter un Google Agenda en 1 clic
                                </a>
                                @if(Route::has('admin.drives.index'))
                                    <a href="{{ route('admin.drives.index') }}" class="btn btn-or btn-sm">
                                        <x-core::icone nom="dossier" taille="15" /> Ouvrir Google Drives (connexion 1 clic) →
                                    </a>
                                @endif
                            </div>
                        @endif
                    </div>
                @endif

                <div class="{{ $idSection === 'ia' ? 'grid xl:grid-cols-2 gap-6 items-start' : 'max-w-3xl' }}">
                    @foreach($meta['cles'] as $cle)
                        @if(isset($services[$cle]))
                            @php $service = $services[$cle]; @endphp
                            <form method="POST"
                                  action="{{ route('admin.connexions.update', $cle) }}"
                                  class="carte p-6 flex flex-col gap-4"
                                  autocomplete="off"
                                  x-show="{{ in_array($idSection, ['google', 'mail', 'whatsapp', 'flow'], true) ? "sous['{$idSection}'] === '{$cle}'" : 'true' }}">
                                @csrf @method('PUT')
                                <input type="hidden" name="_section" value="{{ $idSection }}">
                                <input type="hidden" name="_sous" value="{{ $cle }}">

                                <div class="flex items-start gap-3">
                                    <span class="avatar-carre"><x-core::icone :nom="$service['icone']" /></span>
                                    <div class="min-w-0">
                                        <h2 class="text-lg">{{ $service['libelle'] }}</h2>
                                        <p class="aide">{{ $service['description'] }}</p>
                                    </div>
                                </div>

                                @foreach($service['champs'] as $cleChamp => $champ)
                                    @php
                                        $valeurChamp = $champ['valeur'];
                                        if (isset($champ['options']) && is_numeric($valeurChamp)) {
                                            $valeurChamp = number_format((float) $valeurChamp, 2, '.', '');
                                        }
                                    @endphp
                                    <div>
                                        <x-core::champ
                                            :nom="$champ['nom']"
                                            :libelle="$champ['libelle']"
                                            :type="$champ['secret'] ? 'password' : 'text'"
                                            :valeur="$valeurChamp"
                                            :options="$champ['options'] ?? null"
                                            :placeholder="$champ['secret'] && $champ['source'] ? '•••••••• (configuré)' : ''"
                                            :reveler-url="$champ['secret'] && $champ['source'] ? route('admin.connexions.reveler') : null"
                                            :reveler-cle="$cleChamp"
                                            autocomplete="new-password"
                                            readonly
                                            data-sans-autofill />
                                        <div class="flex items-center justify-between mt-1 text-xs">
                                            <span class="muted">
                                                @switch($champ['source'])
                                                    @case('base') <x-core::icone nom="cadenas" taille="12" /> Enregistré ici (chiffré) @break
                                                    @case('env') Défini dans le fichier .env du serveur @break
                                                    @default Non renseigné
                                                @endswitch
                                            </span>
                                            @if($champ['source'] === 'base')
                                                <label class="flex items-center gap-1"><input type="checkbox" name="effacer[]" value="{{ $champ['nom'] }}" class="accent-black"> Effacer</label>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach

                                <div class="flex items-center justify-between gap-2">
                                    @if($cle === 'boite_mail')
                                        <button type="button" class="btn btn-or btn-sm" @click="sous.mail = 'boites'">Gérer les boîtes (DCK / Google) →</button>
                                    @elseif($cle === 'drive' && Route::has('admin.drives.index'))
                                        <a href="{{ route('admin.drives.index') }}" class="btn btn-or btn-sm">Gérer mes Google Drives →</a>
                                    @else
                                        <span></span>
                                    @endif
                                    @php($estConnecte = collect($service['champs'])->contains(fn ($c) => ($c['source'] ?? 'absent') !== 'absent'))
                                    <div class="flex items-center gap-2">
                                        @if($estConnecte)
                                            <button type="submit" form="delier-{{ $cle }}" class="btn btn-blanc btn-sm text-alerte">Délier</button>
                                        @endif
                                        <button class="btn btn-noir btn-sm"><x-core::icone nom="cadenas" /> Enregistrer</button>
                                    </div>
                                </div>
                            </form>
                            @if($estConnecte)
                                <form id="delier-{{ $cle }}" method="POST" action="{{ route('admin.connexions.delier', $cle) }}" class="hidden">
                                    @csrf
                                    <input type="hidden" name="_section" value="{{ $idSection }}">
                                    <input type="hidden" name="_sous" value="{{ $cle }}">
                                </form>
                            @endif
                        @endif
                    @endforeach
                </div>

                {{-- Sous-onglet intégré : Configurer vos boîtes mail (DCK / Google) directement dans Connexions --}}
                @if($idSection === 'mail')
                    <div x-show="sous.mail === 'boites'" x-cloak class="grid lg:grid-cols-2 gap-6 items-start">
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
                                <h2 class="text-lg m-0 mb-2">Configurer vos boîtes mail ({{ $boitesMail->count() }})</h2>
                                <p class="aide m-0 mb-3">Ajoutez autant de boîtes que nécessaire : Mail DCK / Autre IMAP ou Mail Google en 1 clic.</p>
                                <div class="flex flex-wrap gap-2">
                                    <button type="button" class="seg" :class="fournisseur === 'dck' && 'actif'" @click="choisir('dck')">Mail DCK / Autre IMAP</button>
                                    <button type="button" class="seg" :class="fournisseur === 'google' && 'actif'" @click="choisir('google')">Mail Google (Gmail)</button>
                                </div>
                            </div>

                            <div x-show="fournisseur === 'google'" x-cloak class="flex flex-col gap-4">
                                <p class="aide m-0">Connectez n’importe quel compte Google (@gmail.com ou Google Workspace) en un clic.</p>
                                <a href="{{ route('google.oauth.rediriger', 'mail') }}" class="btn btn-or w-full">
                                    <x-core::icone nom="courriel" /> Connecter avec Google (1 clic)
                                </a>

                                <details class="border-t border-trait pt-3">
                                    <summary class="cursor-pointer text-sm font-medium text-gris">Ou configurer manuellement par mot de passe d’application</summary>
                                    <form method="POST" action="{{ route('courriels.boites.store') }}" class="flex flex-col gap-4 mt-4" autocomplete="off">
                                        @csrf
                                        <input type="hidden" name="_retour" value="connexions">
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

                            <form x-show="fournisseur === 'dck'" x-ref="formDckConn" method="POST" action="{{ route('courriels.boites.store') }}" class="flex flex-col gap-4" autocomplete="off">
                                @csrf
                                <input type="hidden" name="_retour" value="connexions">
                                <input type="hidden" name="fournisseur" value="dck">

                                <div>
                                    <label class="micro block mb-1" for="conn-libelle">Nom de la boîte</label>
                                    <input id="conn-libelle" name="libelle" x-model="libelle" required class="saisie">
                                </div>

                                <div class="grid sm:grid-cols-3 gap-3">
                                    <div class="sm:col-span-2">
                                        <label class="micro block mb-1" for="conn-serveur">Serveur IMAP</label>
                                        <input id="conn-serveur" name="serveur" x-model="serveur" required class="saisie">
                                    </div>
                                    <div>
                                        <label class="micro block mb-1" for="conn-port">Port</label>
                                        <input id="conn-port" type="number" name="port" x-model="port" required class="saisie">
                                    </div>
                                </div>

                                <x-core::champ nom="identifiant" libelle="Adresse e-mail" type="email" autocomplete="new-password" readonly data-sans-autofill requis />
                                <x-core::champ nom="mot_de_passe" libelle="Mot de passe" type="password" autocomplete="new-password" readonly data-sans-autofill requis />

                                <div>
                                    <div class="flex items-center justify-between gap-2 mb-1">
                                        <label class="micro m-0" for="conn-dossier">Dossier à lire (INBOX par défaut)</label>
                                        <button type="button" class="btn btn-blanc btn-sm" @click="listerDossiers($refs.formDckConn)" :disabled="chargementDossiers">
                                            <span x-text="chargementDossiers ? 'Lecture en ligne…' : 'Voir les dossiers en ligne'"></span>
                                        </button>
                                    </div>
                                    <input id="conn-dossier" name="dossier" x-model="dossier" class="saisie" placeholder="INBOX">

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

                        <div class="carte p-6 flex flex-col gap-4">
                            <h2 class="text-lg m-0">Boîtes configurées ({{ $boitesMail->count() }})</h2>
                            @forelse($boitesMail as $boite)
                                <div class="p-4 rounded-xl border border-trait flex flex-wrap items-center justify-between gap-3">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2 mb-1">
                                            <span class="badge {{ $boite->fournisseur === 'dck' ? 'b-noir' : 'b-or' }}">{{ $boite->fournisseur === 'dck' ? 'DCK' : 'Google' }}</span>
                                            <span class="font-bold text-sm truncate">{{ $boite->libelle }}</span>
                                            <span class="badge {{ $boite->actif ? 'b-ok' : 'b-neutre' }}">{{ $boite->actif ? 'Active' : 'En pause' }}</span>
                                        </div>
                                        <p class="aide m-0 truncate">{{ $boite->identifiant }} · {{ $boite->serveur }}:{{ $boite->port }} ({{ $boite->dossier }})</p>
                                    </div>
                                    <form method="POST" action="{{ route('courriels.boites.destroy', $boite) }}" data-confirmer="Supprimer la boîte « {{ $boite->libelle }} » ?">
                                        @csrf @method('DELETE')
                                        <input type="hidden" name="_retour" value="connexions">
                                        <button class="btn btn-texte btn-sm btn-icone" aria-label="Supprimer {{ $boite->libelle }}"><x-core::icone nom="poubelle" taille="15" /></button>
                                    </form>
                                </div>
                            @empty
                                <p class="aide m-0">Aucune boîte enregistrée pour le moment.</p>
                            @endforelse
                        </div>
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</x-core::layouts.app>
