<x-core::layouts.app titre="WhatsApp">
    @if(! $configure)
        <div class="carte p-4 mb-4 border-or">
            <p class="m-0 text-sm"><b>Configuration pas terminée.</b> WhatsApp n’est pas encore relié. Écrivez quand même : je garde vos messages, prêts à partir, dans <a href="{{ route('messages.index') }}" class="font-bold text-black">Envois</a>.</p>
        </div>
    @endif

    <div class="carte overflow-hidden flex flex-col lg:flex-row items-stretch min-h-[650px]"
         x-data="{
             styleDonald: localStorage.getItem('donald_wa_style_donald') === '1',
             panneauContacts: false,
             formContact: false,
             filtre: 'tous',
             recherche: '',
             rechercheContact: '',
             mode: 'libre',
             fichiers: [],
             ajouterFichiers(e) {
                 const ajouts = Array.from(e.target.files || []);
                 this.fichiers = [...this.fichiers, ...ajouts].slice(0, 5);
                 const dt = new DataTransfer();
                 this.fichiers.forEach((f) => dt.items.add(f));
                 this.$refs.inputFichiers.files = dt.files;
             },
             coller(e) {
                 const items = Array.from(e.clipboardData?.items || []);
                 const ajouts = [];
                 for (const item of items) {
                     if (item.kind === 'file') {
                         const f = item.getAsFile();
                         if (f) ajouts.push(f);
                     }
                 }
                 if (ajouts.length > 0) {
                     e.preventDefault();
                     this.fichiers = [...this.fichiers, ...ajouts].slice(0, 5);
                     const dt = new DataTransfer();
                     this.fichiers.forEach((f) => dt.items.add(f));
                     this.$refs.inputFichiers.files = dt.files;
                 }
             },
             retirerFichier(i) {
                 this.fichiers.splice(i, 1);
                 const dt = new DataTransfer();
                 this.fichiers.forEach((f) => dt.items.add(f));
                 this.$refs.inputFichiers.files = dt.files;
             }
         }">

        {{-- Colonne gauche : Discussions OU Nouvelle discussion (Contacts synchronisés) --}}
        <div class="w-full lg:w-80 xl:w-96 flex-none border-b lg:border-b-0 lg:border-r border-trait flex flex-col bg-white">

            {{-- Vue 1 : Liste des discussions (Image 2) --}}
            <div x-show="!panneauContacts" class="flex flex-col h-full">
                <div class="p-4 border-b border-trait flex flex-col gap-3">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-xl m-0 font-bold">Discussions</h2>
                        <button type="button"
                                @click="panneauContacts = true; formContact = false"
                                class="w-9 h-9 rounded-full grid place-items-center text-white shadow-sm transition hover:opacity-90"
                                :class="styleDonald ? 'bg-black text-or' : 'bg-[#00A884] text-white'"
                                title="Nouvelle discussion / Contacts"
                                aria-label="Nouvelle discussion">
                            <x-core::icone nom="plus" taille="18" />
                        </button>
                    </div>

                    <div class="relative">
                        <x-core::icone nom="recherche" taille="15" class="absolute left-3.5 top-1/2 -translate-y-1/2 text-gris" />
                        <input x-model="recherche"
                               placeholder="Rechercher ou démarrer une discussion"
                               class="saisie w-full !pl-10 text-sm !rounded-full bg-fond !py-2">
                    </div>

                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" class="seg !min-h-[28px] text-xs" :class="filtre === 'tous' && 'actif'" @click="filtre = 'tous'">Tout</button>
                        <button type="button" class="seg !min-h-[28px] text-xs" :class="filtre === 'proprietaire' && 'actif'" @click="filtre = 'proprietaire'">Propriétaire</button>
                    </div>
                </div>

                <div class="flex-1 overflow-y-auto divide-y divide-trait/40 max-h-[520px]">
                    @forelse($conversations as $conv)
                        <a href="{{ route('integrations.whatsapp.index', ['numero' => $conv['numero']]) }}"
                           x-show="(filtre === 'tous' || {{ $conv['est_proprietaire'] ? 'true' : 'false' }}) && (!recherche || '{{ strtolower($conv['nom_contact'].' '.$conv['numero']) }}'.includes(recherche.toLowerCase()))"
                           class="flex items-center gap-3 p-3.5 transition no-underline text-black {{ $numeroActif === $conv['numero'] ? 'bg-[#F0F2F5] font-medium' : 'hover:bg-[#F5F6F6]' }}">
                            <span class="w-11 h-11 rounded-full grid place-items-center text-sm font-bold flex-none"
                                  :class="styleDonald ? 'bg-or text-black border border-black' : 'bg-[#D9FDD3] text-[#111B21]'">
                                {{ mb_strtoupper(mb_substr($conv['nom_contact'], 0, 1)) }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-sm font-semibold truncate">{{ $conv['nom_contact'] }}</span>
                                    <span class="text-[11px] text-gris flex-none">{{ $conv['date'] }}</span>
                                </div>
                                <div class="flex items-center justify-between gap-2 mt-0.5">
                                    <p class="aide m-0 truncate text-xs">{{ $conv['apercu'] }}</p>
                                    @if($conv['est_proprietaire'])
                                        <span class="badge b-or !text-[10px]">Moi</span>
                                    @endif
                                </div>
                            </div>
                        </a>
                    @empty
                        <div class="p-6 text-center flex flex-col items-center gap-3">
                            <p class="aide m-0">Aucune discussion pour le moment.</p>
                            <button type="button" @click="panneauContacts = true" class="btn btn-sm" :class="styleDonald ? 'btn-or' : 'bg-[#00A884] text-white'">
                                Démarrer une discussion
                            </button>
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- Vue 2 : Nouvelle discussion & Contacts synchronisés (Image 1) --}}
            <div x-show="panneauContacts" x-cloak class="flex flex-col h-full">
                <div class="p-4 border-b border-trait flex flex-col gap-3">
                    <div class="flex items-center gap-2">
                        <button type="button" @click="panneauContacts = false" class="btn btn-texte btn-sm btn-icone" aria-label="Retour">←</button>
                        <h2 class="text-lg m-0 font-bold">Nouvelle discussion</h2>
                    </div>

                    <div class="relative">
                        <x-core::icone nom="recherche" taille="15" class="absolute left-3.5 top-1/2 -translate-y-1/2 text-gris" />
                        <input x-model="rechercheContact"
                               placeholder="Rechercher par nom, numéro ou e-mail…"
                               class="saisie w-full !pl-10 text-sm !rounded-full bg-fond !py-2">
                    </div>
                </div>

                <div class="flex-1 overflow-y-auto max-h-[540px]">
                    {{-- Bouton + Nouveau contact --}}
                    <button type="button"
                            @click="formContact = !formContact"
                            class="w-full flex items-center gap-3 p-3.5 hover:bg-fond text-left border-b border-trait/40">
                        <span class="w-10 h-10 rounded-full grid place-items-center text-white flex-none"
                              :class="styleDonald ? 'bg-black text-or' : 'bg-[#00A884] text-white'">
                            <x-core::icone nom="plus" taille="18" />
                        </span>
                        <span class="font-semibold text-sm">Nouveau contact / Saisir un numéro</span>
                    </button>

                    {{-- Formulaire Nouveau contact (numéro + nom + email) --}}
                    <form x-show="formContact" x-cloak method="POST" action="{{ route('integrations.whatsapp.contact') }}" class="p-4 bg-fond border-b border-trait flex flex-col gap-2.5">
                        @csrf
                        <input name="nom" placeholder="Nom du contact" required class="saisie text-sm bg-white !py-2">
                        <input name="numero" placeholder="Numéro WhatsApp (ex. 2250777183932)" required class="saisie text-sm bg-white !py-2">
                        <input name="email" type="email" placeholder="E-mail (facultatif)" class="saisie text-sm bg-white !py-2">
                        <button class="btn btn-sm w-full" :class="styleDonald ? 'btn-or' : 'bg-[#00A884] text-white'">Enregistrer et écrire</button>
                    </form>

                    {{-- Saisie rapide directe si l'utilisateur tape un numéro dans la barre de recherche --}}
                    <template x-if="rechercheContact.replace(/\D/g, '').length >= 8">
                        <a :href="'{{ route('integrations.whatsapp.index') }}?numero=' + rechercheContact.replace(/\D/g, '')"
                           class="flex items-center gap-3 p-3.5 bg-or-pale/50 hover:bg-or-pale border-b border-trait/40 no-underline text-black">
                            <span class="w-10 h-10 rounded-full grid place-items-center bg-[#00A884] text-white text-xs font-bold flex-none">WA</span>
                            <div class="min-w-0">
                                <p class="text-sm font-semibold m-0">Écrire au <span x-text="rechercheContact.replace(/\D/g, '')"></span></p>
                                <p class="aide m-0 text-xs">Ouvrir la discussion</p>
                            </div>
                        </a>
                    </template>

                    <div class="px-4 py-2 text-xs font-bold text-gris uppercase tracking-wider bg-fond/60">
                        Contacts synchronisés ({{ $contacts->count() }})
                    </div>

                    @foreach($contacts as $contact)
                        @if($contact['numero'] !== '')
                            <a href="{{ route('integrations.whatsapp.index', ['numero' => $contact['numero']]) }}"
                               x-show="!rechercheContact || '{{ strtolower($contact['nom'].' '.$contact['numero'].' '.$contact['email']) }}'.includes(rechercheContact.toLowerCase())"
                               class="flex items-center gap-3 p-3.5 hover:bg-fond border-b border-trait/30 no-underline text-black">
                                <span class="w-10 h-10 rounded-full grid place-items-center text-sm font-bold flex-none bg-fond border border-trait">
                                    {{ mb_strtoupper(mb_substr($contact['nom'], 0, 1)) }}
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-sm font-semibold truncate">{{ $contact['nom'] }}</span>
                                        <span class="badge b-neutre !text-[10px]">{{ $contact['source'] }}</span>
                                    </div>
                                    <p class="aide m-0 text-xs truncate">{{ $contact['numero'] }}@if($contact['email']) · {{ $contact['email'] }}@endif</p>
                                </div>
                            </a>
                        @else
                            <div x-show="!rechercheContact || '{{ strtolower($contact['nom'].' '.$contact['email']) }}'.includes(rechercheContact.toLowerCase())"
                                 class="flex items-center gap-3 p-3.5 border-b border-trait/30 opacity-75">
                                <span class="w-10 h-10 rounded-full grid place-items-center text-sm font-bold flex-none bg-fond border border-trait">
                                    {{ mb_strtoupper(mb_substr($contact['nom'], 0, 1)) }}
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-sm font-semibold truncate">{{ $contact['nom'] }}</span>
                                        <span class="badge b-neutre !text-[10px]">{{ $contact['source'] }}</span>
                                    </div>
                                    <p class="aide m-0 text-xs truncate">{{ $contact['email'] }} (sans n° WhatsApp)</p>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Colonne droite : Fil de discussion + barre d'envoi épurée --}}
        <div class="flex-1 min-w-0 flex flex-col"
             :class="styleDonald ? 'bg-fond' : 'bg-[#EFEAE2]'">
            {{-- En-tête du contact + case Style Donalde --}}
            <div class="px-5 py-3 border-b border-trait flex items-center justify-between gap-3"
                 :class="styleDonald ? 'bg-white' : 'bg-[#F0F2F5]'">
                <div class="flex items-center gap-3 min-w-0">
                    <span class="w-10 h-10 rounded-full grid place-items-center text-sm font-bold flex-none"
                          :class="styleDonald ? 'bg-black text-or' : 'bg-[#00A884] text-white'">
                        {{ $contactActif ? mb_strtoupper(mb_substr($contactActif['nom'], 0, 1)) : ($numeroActif !== '' ? mb_substr($numeroActif, -2) : 'WA') }}
                    </span>
                    <div class="min-w-0">
                        <h2 class="text-base m-0 font-bold truncate">{{ $contactActif['nom'] ?? ($numeroActif !== '' ? $numeroActif : 'WhatsApp de Donalde') }}</h2>
                        <p class="aide m-0 text-xs">{{ $numeroActif !== '' ? $numeroActif : 'Cliquez sur + à gauche pour choisir ou créer un contact' }}</p>
                    </div>
                </div>

                <label class="flex items-center gap-2 cursor-pointer text-xs font-medium px-3 py-1.5 rounded-full border border-trait bg-white select-none">
                    <input type="checkbox"
                           class="accent-black w-3.5 h-3.5"
                           x-model="styleDonald"
                           @change="localStorage.setItem('donald_wa_style_donald', styleDonald ? '1' : '0')">
                    <span>Style Donalde</span>
                </label>
            </div>

            {{-- Messages --}}
            <div class="flex-1 overflow-y-auto p-5 flex flex-col gap-2 max-h-[460px]" x-init="$nextTick(() => $el.scrollTop = $el.scrollHeight)">
                @forelse($messages as $m)
                    @if($m->direction === 'sortant')
                        <div class="max-w-[78%] self-end px-3.5 py-2 rounded-xl rounded-tr-none text-sm shadow-sm"
                             :class="styleDonald ? 'bg-black text-white' : 'bg-[#D9FDD3] text-[#111B21]'">
                            <p class="m-0 whitespace-pre-wrap">{{ $m->contenu }}</p>
                            <p class="m-0 mt-1 text-[11px] opacity-75 text-right">
                                {{ ($m->recu_le ?? $m->created_at)?->format('H:i') }} <span :class="styleDonald ? 'text-or' : 'text-[#53BDEB]'">✓✓</span>
                            </p>
                        </div>
                    @else
                        <div class="max-w-[78%] self-start px-3.5 py-2 rounded-xl rounded-tl-none text-sm bg-white shadow-sm text-[#111B21]">
                            <p class="m-0 whitespace-pre-wrap">{{ $m->contenu }}</p>
                            <p class="m-0 mt-1 text-[11px] text-[#667781]">
                                {{ ($m->recu_le ?? $m->created_at)?->format('d/m H:i') }}
                            </p>
                        </div>
                    @endif
                @empty
                    <div class="m-auto text-center max-w-sm px-5 py-4 rounded-xl bg-white/90 shadow-sm">
                        <p class="m-0 text-sm text-[#54656F]">
                            {{ $numeroActif !== '' ? 'Aucun message pour ce numéro. Écrivez ou collez un fichier ci-dessous.' : 'Sélectionnez une discussion à gauche ou cliquez sur le bouton + pour écrire à un contact.' }}
                        </p>
                    </div>
                @endforelse
            </div>

            {{-- Barre d'envoi épurée en bas (sans gros champ numéro) --}}
            @if($numeroActif !== '')
                <form method="POST"
                      action="{{ route('integrations.whatsapp.envoyer') }}"
                      enctype="multipart/form-data"
                      class="p-3 border-t border-trait flex flex-col gap-2"
                      :class="styleDonald ? 'bg-white' : 'bg-[#F0F2F5]'">
                    @csrf
                    <input type="hidden" name="numero" value="{{ $numeroActif }}">
                    <input type="file" name="fichiers[]" multiple accept="*/*" class="hidden" x-ref="inputFichiers" @change="ajouterFichiers($event)">

                    <div x-show="mode === 'modele'" x-cloak class="grid sm:grid-cols-3 gap-2">
                        <input name="modele" value="{{ old('modele', $modeleDefaut ?: 'hello_world') }}" placeholder="Nom du modèle" class="saisie text-sm bg-white">
                        <input name="langue" value="{{ old('langue', $langueDefaut) }}" placeholder="Langue (fr / en_US)" class="saisie text-sm bg-white">
                        <input name="variables" value="{{ old('variables') }}" placeholder="Variables (var1 | var2)" class="saisie text-sm bg-white">
                    </div>

                    <div x-show="fichiers.length > 0" x-cloak class="flex flex-wrap gap-1.5">
                        <template x-for="(f, idx) in fichiers" :key="idx">
                            <span class="badge b-neutre inline-flex items-center gap-1.5 bg-white">
                                <span class="truncate max-w-[180px]" x-text="f.name"></span>
                                <button type="button" class="font-bold" @click="retirerFichier(idx)">×</button>
                            </span>
                        </template>
                    </div>

                    <div class="flex items-center gap-2">
                        <button type="button"
                                class="btn btn-blanc btn-icone !w-10 !h-10 !rounded-full flex-none"
                                @click="$refs.inputFichiers.click()"
                                title="Joindre images, audio, vidéo, PDF, documents (*.*)"
                                aria-label="Joindre des fichiers">
                            <x-core::icone nom="plus" />
                        </button>
                        <div class="flex-1 bg-white rounded-full px-4 py-1.5 border border-trait">
                            <textarea name="texte"
                                      rows="1"
                                      @paste="coller($event)"
                                      class="w-full bg-transparent border-0 outline-none focus:outline-none focus:ring-0 text-sm resize-none leading-6"
                                      placeholder="Entrez un message ou Ctrl+V pour coller un fichier…">{{ old('texte') }}</textarea>
                        </div>
                        <button type="button"
                                class="btn btn-blanc btn-sm !rounded-full text-xs flex-none"
                                @click="mode = mode === 'libre' ? 'modele' : 'libre'"
                                :title="mode === 'libre' ? 'Passer en Modèle Meta' : 'Passer en Message libre'">
                            <span x-text="mode === 'libre' ? 'Libre' : 'Modèle'"></span>
                        </button>
                        <input type="hidden" name="mode" x-model="mode">
                        <button class="btn btn-icone !w-11 !h-11 !rounded-full flex-none"
                                :class="styleDonald ? 'btn-or' : 'bg-[#00A884] text-white hover:opacity-90'"
                                aria-label="{{ $configure ? 'Envoyer sur WhatsApp' : 'Garder ce message' }}">
                            <x-core::icone nom="envoyer" />
                        </button>
                    </div>
                </form>
            @endif
        </div>
    </div>
</x-core::layouts.app>
