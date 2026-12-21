<x-core::layouts.app titre="WhatsApp">
    @if(! $configure)
        <div class="carte p-5 mb-4 border-or">
            <p class="m-0 text-sm">WhatsApp n’est pas encore activé. Demandez au Super Admin de le configurer dans la console.</p>
        </div>
    @endif

    <div class="carte overflow-hidden grid lg:grid-cols-3 items-stretch min-h-[640px]"
         x-data="{
             filtre: 'tous',
             recherche: '',
             mode: 'libre'
         }">

        {{-- Colonne gauche : Discussions (style WhatsApp) --}}
        <div class="border-r border-trait flex flex-col bg-white">
            <div class="p-4 border-b border-trait flex flex-col gap-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-xl m-0 font-bold">Discussions</h2>
                    <span class="badge b-neutre">{{ $conversations->count() }}</span>
                </div>

                <form method="GET" action="{{ route('integrations.whatsapp.index') }}" class="flex gap-2">
                    <input name="numero"
                           x-model="recherche"
                           value="{{ $numeroActif }}"
                           placeholder="Rechercher ou démarrer une discussion"
                           class="saisie flex-1 text-sm !rounded-full bg-fond">
                    <button class="btn btn-sm !rounded-full bg-[#00A884] text-white hover:opacity-90">Ouvrir</button>
                </form>

                <div class="flex gap-1.5">
                    <button type="button" class="seg !min-h-[28px] text-xs" :class="filtre === 'tous' && 'actif'" @click="filtre = 'tous'">Tout</button>
                    <button type="button" class="seg !min-h-[28px] text-xs" :class="filtre === 'proprietaire' && 'actif'" @click="filtre = 'proprietaire'">Propriétaire</button>
                </div>
            </div>

            <div class="flex-1 overflow-y-auto divide-y divide-trait/40">
                @forelse($conversations as $conv)
                    <a href="{{ route('integrations.whatsapp.index', ['numero' => $conv['numero']]) }}"
                       x-show="(filtre === 'tous' || {{ $conv['est_proprietaire'] ? 'true' : 'false' }}) && (!recherche || '{{ strtolower($conv['nom_contact'].' '.$conv['numero']) }}'.includes(recherche.toLowerCase()))"
                       class="flex items-center gap-3 p-3.5 transition {{ $numeroActif === $conv['numero'] ? 'bg-[#F0F2F5] font-medium' : 'hover:bg-[#F5F6F6]' }}">
                        <span class="w-11 h-11 rounded-full grid place-items-center text-sm font-bold flex-none bg-[#D9FDD3] text-[#111B21]">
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
                    <p class="aide p-5 m-0">Aucune discussion pour le moment. Saisissez un numéro ci-dessus pour écrire un message.</p>
                @endforelse
            </div>
        </div>

        {{-- Colonne droite : Fil WhatsApp + barre d'envoi --}}
        <div class="lg:col-span-2 flex flex-col bg-[#EFEAE2]">
            {{-- En-tête du contact --}}
            <div class="px-5 py-3.5 border-b border-trait bg-[#F0F2F5] flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <span class="w-10 h-10 rounded-full grid place-items-center text-sm font-bold flex-none bg-[#00A884] text-white">
                        {{ $numeroActif !== '' ? mb_substr($numeroActif, -2) : 'WA' }}
                    </span>
                    <div class="min-w-0">
                        <h2 class="text-base m-0 font-bold truncate">{{ $numeroActif !== '' ? $numeroActif : 'WhatsApp de Donald' }}</h2>
                        <p class="aide m-0 text-xs">{{ $numeroActif !== '' ? 'Discussion WhatsApp' : 'Sélectionnez ou saisissez un numéro' }}</p>
                    </div>
                </div>
            </div>

            {{-- Messages --}}
            <div class="flex-1 overflow-y-auto p-5 flex flex-col gap-2 max-h-[440px]">
                @forelse($messages as $m)
                    @if($m->direction === 'sortant')
                        <div class="max-w-[78%] self-end px-3.5 py-2 rounded-xl rounded-tr-none text-sm shadow-sm bg-[#D9FDD3] text-[#111B21]">
                            <p class="m-0 whitespace-pre-wrap">{{ $m->contenu }}</p>
                            <p class="m-0 mt-1 text-[11px] text-[#667781] text-right">
                                {{ ($m->recu_le ?? $m->created_at)?->format('H:i') }} <span class="text-[#53BDEB]">✓✓</span>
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
                        <p class="m-0 text-sm text-[#54656F]">Aucun message pour ce numéro. Écrivez votre message ci-dessous.</p>
                    </div>
                @endforelse
            </div>

            {{-- Barre d'envoi en bas --}}
            <form method="POST" action="{{ route('integrations.whatsapp.envoyer') }}" class="p-3.5 bg-[#F0F2F5] border-t border-trait flex flex-col gap-2.5">
                @csrf
                <div class="flex flex-wrap items-center gap-2">
                    <input name="numero" value="{{ old('numero', $numeroActif) }}" placeholder="Numéro destinataire (ex. 2250700000000)" required class="saisie flex-1 min-w-[200px] text-sm bg-white !rounded-lg">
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

                <div class="flex items-center gap-2">
                    <textarea name="texte" rows="1" class="saisie flex-1 text-sm bg-white !rounded-full !py-2.5 !px-4 resize-none" placeholder="Entrez un message">{{ old('texte') }}</textarea>
                    <button class="btn btn-icone !w-11 !h-11 !rounded-full flex-none bg-[#00A884] text-white hover:opacity-90"
                            :disabled="@js(! $configure)"
                            aria-label="Envoyer sur WhatsApp">
                        <x-core::icone nom="envoyer" />
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-core::layouts.app>
