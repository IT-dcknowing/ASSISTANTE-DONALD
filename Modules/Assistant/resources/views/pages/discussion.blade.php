<x-core::layouts.app titre="Donalde" plein-ecran>
    <div class="flex-1 min-h-0 h-full flex" x-data="voletTaches({ url: @js(route('assistant.volet')) })" :data-volet="!voletOuvert ? 'ferme' : (fichier ? 'fichier' : 'ouvert')" data-volet="ferme" @donalde-agent-lance.window="agentLance()" @donalde-voir.window="ouvrirFichier($event.detail)" @donalde-fichiers.window="fichiersDiscussion = $event.detail">
    <div class="flex-1 min-w-0 min-h-0 h-full flex"
         x-data="donaldeDiscussion({ urlEnvoyer: @js(route('assistant.envoyer')), urlSuite: @js(route('assistant.suite', ['message' => '__ID__'])), urlVoix: @js(route('assistant.voix')), conversation: @js($conversation?->id), messages: @js($messages), attente: @js($attente), limites: @js($limites) })"
         x-effect="$dispatch('donalde-fichiers', messages.flatMap((m) => (m.fichiers ?? []).filter((f) => f.url).map((f) => ({ ...f }))).reverse())">

        {{-- Historique des discussions (à gauche, comme dans Claude) --}}
        <div x-cloak x-show="listeOuverte" class="fixed inset-0 z-40 bg-black/40 sans-liste" @click="listeOuverte = false"></div>
        <aside class="discussions-liste" :class="listeOuverte && 'ouverte'" aria-label="Discussions" @keydown.escape="listeOuverte = false">
            <div class="p-3 flex items-center gap-2">
                <a href="{{ route('assistant.index') }}" class="btn btn-noir flex-1"><x-core::icone nom="plus" /> Nouvelle discussion</a>
                <button type="button" class="btn btn-texte btn-icone sans-liste" @click="listeOuverte = false" aria-label="Fermer la liste"><x-core::icone nom="fermer" /></button>
            </div>
            <div class="flex-1 overflow-y-auto px-2 pb-4" x-data="listeDiscussions({ urlListe: @js(route('assistant.liste')), urlRanger: @js(route('assistant.groupes.ranger', ['conversation' => 0])), ouverte: @js($conversation?->id) })"
                 @donalde-nouvelle-discussion.window="actualiser($event.detail)" @submit="envoyer($event)" @dragstart="prendre($event)" @dragover="survolerGroupe($event)" @dragleave="quitterGroupe($event)" @drop="lacher($event)" @dragend="cible = null">
                @can('gerer-conversations')
                    <div class="flex items-center justify-between pl-3 pr-0.5 mt-1">
                        <p class="micro">Groupes</p>
                        <button type="button" class="discussion-points" @click="nouveauGroupe()" aria-label="Nouveau groupe" title="Nouveau groupe"><x-core::icone nom="plus" taille="16" /></button>
                    </div>
                    <form x-cloak x-show="creation" method="POST" action="{{ route('assistant.groupes.creer') }}" data-liste class="flex items-center gap-1 px-1 pb-2" @keydown.escape.stop="creation = false">
                        @csrf
                        <input type="hidden" name="conversation" :value="aRanger" :disabled="aRanger === null">
                        <label class="sr-only" for="nouveau-groupe">Nom du groupe</label>
                        <input id="nouveau-groupe" x-ref="nomGroupe" name="nom" maxlength="60" required placeholder="Nom du groupe" class="saisie !min-h-[36px] !px-3 text-sm">
                        <button class="btn btn-noir btn-sm btn-icone" aria-label="Créer le groupe"><x-core::icone nom="check" taille="15" /></button>
                        <button type="button" class="btn btn-texte btn-sm btn-icone" @click="creation = false" aria-label="Annuler"><x-core::icone nom="fermer" taille="15" /></button>
                    </form>
                @endcan
                <p x-cloak x-show="erreurListe" x-text="erreurListe" class="text-sm text-alerte px-3 pb-2" role="alert"></p>
                <div x-ref="liste">@include('assistant::partials.liste', $liste)</div>
            </div>
        </aside>

        {{-- Discussion --}}
        <section class="flex-1 min-w-0 min-h-0 h-full flex flex-col relative bg-white"
                 @dragenter="survoler($event, 1)" @dragover="$event.dataTransfer?.types?.includes('Files') && $event.preventDefault()" @dragleave="survoler($event, -1)" @drop.prevent="deposer($event)">
            <div x-cloak x-show="depot" class="zone-depot"><x-core::icone nom="trombone" taille="28" /> Déposez vos fichiers ici</div>
            <header class="flex items-center gap-2 px-3 md:px-5 py-2 border-b border-trait bg-white/70">
                <button type="button" class="btn btn-texte btn-icone sans-liste" @click="listeOuverte = true" aria-label="Voir les discussions"><x-core::icone nom="menu" /></button>
                @php($photoDonald = \Modules\Core\Models\Setting::lire('donald.avatar_chemin'))
                @if($photoDonald)
                    <img src="{{ route('core.profil.photo', 'donald') }}?v={{ md5((string) $photoDonald) }}" alt="Donalde" class="w-9 h-9 rounded-full object-cover border border-or flex-none">
                @else
                    <span class="avatar !w-9 !h-9 lingot flex-none"><x-core::icone nom="donalde" taille="16" /></span>
                @endif
                <div class="flex-1 min-w-0">
                    <p class="font-display font-extrabold leading-tight truncate m-0">{{ $conversation?->titre ?? 'Donalde' }}</p>
                    <p class="aide flex items-center gap-1.5 m-0">
                        <span class="feu flex-none {{ $moteurPret ? 'feu-vert' : 'feu-orange' }}"></span>
                        <span class="truncate">{{ $moteurPret ? 'Prête' : 'Moteur à brancher (clé API)' }} · {{ $voixClonee ? 'voix clonée' : 'voix du navigateur' }}</span>
                    </p>
                </div>
                <button type="button" class="btn btn-texte btn-icone" @click="basculerVoix()" :aria-label="voixActive ? 'Couper la voix de Donalde' : 'Activer la voix de Donalde'" :title="voixActive ? 'Donalde lit ses réponses à voix haute' : 'Donalde ne parle pas'">
                    <template x-if="voixActive"><x-core::icone nom="son" /></template>
                    <template x-if="!voixActive"><x-core::icone nom="muet" /></template>
                </button>
                <a href="{{ route('assistant.index') }}" class="btn btn-texte btn-icone sans-liste" aria-label="Nouvelle discussion"><x-core::icone nom="plus" /></a>
                <button type="button" class="btn btn-blanc btn-sm !px-3 relative" @click="basculerVolet()" x-ref="boutonVolet" :aria-expanded="voletOuvert" aria-controls="volet" :aria-label="libelleBouton()" title="Tâches et agents">
                    <x-core::icone nom="volet" /><span class="hidden sm:inline">Tâches</span>
                    <span x-cloak x-show="compteurs.agents > 0" class="compteur" x-text="compteurs.agents"></span>
                </button>
            </header>

            <div class="flex-1 min-h-0 overflow-y-auto" x-ref="fil" @scroll.passive="suivreDefilement()">
                <div class="max-w-3xl mx-auto px-4 md:px-6 py-6 flex flex-col gap-4 min-h-full">
                    <template x-if="messages.length === 0">
                        <div class="m-auto text-center max-w-md flex flex-col items-center gap-4 py-8">
                            <span class="script text-6xl">Donalde</span>
                            <p class="muted">{{ $salutation }}</p>
                            <div class="flex flex-wrap justify-center gap-2">
                                @foreach($suggestions as $suggestion)
                                    <button type="button" class="seg max-w-full whitespace-normal text-left h-auto py-2" @click="envoyer(@js($suggestion))">{{ $suggestion }}</button>
                                @endforeach
                            </div>
                        </div>
                    </template>

                    <template x-for="(message, index) in messages" :key="index">
                        <div class="flex flex-col gap-2.5" :class="message.role === 'user' ? 'items-end' : 'items-start'">
                            <template x-if="message.role === 'user' && message.fichiers?.length">
                                <div class="fichiers-grille justify-end">
                                    <template x-for="(fichier, i) in message.fichiers" :key="i">@include('assistant::partials.fichier')</template>
                                </div>
                            </template>
                            <template x-if="message.role === 'user' && message.contenu">
                                <div class="bulle bulle-moi" x-text="message.contenu"></div>
                            </template>
                            <template x-if="message.role === 'assistant' && message.reflexion">
                                <div class="reflexion" x-data="{ ouverte: false }">
                                    <button type="button" class="reflexion-bouton" @click="ouverte = !ouverte" :aria-expanded="ouverte" :aria-controls="'reflexion-' + index">
                                        <span x-text="titreReflexion(message.reflexion.secondes)"></span><span class="sr-only">, voir le détail</span>
                                        <span class="reflexion-chevron" :class="ouverte && 'ouvert'" aria-hidden="true"><x-core::icone nom="chevron" taille="14" /></span>
                                    </button>
                                    <ol x-cloak x-show="ouverte" class="reflexion-fil" :id="'reflexion-' + index" aria-label="Réflexion de Donalde">
                                        @include('assistant::partials.reflexion', ['lignes' => 'message.reflexion.lignes'])
                                    </ol>
                                </div>
                            </template>
                            <template x-if="message.role === 'assistant' && message.html">
                                <div class="reponse" x-html="message.html"></div>
                            </template>
                            <template x-if="message.role === 'assistant' && !message.html">
                                <div class="reponse whitespace-pre-wrap" x-text="message.contenu"></div>
                            </template>
                            <template x-if="message.role === 'assistant' && message.fichiers?.length">
                                <div class="fichiers-grille">
                                    <template x-for="(fichier, i) in message.fichiers" :key="i">@include('assistant::partials.fichier', ['remis' => true])</template>
                                </div>
                            </template>
                            <template x-if="actionsVisibles(message).length">
                                <div class="flex flex-col gap-1.5 max-w-full">
                                    <template x-for="action in actionsVisibles(message)">
                                        <div class="flex flex-wrap items-center gap-2 text-xs">
                                            <span class="badge whitespace-normal rounded-xl" :class="action.ok ? 'b-ok' : 'b-attention'">
                                                <span x-text="action.ok ? '✓' : '!'"></span><span x-text="action.resume || (action.ok ? 'Fait' : 'Une étape n’a pas abouti')"></span>
                                            </span>
                                            <template x-if="action.lien"><a :href="action.lien" class="font-bold underline decoration-or decoration-2 underline-offset-2">Voir</a></template>
                                            <template x-for="bouton in action.boutons"><a :href="bouton.url" target="_blank" rel="noopener" class="btn btn-noir btn-sm" x-text="bouton.libelle"></a></template>
                                        </div>
                                    </template>
                                </div>
                            </template>
                            <template x-if="message.role === 'assistant'">
                                <div class="flex items-center gap-4">
                                    <button type="button" class="aide inline-flex items-center gap-1 hover:text-black" @click="copier(message, index)"><x-core::icone nom="copier" taille="13" /> <span x-text="copie === index ? 'Copié' : 'Copier'"></span></button>
                                    <button type="button" class="aide inline-flex items-center gap-1 hover:text-black" @click="relire(message.contenu)"><x-core::icone nom="son" taille="13" /> Écouter</button>
                                </div>
                            </template>
                        </div>
                    </template>

                    {{-- Pendant la préparation : seule l'étape est annoncée aux lecteurs d'écran, le fil se lit à la demande. --}}
                    <div x-cloak x-show="envoiEnCours" class="reflexion">
                        <p class="flex items-center gap-2.5 text-sm m-0">
                            <span class="onde text-or-brun" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
                            <span x-text="etape" role="status"></span><span class="aide" x-text="duree()"></span>
                        </p>
                        <ol x-show="fil.length > 0" class="reflexion-fil reflexion-vive" x-ref="reflexion" @scroll.passive="suivreReflexion($event)" tabindex="0" aria-label="Ce que Donalde comprend et vérifie">
                            @include('assistant::partials.reflexion', ['lignes' => 'fil', 'vive' => true])
                        </ol>
                    </div>
                </div>
            </div>

            {{-- Zone de saisie, en bas, comme dans Claude --}}
            <div class="px-3 md:px-6 pb-6 md:pb-5 pt-1 [.clavier-ouvert_&]:pb-2">
                <div class="max-w-3xl mx-auto">
                    <p x-cloak x-show="erreurEnvoi" x-text="erreurEnvoi" class="text-sm text-alerte mb-2 px-1" role="alert"></p>
                    <p x-cloak x-show="erreurMicro" x-text="erreurMicro" class="text-sm text-alerte mb-2 px-1" role="alert"></p>
                    <form class="composeur" :class="ecoute && 'ecoute'" @submit.prevent="envoyer()">
                        <input type="file" multiple accept="*/*" class="hidden" x-ref="fichiers" @change="ajouterFichiers($event)">
                        <div x-show="fichiers.length > 0" x-cloak class="fichiers-grille pb-1">
                            <template x-for="(fichier, index) in fichiers" :key="fichier.nom + index">
                                <div class="relative">
                                    @include('assistant::partials.fichier')
                                    <button type="button" class="fichier-retirer" @click="retirerFichier(index)" :aria-label="'Retirer ' + fichier.nom"><x-core::icone nom="fermer" taille="12" /></button>
                                </div>
                            </template>
                        </div>
                        <label for="saisie-donald" class="sr-only">Message à Donalde</label>
                        <textarea id="saisie-donald" x-model="saisie" rows="2" class="composeur-saisie" maxlength="4000"
                                  :placeholder="ecoute ? (mainsLibres ? 'Mains libres actif : parlez, le message part après 2s de silence…' : 'Parlez : le texte s’écrit ici…') : 'Écrivez ou dictez à Donalde…'"
                                  x-effect="saisie; $nextTick(() => ajuster($el))"
                                  @paste="coller($event)"
                                  @keydown.enter="toucheEntree($event)"></textarea>
                        <div class="flex items-center gap-2">
                            <button type="button" class="btn btn-blanc btn-icone !w-11 !h-11 flex-none" @click="$refs.fichiers.click()" aria-label="Joindre des fichiers" title="Joindre des fichiers : PDF, Word, Excel, PowerPoint, images, audio, zip…">
                                <x-core::icone nom="trombone" />
                            </button>
                            <template x-if="micro">
                                <button type="button" class="micro-btn !w-11 !h-11 flex-none" :class="ecoute && !mainsLibres && 'ecoute'" @click="dicter()"
                                        :aria-label="ecoute && !mainsLibres ? 'Arrêter la dictée' : 'Dicter un message'" :title="ecoute && !mainsLibres ? 'Arrêter la dictée' : 'Dicter : le texte s’écrit dans le message, vous l’envoyez vous-même'"
                                        :aria-pressed="ecoute && !mainsLibres">
                                    <span x-show="!(ecoute && !mainsLibres)"><x-core::icone nom="micro" /></span>
                                    <span x-cloak x-show="ecoute && !mainsLibres"><x-core::icone nom="stop" /></span>
                                </button>
                            </template>
                            <template x-if="micro">
                                <button type="button" class="seg !min-h-[32px] text-xs" :class="mainsLibres && 'actif'" @click="basculerMainsLibres()" :aria-pressed="mainsLibres"
                                        title="Mode conversation : chaque phrase s’écrit dans le champ et part automatiquement après 2 secondes de silence.">
                                    <x-core::icone nom="telephone" taille="14" />
                                    <span class="hidden sm:inline mains-longue" x-text="mainsLibres ? 'Mains libres activé · cliquez pour arrêter' : 'Conversation mains libres'"></span>
                                    <span class="sm:hidden mains-courte" x-text="mainsLibres ? 'Arrêter' : 'Mains libres'"></span>
                                </button>
                            </template>
                            <button class="btn btn-or btn-icone !w-11 !h-11 ml-auto flex-none" :disabled="envoiEnCours || (!saisie.trim() && fichiers.length === 0)" aria-label="Envoyer"><x-core::icone nom="envoyer" /></button>
                        </div>
                    </form>
                </div>
            </div>
        </section>
    </div>
    @include('assistant::volet.volet')
    </div>
    @include('assistant::partials.apercu-page')
</x-core::layouts.app>
