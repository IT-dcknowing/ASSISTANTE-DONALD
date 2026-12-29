<x-core::layouts.app :titre="$reunion->titre">
    <div x-data="reunionDirecte({
            reunion: @js($configuration),
            derniers: @js($derniersSegments->map(fn ($s) => ['texte' => $s->texte, 'debut' => $s->debut_seconde])),
            demarrer: @js((bool) session('demarrer')),
         })" class="flex flex-col gap-4">
        <x-core::titre surtitre="Réunion" :titre="$reunion->titre" :sous="$reunion->pole->libelle().($reunion->participants ? ' · '.$reunion->participants : '')" />

        {{-- Commandes : un seul gros bouton à la fois, toujours avec un libellé --}}
        <section class="carte p-5 md:p-6 flex flex-col md:flex-row md:items-center gap-4" role="status" aria-live="polite">
            <div class="flex items-center gap-3 flex-1 min-w-0">
                <span class="point-enregistrement !w-3.5 !h-3.5" x-show="$store.reunion.etat === 'ecoute'"></span>
                <span class="feu feu-orange !w-3.5 !h-3.5" x-cloak x-show="$store.reunion.etat === 'pause'"></span>
                <span class="feu !w-3.5 !h-3.5 bg-gris" x-show="['arret', 'erreur', 'fin'].includes($store.reunion.etat)"></span>
                <div class="min-w-0">
                    <p class="font-display font-extrabold text-xl m-0"
                       x-text="{ ecoute: 'Enregistrement en cours', pause: 'En pause', fin: 'Envoi des dernières notes…' }[$store.reunion.etat] || 'Enregistrement arrêté'">Enregistrement arrêté</p>
                    <p class="aide m-0">
                        <span class="font-display font-extrabold text-black tabular-nums" x-text="$store.reunion.duree">00:00:00</span>
                        · <span x-text="$store.reunion.audio ? 'transcription renforcée (navigateur + serveur)' : 'transcription par le navigateur'"></span>
                        <span x-show="$store.reunion.nonEnvoyees > 0" x-text="' · ' + $store.reunion.nonEnvoyees + ' phrase(s) en attente d’envoi'"></span>
                        <span x-show="$store.reunion.nonEnvoyees === 0 && $store.reunion.dernierEnvoi" x-text="' · tout est enregistré (' + $store.reunion.dernierEnvoi + ')'"></span>
                        <span x-show="$store.reunion.morceauxEnAttente > 0" x-text="' · ' + $store.reunion.morceauxEnAttente + ' minute(s) d’audio à envoyer'"></span>
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap gap-3">
                <button type="button" class="btn btn-or btn-lg" x-show="['arret', 'erreur'].includes($store.reunion.etat)" @click="$store.reunion.demarrer()">
                    <x-core::icone nom="micro" /> <span x-text="$store.reunion.phrases.length ? 'Reprendre l’enregistrement' : 'Démarrer l’enregistrement'">Démarrer l’enregistrement</span>
                </button>
                <button type="button" class="btn btn-blanc btn-lg" x-cloak x-show="$store.reunion.etat === 'ecoute'" @click="$store.reunion.pause()">
                    <x-core::icone nom="pause" /> Pause
                </button>
                <button type="button" class="btn btn-or btn-lg" x-cloak x-show="$store.reunion.etat === 'pause'" @click="$store.reunion.reprendre()">
                    <x-core::icone nom="micro" /> Reprendre
                </button>
                <button type="button" class="btn btn-noir btn-lg" x-show="$store.reunion.etat !== 'fin'" @click="$store.reunion.terminer()">
                    <x-core::icone nom="stop" /> Terminer la réunion
                </button>
            </div>
        </section>

        <p x-cloak x-show="$store.reunion.erreur" x-text="$store.reunion.erreur" class="carte p-4 text-alerte font-semibold" role="alert"></p>

        {{-- Transcription en direct, en grand --}}
        <section class="carte flex flex-col h-[calc(100dvh-400px)] min-h-[340px] overflow-hidden">
            <div class="flex-1 overflow-y-auto p-5 md:p-8 flex flex-col gap-3 grille"
                 x-effect="$store.reunion.phrases.length; $store.reunion.provisoire; $nextTick(() => $el.scrollTop = $el.scrollHeight)">
                <template x-if="$store.reunion.phrases.length === 0 && !$store.reunion.provisoire">
                    <div class="m-auto text-center max-w-md flex flex-col items-center gap-3 py-6">
                        <x-core::icone nom="micro" taille="36" />
                        <p class="text-lg font-semibold" x-show="$store.reunion.etat !== 'ecoute'">Cliquez sur « Démarrer l’enregistrement » : ce qui est dit s’écrira ici.</p>
                        <p class="text-lg font-semibold" x-show="$store.reunion.etat === 'ecoute'">Donalde écoute. Parlez : les phrases s’écrivent ici.</p>
                    </div>
                </template>
                <template x-for="(phrase, index) in $store.reunion.phrases" :key="index">
                    <p class="text-lg leading-relaxed m-0"><span class="aide tabular-nums mr-3" x-text="$store.reunion.horodatage(phrase.debut)"></span><span x-text="phrase.texte"></span></p>
                </template>
                <p x-show="$store.reunion.provisoire" class="text-lg leading-relaxed muted italic m-0" x-text="$store.reunion.provisoire"></p>
            </div>
            <p class="aide p-3 border-t border-trait m-0">
                Vous pouvez changer de page : l’enregistrement continue (pastille « Réunion en cours » en haut de l’écran). Gardez l’onglet ouvert et l’appareil branché.
                <a href="{{ route('reunions.transcription', $reunion) }}" class="underline">Voir toute la transcription</a>
            </p>
        </section>
    </div>
</x-core::layouts.app>
