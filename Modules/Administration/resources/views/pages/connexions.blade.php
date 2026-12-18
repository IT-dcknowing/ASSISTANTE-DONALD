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
            'boite_mail' => 'Boîte mail (IMAP)',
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
    @endphp

    <div class="flex flex-col gap-6"
         x-data="{
             section: @js($sectionInitiale),
             sous: {
                 google: 'google',
                 mail: 'mail',
                 whatsapp: 'whatsapp',
                 flow: 'contaflow'
             }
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
                        </div>

                        @if($idSection === 'google' && Route::has('admin.drives.index'))
                            <a href="{{ route('admin.drives.index') }}" class="btn btn-or btn-sm">
                                <x-core::icone nom="dossier" taille="15" /> Ouvrir Google Drives (connexion 1 clic) →
                            </a>
                        @elseif($idSection === 'mail' && Route::has('courriels.boites.index'))
                            <a href="{{ route('courriels.boites.index') }}" class="btn btn-or btn-sm">
                                <x-core::icone nom="courriel" taille="15" /> Ouvrir Boîtes mail (DCK / Google) →
                            </a>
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
                                    @if($cle === 'boite_mail' && Route::has('courriels.boites.index'))
                                        <a href="{{ route('courriels.boites.index') }}" class="btn btn-or btn-sm">Gérer les boîtes (DCK / Google) →</a>
                                    @elseif($cle === 'drive' && Route::has('admin.drives.index'))
                                        <a href="{{ route('admin.drives.index') }}" class="btn btn-or btn-sm">Gérer mes Google Drives →</a>
                                    @else
                                        <span></span>
                                    @endif
                                    <button class="btn btn-noir btn-sm"><x-core::icone nom="cadenas" /> Enregistrer</button>
                                </div>
                            </form>
                        @endif
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
</x-core::layouts.app>
