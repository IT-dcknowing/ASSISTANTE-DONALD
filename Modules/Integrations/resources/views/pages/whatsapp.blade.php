<x-core::layouts.app titre="WhatsApp">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <x-core::titre surtitre="Messagerie" titre="WhatsApp de Donald" sous="Consultez les messages reçus et envoyez des messages manuellement ou via un modèle approuvé Meta." />
        <label class="carte px-3.5 py-2 flex items-center gap-2 cursor-pointer text-sm font-medium select-none"
               x-data
               @change="$dispatch('basculer-style-whatsapp', $el.querySelector('input').checked)">
            <input type="checkbox"
                   class="accent-black w-4 h-4"
                   :checked="localStorage.getItem('donald_style_whatsapp') !== '0'"
                   @change="localStorage.setItem('donald_style_whatsapp', $event.target.checked ? '1' : '0')">
            <span>Mode style WhatsApp</span>
        </label>
    </div>

    @if(! $configure)
        <div class="carte p-5 mb-4 border-or">
            <p class="m-0 text-sm">WhatsApp Cloud API n’est pas encore configuré. Renseignez votre jeton d’accès et Phone Number ID dans <strong>Console Super Admin › Clés et connexions › 5. WhatsApp & SMS</strong>.</p>
        </div>
    @endif

    <div class="carte p-3.5 mb-4 flex flex-wrap items-center justify-between gap-3 text-xs">
        <div>
            <span class="font-bold">Webhook Meta :</span>
            <code class="px-2 py-0.5 rounded bg-fond">{{ $webhookUrl }}</code>
            <span class="muted ml-2">(abonner <code>messages</code> et publier l’app Meta en mode Live)</span>
        </div>
        <span class="badge {{ $configure ? 'b-ok' : 'b-neutre' }}">{{ $configure ? 'API connectée' : 'Non configuré' }}</span>
    </div>

    <div class="carte overflow-hidden grid lg:grid-cols-3 items-stretch min-h-[580px]"
         x-data="{
             styleWhatsApp: localStorage.getItem('donald_style_whatsapp') !== '0',
             filtre: 'tous',
             recherche: '',
             mode: 'libre'
         }"
         @basculer-style-whatsapp.window="styleWhatsApp = $event.detail">

        {{-- Colonne gauche : Discussions (style WhatsApp / Donald) --}}
        <div class="border-r border-trait flex flex-col bg-white">
            <div class="p-4 border-b border-trait flex flex-col gap-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg m-0 font-bold">Discussions</h2>
                    <span class="badge b-neutre">{{ $conversations->count() }}</span>
                </div>

                <form method="GET" action="{{ route('integrations.whatsapp.index') }}" class="flex gap-2">
                    <input name="numero"
                           x-model="recherche"
                           value="{{ $numeroActif }}"
                           placeholder="Rechercher ou saisir un numéro (22507…)"
                           class="saisie flex-1 text-sm !rounded-full">
                    <button class="btn btn-sm !rounded-full" :class="styleWhatsApp ? 'bg-[#00A884] text-white hover:opacity-90' : 'btn-noir'">Ouvrir</button>
                </form>

                <div class="flex gap-1.5">
                    <button type="button" class="seg !min-h-[28px] text-xs" :class="filtre === 'tous' && 'actif'" @click="filtre = 'tous'">Tout</button>
                    <button type="button" class="seg !min-h-[28px] text-xs" :class="filtre === 'proprietaire' && 'actif'" @click="filtre = 'proprietaire'">Propriétaire</button>
                </div>
            </div>

            <div class="flex-1 overflow-y-auto divide-y divide-trait/50">
                @forelse($conversations as $conv)
                    <a href="{{ route('integrations.whatsapp.index', ['numero' => $conv['numero']]) }}"
                       x-show="(filtre === 'tous' || {{ $conv['est_proprietaire'] ? 'true' : 'false' }}) && (!recherche || '{{ strtolower($conv['nom_contact'].' '.$conv['numero']) }}'.includes(recherche.toLowerCase()))"
                       class="flex items-center gap-3 p-3.5 transition {{ $numeroActif === $conv['numero'] ? 'bg-fond font-medium' : 'hover:bg-fond/60' }}">
                        <span class="w-10 h-10 rounded-full grid place-items-center text-sm font-bold flex-none"
                              :class="styleWhatsApp ? 'bg-[#D9FDD3] text-[#111B21]' : 'bg-black text-white'">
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
                                    <span class="badge b-or !text-[10px]">Propriétaire</span>
                                @endif
                            </div>
                        </div>
                    </a>
                @empty
                    <p class="aide p-4 m-0">Aucune conversation enregistrée. Saisissez un numéro ci-dessus pour démarrer.</p>
                @endforelse
            </div>
        </div>

        {{-- Colonne droite : Fil de discussion + envoi --}}
        <div class="lg:col-span-2 flex flex-col"
             :class="styleWhatsApp ? 'bg-[#EFEAE2]' : 'bg-fond/40'">
            {{-- En-tête contact --}}
            <div class="px-5 py-3.5 border-b border-trait bg-white flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <span class="w-10 h-10 rounded-full grid place-items-center text-sm font-bold flex-none"
                          :class="styleWhatsApp ? 'bg-[#00A884] text-white' : 'bg-or text-black'">
                        {{ $numeroActif !== '' ? mb_substr($numeroActif, -2) : 'WA' }}
                    </span>
                    <div class="min-w-0">
                        <h2 class="text-base m-0 font-bold truncate">{{ $numeroActif !== '' ? $numeroActif : 'Nouvel envoi WhatsApp' }}</h2>
                        <p class="aide m-0 text-xs">Libre sous 24h · Modèle Meta hors 24h</p>
                    </div>
                </div>
                <span class="badge" :class="styleWhatsApp ? 'bg-[#D9FDD3] text-[#111B21]' : 'b-neutre'">
                    <span x-text="styleWhatsApp ? 'Style WhatsApp' : 'Style Donald'"></span>
                </span>
            </div>

            {{-- Messages --}}
            <div class="flex-1 overflow-y-auto p-5 flex flex-col gap-2.5 max-h-[380px]">
                @forelse($messages as $m)
                    @if($m->direction === 'sortant')
                        <div class="max-w-[78%] self-end px-3.5 py-2.5 rounded-2xl rounded-tr-sm text-sm shadow-sm"
                             :class="styleWhatsApp ? 'bg-[#D9FDD3] text-[#111B21]' : 'bg-black text-white'">
                            <p class="m-0 whitespace-pre-wrap">{{ $m->contenu }}</p>
                            <p class="m-0 mt-1 text-[11px] opacity-70 text-right">
                                {{ ($m->recu_le ?? $m->created_at)?->format('H:i') }} ✓✓
                            </p>
                        </div>
                    @else
                        <div class="max-w-[78%] self-start px-3.5 py-2.5 rounded-2xl rounded-tl-sm text-sm bg-white border border-trait shadow-sm text-black">
                            <p class="m-0 whitespace-pre-wrap">{{ $m->contenu }}</p>
                            <p class="m-0 mt-1 text-[11px] text-gris">
                                {{ ($m->recu_le ?? $m->created_at)?->format('d/m H:i') }}
                            </p>
                        </div>
                    @endif
                @empty
                    <div class="m-auto text-center max-w-sm p-6 rounded-2xl bg-white/80 border border-trait">
                        <p class="m-0 text-sm text-gris">Aucun message affiché pour ce numéro. Écrivez un message ci-dessous pour l’envoyer via WhatsApp Cloud API.</p>
                    </div>
                @endforelse
            </div>

            {{-- Zone d'envoi en bas --}}
            <form method="POST" action="{{ route('integrations.whatsapp.envoyer') }}" class="p-4 bg-white border-t border-trait flex flex-col gap-3">
                @csrf
                <div class="flex flex-wrap items-center gap-2">
                    <input name="numero" value="{{ old('numero', $numeroActif) }}" placeholder="Numéro destinataire (ex. 2250700000000)" required class="saisie flex-1 min-w-[200px] text-sm">
                    <div class="flex gap-1.5">
                        <button type="button" class="seg !min-h-[36px] text-xs" :class="mode === 'libre' && 'actif'" @click="mode = 'libre'">Message libre (24h)</button>
                        <button type="button" class="seg !min-h-[36px] text-xs" :class="mode === 'modele' && 'actif'" @click="mode = 'modele'">Modèle Meta</button>
                    </div>
                    <input type="hidden" name="mode" x-model="mode">
                </div>

                <div x-show="mode === 'modele'" x-cloak class="grid sm:grid-cols-3 gap-2">
                    <input name="modele" value="{{ old('modele', $modeleDefaut ?: 'hello_world') }}" placeholder="Nom du modèle" class="saisie text-sm">
                    <input name="langue" value="{{ old('langue', 'fr') }}" placeholder="Langue (fr / en_US)" class="saisie text-sm">
                    <input name="variables" value="{{ old('variables') }}" placeholder="Variables (var1 | var2)" class="saisie text-sm">
                </div>

                <div class="flex items-end gap-2">
                    <textarea name="texte" rows="2" class="saisie flex-1 text-sm" placeholder="Entrez un message WhatsApp...">{{ old('texte') }}</textarea>
                    <button class="btn btn-icone !w-11 !h-11 flex-none"
                            :class="styleWhatsApp ? 'bg-[#00A884] text-white hover:opacity-90' : 'btn-or'"
                            :disabled="@js(! $configure)"
                            aria-label="Envoyer sur WhatsApp">
                        <x-core::icone nom="envoyer" />
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-core::layouts.app>
