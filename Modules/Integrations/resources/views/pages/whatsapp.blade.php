<x-core::layouts.app titre="WhatsApp">
    <x-core::titre surtitre="Messagerie" titre="WhatsApp de Donald" sous="Consultez les messages reçus et envoyez des messages manuellement ou via un modèle approuvé Meta. Donald partage ce même historique." />

    @if(! $configure)
        <div class="carte p-5 mb-6 border-or">
            <p class="m-0 text-sm">WhatsApp Cloud API n’est pas encore configuré. Renseignez votre jeton d’accès et Phone Number ID dans <strong>Console Super Admin › Connexions › 5. WhatsApp & SMS</strong>.</p>
        </div>
    @endif

    <div class="carte p-4 mb-6 flex flex-wrap items-center justify-between gap-3 text-xs">
        <div>
            <span class="font-bold">Webhook Meta :</span>
            <code class="px-2 py-0.5 rounded bg-fond">{{ $webhookUrl }}</code>
            <span class="muted ml-2">(abonner le champ <code>messages</code> et publier l’app Meta en mode Live pour recevoir tous les messages)</span>
        </div>
        <span class="badge {{ $configure ? 'b-ok' : 'b-neutre' }}">{{ $configure ? 'API connectée' : 'Non configuré' }}</span>
    </div>

    <div class="grid lg:grid-cols-3 gap-6 items-start">
        {{-- Colonne gauche : nouveau message + conversations --}}
        <div class="carte p-5 flex flex-col gap-4">
            <h2 class="text-base m-0">Conversations ({{ $conversations->count() }})</h2>

            <form method="GET" action="{{ route('integrations.whatsapp.index') }}" class="flex gap-2">
                <input name="numero" value="{{ $numeroActif }}" placeholder="Numéro (ex. 22507...)" class="saisie flex-1 text-sm">
                <button class="btn btn-noir btn-sm">Ouvrir</button>
            </form>

            <div class="flex flex-col gap-2 max-h-[460px] overflow-y-auto">
                @forelse($conversations as $conv)
                    <a href="{{ route('integrations.whatsapp.index', ['numero' => $conv['numero']]) }}"
                       class="p-3 rounded-xl border transition {{ $numeroActif === $conv['numero'] ? 'border-black bg-fond' : 'border-trait hover:border-black/40' }}">
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <span class="font-bold text-sm truncate">{{ $conv['nom_contact'] }}</span>
                            @if($conv['est_proprietaire'])
                                <span class="badge b-or">Propriétaire</span>
                            @endif
                        </div>
                        <p class="aide m-0 truncate">{{ $conv['apercu'] }}</p>
                        <p class="micro m-0 mt-1 text-gris">{{ $conv['numero'] }} · {{ $conv['date'] }}</p>
                    </a>
                @empty
                    <p class="aide m-0">Aucun message enregistré pour le moment. Saisissez un numéro ci-dessus pour démarrer un envoi.</p>
                @endforelse
            </div>
        </div>

        {{-- Colonne droite : fil + envoi manuel / modèle --}}
        <div class="lg:col-span-2 carte p-5 flex flex-col gap-4">
            <div class="flex items-center justify-between border-b border-trait pb-3">
                <div>
                    <h2 class="text-base m-0">{{ $numeroActif !== '' ? 'Discussion avec '.$numeroActif : 'Nouvel envoi WhatsApp' }}</h2>
                    <p class="aide m-0">Message libre possible dans les 24h après un message reçu ; sinon utilisez un modèle approuvé Meta.</p>
                </div>
            </div>

            <div class="flex flex-col gap-2 max-h-[340px] overflow-y-auto p-3 rounded-xl bg-fond">
                @forelse($messages as $m)
                    <div class="max-w-[80%] p-3 rounded-2xl text-sm {{ $m->direction === 'sortant' ? 'self-end bg-black text-white' : 'self-start bg-white border border-trait' }}">
                        <p class="m-0 whitespace-pre-wrap">{{ $m->contenu }}</p>
                        <p class="m-0 mt-1 text-[11px] opacity-70">{{ $m->direction === 'sortant' ? 'Envoyé' : 'Reçu' }} · {{ ($m->recu_le ?? $m->created_at)?->format('d/m H:i') }}</p>
                    </div>
                @empty
                    <p class="aide m-0">Aucun échange affiché pour ce numéro.</p>
                @endforelse
            </div>

            <form method="POST" action="{{ route('integrations.whatsapp.envoyer') }}" class="flex flex-col gap-3 border-t border-trait pt-4"
                  x-data="{ mode: 'libre' }">
                @csrf
                <div class="grid sm:grid-cols-2 gap-3">
                    <div>
                        <label class="micro block mb-1" for="wa-numero">Numéro destinataire (international)</label>
                        <input id="wa-numero" name="numero" value="{{ old('numero', $numeroActif) }}" placeholder="Ex. 2250700000000" required class="saisie">
                    </div>
                    <div>
                        <label class="micro block mb-1">Type d’envoi</label>
                        <div class="flex gap-2">
                            <button type="button" class="seg flex-1 !min-h-[38px] text-xs" :class="mode === 'libre' && 'actif'" @click="mode = 'libre'">Message libre (24h)</button>
                            <button type="button" class="seg flex-1 !min-h-[38px] text-xs" :class="mode === 'modele' && 'actif'" @click="mode = 'modele'">Modèle Meta</button>
                        </div>
                        <input type="hidden" name="mode" x-model="mode">
                    </div>
                </div>

                <div x-show="mode === 'libre'" class="flex flex-col gap-2">
                    <label class="micro" for="wa-texte">Message</label>
                    <textarea id="wa-texte" name="texte" rows="3" class="saisie" placeholder="Écrivez votre message WhatsApp...">{{ old('texte') }}</textarea>
                </div>

                <div x-show="mode === 'modele'" x-cloak class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label class="micro block mb-1" for="wa-modele">Nom du modèle approuvé</label>
                        <input id="wa-modele" name="modele" value="{{ old('modele', $modeleDefaut ?: 'hello_world') }}" class="saisie">
                    </div>
                    <div>
                        <label class="micro block mb-1" for="wa-langue">Code langue</label>
                        <input id="wa-langue" name="langue" value="{{ old('langue', 'fr') }}" placeholder="fr ou en_US" class="saisie">
                    </div>
                    <div>
                        <label class="micro block mb-1" for="wa-vars">Variables (séparées par |)</label>
                        <input id="wa-vars" name="variables" value="{{ old('variables') }}" placeholder="Ex. Constant | Rappel 10h" class="saisie">
                    </div>
                </div>

                <div class="flex justify-end">
                    <button class="btn btn-or" :disabled="@js(! $configure)"><x-core::icone nom="envoyer" /> Envoyer sur WhatsApp</button>
                </div>
            </form>
        </div>
    </div>
</x-core::layouts.app>
