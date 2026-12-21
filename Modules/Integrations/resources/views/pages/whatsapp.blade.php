<x-core::layouts.app titre="WhatsApp">
    @if(! $configure)
        <div class="carte p-4 mb-4 border-or">
            <p class="m-0 text-sm">WhatsApp n’est pas encore activé. Demandez au Super Admin de le configurer dans la console.</p>
        </div>
    @endif

    <div class="carte overflow-hidden flex flex-col lg:flex-row items-stretch min-h-[640px]"
         x-data="{
             styleDonald: localStorage.getItem('donald_wa_style_donald') === '1',
             filtre: 'tous',
             recherche: '',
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

        {{-- Colonne gauche : Discussions --}}
        <div class="w-full lg:w-80 xl:w-96 flex-none border-b lg:border-b-0 lg:border-r border-trait flex flex-col bg-white">
            <div class="p-4 border-b border-trait flex flex-col gap-3">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-xl m-0 font-bold">Discussions</h2>
                    <span class="badge b-neutre">{{ $conversations->count() }}</span>
                </div>

                <form method="GET" action="{{ route('integrations.whatsapp.index') }}" class="flex items-center gap-2">
                    <input name="numero"
                           x-model="recherche"
                           value="{{ $numeroActif }}"
                           placeholder="Numéro ou recherche…"
                           class="saisie flex-1 min-w-0 text-sm !rounded-full bg-fond !py-2">
                    <button class="btn btn-sm !rounded-full flex-none"
                            :class="styleDonald ? 'btn-noir' : 'bg-[#00A884] text-white hover:opacity-90'">Ouvrir</button>
                </form>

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
                    <p class="aide p-5 m-0">Aucune discussion pour le moment. Saisissez un numéro ci-dessus pour écrire.</p>
                @endforelse
            </div>
        </div>

        {{-- Colonne droite : Fil de discussion + barre d'envoi --}}
        <div class="flex-1 min-w-0 flex flex-col"
             :class="styleDonald ? 'bg-fond' : 'bg-[#EFEAE2]'">
            {{-- En-tête du contact + case Style Donald --}}
            <div class="px-5 py-3 border-b border-trait flex items-center justify-between gap-3"
                 :class="styleDonald ? 'bg-white' : 'bg-[#F0F2F5]'">
                <div class="flex items-center gap-3 min-w-0">
                    <span class="w-10 h-10 rounded-full grid place-items-center text-sm font-bold flex-none"
                          :class="styleDonald ? 'bg-black text-or' : 'bg-[#00A884] text-white'">
                        {{ $numeroActif !== '' ? mb_substr($numeroActif, -2) : 'WA' }}
                    </span>
                    <div class="min-w-0">
                        <h2 class="text-base m-0 font-bold truncate">{{ $numeroActif !== '' ? $numeroActif : 'Nouvelle discussion WhatsApp' }}</h2>
                        <p class="aide m-0 text-xs">{{ $numeroActif !== '' ? 'Discussion WhatsApp' : 'Saisissez un numéro en bas ou à gauche' }}</p>
                    </div>
                </div>

                <label class="flex items-center gap-2 cursor-pointer text-xs font-medium px-3 py-1.5 rounded-full border border-trait bg-white select-none">
                    <input type="checkbox"
                           class="accent-black w-3.5 h-3.5"
                           x-model="styleDonald"
                           @change="localStorage.setItem('donald_wa_style_donald', styleDonald ? '1' : '0')">
                    <span>Style Donald</span>
                </label>
            </div>

            {{-- Messages --}}
            <div class="flex-1 overflow-y-auto p-5 flex flex-col gap-2 max-h-[440px]">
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
                        <p class="m-0 text-sm text-[#54656F]">Aucun message pour ce numéro. Écrivez ou collez un fichier ci-dessous.</p>
                    </div>
                @endforelse
            </div>

            {{-- Barre d'envoi en bas (style WhatsApp + pièces jointes + Ctrl+V) --}}
            <form method="POST"
                  action="{{ route('integrations.whatsapp.envoyer') }}"
                  enctype="multipart/form-data"
                  class="p-3.5 border-t border-trait flex flex-col gap-2.5"
                  :class="styleDonald ? 'bg-white' : 'bg-[#F0F2F5]'">
                @csrf
                <input type="file" name="fichiers[]" multiple accept="*/*" class="hidden" x-ref="inputFichiers" @change="ajouterFichiers($event)">

                <div class="flex flex-wrap items-center gap-2">
                    <input name="numero" value="{{ old('numero', $numeroActif) }}" placeholder="Numéro destinataire (ex. 2250700000000)" required class="saisie flex-1 min-w-[200px] text-sm bg-white !rounded-lg !py-2">
                    <div class="flex gap-1.5">
                        <button type="button" class="seg !min-h-[34px] text-xs" :class="mode === 'libre' && 'actif'" @click="mode = 'libre'">Message libre</button>
                        <button type="button" class="seg !min-h-[34px] text-xs" :class="mode === 'modele' && 'actif'" @click="mode = 'modele'">Modèle Meta</button>
                    </div>
                    <input type="hidden" name="mode" x-model="mode">
                </div>

                <div x-show="mode === 'modele'" x-cloak class="grid sm:grid-cols-3 gap-2">
                    <input name="modele" value="{{ old('modele', $modeleDefaut ?: 'hello_world') }}" placeholder="Nom du modèle" class="saisie text-sm bg-white">
                    <input name="langue" value="{{ old('langue', 'fr') }}" placeholder="Langue (fr / en_US)" class="saisie text-sm bg-white">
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
                    <button class="btn btn-icone !w-11 !h-11 !rounded-full flex-none"
                            :class="styleDonald ? 'btn-or' : 'bg-[#00A884] text-white hover:opacity-90'"
                            :disabled="@js(! $configure)"
                            aria-label="Envoyer sur WhatsApp">
                        <x-core::icone nom="envoyer" />
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-core::layouts.app>
