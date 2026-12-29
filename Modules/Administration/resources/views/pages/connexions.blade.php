<x-core::layouts.app titre="Connexions">
    <x-core::titre surtitre="Super administration" titre="Connexions et clés" sous="Les valeurs saisies ici sont chiffrées (AES-256) et priment sur le fichier .env. Cliquez sur une section pour afficher ses réglages." />

    @php
        $sections = [
            'ia' => ['libelle' => '1. IA (Claude)', 'icone' => 'donalde', 'cles' => ['claude', 'agent']],
            'voix' => ['libelle' => '2. Voix (ElevenLabs)', 'icone' => 'son', 'cles' => ['voix']],
            'google' => ['libelle' => '3. Google (Agenda & Drive)', 'icone' => 'dossier', 'cles' => ['google', 'drive']],
            'mail' => ['libelle' => '4. E-mails (SMTP & IMAP)', 'icone' => 'courriel', 'cles' => ['mail', 'code_mail', 'boite_mail', 'microsoft']],
            'whatsapp' => ['libelle' => '5. WhatsApp & SMS', 'icone' => 'telephone', 'cles' => ['whatsapp', 'sms_infobip', 'fcm']],
            'flow' => ['libelle' => '6. Suite Flow', 'icone' => 'applications', 'cles' => ['contaflow', 'cellflow', 'taskflow', 'legalflow', 'rhflow', 'gpflow']],
        ];
        $nomsSousOnglets = [
            'google' => 'Google Agenda',
            'drive' => 'Google Drive',
            'mail' => 'E-mail (SMTP)',
            'code_mail' => 'Code par mail',
            'boite_mail' => 'Boîte mail (IMAP · .env)',
            'microsoft' => 'Microsoft (Hotmail)',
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
                                    Boîtes mail
                                </button>
                            @endif
                        </div>

                        @if($idSection === 'google')
                            <div class="flex flex-wrap gap-2">
                                <a href="{{ route('google.oauth.rediriger', 'agenda') }}" class="btn btn-noir btn-sm" data-navigation="complete" data-sans-prechargement>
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
                            @php $parDossier = in_array($cle, ['taskflow', 'cellflow', 'contaflow', 'rhflow', 'gpflow'], true); @endphp
                            @if($parDossier)
                                {{-- Relié par le serveur : l'adresse et le jeton ne servent que si l'application est ailleurs. --}}
                                @include($cle === 'taskflow' ? 'integrations::partials.carte-taskflow' : 'integrations::partials.carte-suite', ['cleSuite' => $cle])
                                <details class="mt-4" x-show="sous.flow === '{{ $cle }}'" @if($errors->any()) open @endif>
                                    <summary class="aide cursor-pointer mb-3">Réglage avancé : {{ $cle === 'taskflow' ? 'TaskFlow' : app(\Modules\Integrations\Services\CatalogueSuite::class)->toutes()[$cle]['titre'] }} est sur un autre serveur</summary>
                            @endif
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

                                @if($cle === 'microsoft')
                                    @include('courriels::partials.guide-microsoft', ['console' => true])
                                @endif
                                @if($cle === 'google')
                                    <div class="rounded-xl border border-trait p-3 text-xs flex flex-col gap-1">
                                        <span class="font-bold">À recopier dans l’application Google</span>
                                        <span class="break-all">Adresse de retour : {{ route('google.oauth.callback') }}</span>
                                        <span class="break-all">Page d’accueil : {{ route('core.presentation') }}</span>
                                        <span class="break-all">Règles de confidentialité : {{ route('core.confidentialite') }}</span>
                                    </div>
                                @endif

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
                                        <button type="button" class="btn btn-or btn-sm" @click="sous.mail = 'boites'">Gérer les boîtes →</button>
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
                            @if($parDossier)
                                </details>
                            @endif
                        @endif
                    @endforeach
                </div>

                {{-- Sous-onglet intégré : Configurer vos boîtes mail (DCK / Google) directement dans Connexions --}}
                @if($idSection === 'mail')
                    <div x-show="sous.mail === 'boites'" x-cloak class="grid lg:grid-cols-2 gap-6 items-start">
                        @include('courriels::partials.ajouter-boite', ['connexions' => true])

                        <div class="carte p-6 flex flex-col gap-4">
                            <h2 class="text-lg m-0">Boîtes configurées ({{ $boitesMail->count() }})</h2>
                            @forelse($boitesMail as $boite)
                                <div class="p-4 rounded-xl border border-trait flex flex-wrap items-center justify-between gap-3">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2 mb-1">
                                            <span class="badge b-noir">{{ \Modules\Courriels\Support\Fournisseur::libelle($boite->fournisseur) }}</span>
                                            <span class="font-bold text-sm truncate">{{ $boite->libelle }}</span>
                                            <span class="badge {{ $boite->etat()->badge() }}">{{ $boite->etat()->libelle() }}</span>
                                        </div>
                                        <p class="aide m-0 truncate">{{ $boite->identifiant }} · {{ $boite->serveur }}:{{ $boite->port }} ({{ $boite->dossier }})</p>
                                        <p class="aide m-0">{{ $boite->etatEnClair() }}</p>
                                    </div>
                                    <a href="{{ route('courriels.boites.effacer', $boite) }}" class="btn btn-texte btn-sm btn-icone" aria-label="Supprimer {{ $boite->libelle }}" data-sans-prechargement><x-core::icone nom="poubelle" taille="15" /></a>
                                    @include('courriels::partials.attente-boite')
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
