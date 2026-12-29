{{-- Volet de droite : agents et tâches, à côté de la discussion qui reste en place (resources/js/volet.js). --}}
<div x-cloak x-show="voletOuvert" class="fixed inset-0 z-40 bg-black/40 xl:hidden" :class="fichier && 'lg:hidden'" @click="basculerVolet()"></div>
<aside id="volet" x-cloak x-show="voletOuvert" class="volet" :class="{ ouvert: voletOuvert, 'volet-fichier': fichier }" aria-label="Tâches et agents" @submit="agir($event)" @keydown.escape="basculerVolet()">
    @include('assistant::volet.fichier')
    <div x-show="!fichier" class="flex flex-col flex-1 min-h-0">
    <header class="flex items-center gap-2 pl-4 pr-2 py-2 min-h-[57px] border-b border-trait">
        <h2 class="text-base flex-1">Tâches et agents</h2>
        <button type="button" class="btn btn-texte btn-icone btn-sm" @click="ouvrirRecherche()" :aria-expanded="chercher" aria-label="Rechercher dans le volet"><x-core::icone nom="recherche" /></button>
        <button type="button" class="btn btn-texte btn-icone btn-sm" @click="basculerVolet()" aria-label="Fermer le volet"><x-core::icone nom="fermer" /></button>
    </header>

    <div class="px-3 pt-3 flex flex-col gap-3">
        <div class="flex gap-0.5" role="group" aria-label="Ce que montre le volet">
            <button type="button" class="volet-onglet" :class="onglet === 'cours' && 'actif'" :aria-pressed="onglet === 'cours'" @click="choisir('cours')">En cours</button>
            @can('suivre')
                <button type="button" class="volet-onglet" :class="onglet === 'suggerees' && 'actif'" :aria-pressed="onglet === 'suggerees'" @click="choisir('suggerees')">Suggérées <span x-cloak x-show="compteurs.suggerees > 0" class="volet-nombre" x-text="compteurs.suggerees"></span></button>
                <button type="button" class="volet-onglet" :class="onglet === 'planifiees' && 'actif'" :aria-pressed="onglet === 'planifiees'" @click="choisir('planifiees')">Planifiées</button>
            @endcan
            <button type="button" class="volet-onglet" :class="onglet === 'fichiers' && 'actif'" :aria-pressed="onglet === 'fichiers'" @click="choisir('fichiers')">Fichiers <span x-cloak x-show="fichiersDiscussion.length > 0" class="volet-nombre" x-text="fichiersDiscussion.length"></span></button>
        </div>
        <input x-cloak x-show="chercher" x-ref="recherche" x-model="recherche" @input="filtrer()" @keydown.escape.stop="ouvrirRecherche()" type="search" class="saisie !min-h-[40px]" placeholder="Rechercher…" aria-label="Rechercher dans le volet">

        <form x-show="onglet === 'cours'" method="POST" action="{{ route('travaux.store') }}" enctype="multipart/form-data" class="volet-lancer" data-lancement>
            @csrf
            <label for="consigne-agent" class="sr-only">Travail à confier à un agent</label>
            <textarea id="consigne-agent" name="consigne" rows="2" minlength="10" maxlength="20000" required @disabled(! $agentDisponible)
                      placeholder="{{ $agentDisponible ? 'Confiez un travail : un agent s’y met…' : 'Agents indisponibles : clé Claude absente ou agent désactivé.' }}"
                      @keydown.enter="entree($event)"></textarea>
            <p x-cloak x-show="fichiersAgent.length" class="aide truncate" x-text="fichiersAgent.join(', ')"></p>
            <div class="flex items-center gap-1.5">
                <label class="btn btn-texte btn-icone btn-sm cursor-pointer" title="Joindre des fichiers à analyser">
                    <x-core::icone nom="trombone" /><span class="sr-only">Joindre des fichiers à analyser</span>
                    <input type="file" name="fichiers[]" multiple class="sr-only" @disabled(! $agentDisponible) accept="{{ collect((array) config('travaux.fichiers.extensions'))->map(fn ($e) => '.'.$e)->join(',') }}" @change="fichiersAgent = [...$event.target.files].map((f) => f.name)">
                </label>
                <button type="button" class="btn btn-texte btn-icone btn-sm" data-dictee aria-label="Dicter le travail" @disabled(! $agentDisponible)><x-core::icone nom="micro" /></button>
                <button class="btn btn-or btn-sm ml-auto" :disabled="occupe || @js(! $agentDisponible)" @disabled(! $agentDisponible)><x-core::icone nom="eclair" taille="15" /> Lancer</button>
            </div>
        </form>
    </div>

    <p x-cloak x-show="annonce.texte" class="volet-annonce" :class="annonce.ok ? 't-ok' : 't-alerte'" role="status">
        <span x-text="annonce.texte"></span>
        <template x-if="annonce.lien"><a :href="annonce.lien" class="font-bold underline">Ouvrir</a></template>
    </p>

    <div x-cloak x-show="onglet === 'fichiers'" class="flex-1 min-h-0 overflow-y-auto pb-6 mt-3 px-3 flex flex-col gap-2 volet-fichiers">
        <template x-for="(fichier, i) in fichiersTrouves()" :key="fichier.url ?? i">@include('assistant::partials.fichier')</template>
        <p x-show="fichiersTrouves().length === 0" class="aide px-1" x-text="recherche ? 'Aucun fichier de ce nom.' : 'Les fichiers envoyés et reçus dans cette discussion se retrouvent ici.'"></p>
    </div>
    <div x-show="onglet !== 'fichiers'" class="flex-1 min-h-0 overflow-y-auto pb-6 mt-3" x-ref="volet" @click="voirDepuis($event)" @toggle.capture="retenir($event)" :aria-busy="chargement">
        <p class="aide px-4">Un instant…</p>
    </div>
    </div>
</aside>
