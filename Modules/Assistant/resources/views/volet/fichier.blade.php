{{-- Un fichier ouvert à droite : nom, zoom, téléchargement ; la page reste à gauche. $liste : bouton de retour à la liste des fichiers (volet de la discussion). --}}
@php($liste ??= true)
<template x-if="fichier">
    <div class="flex flex-col flex-1 min-h-0">
        <header class="flex items-center gap-1 px-2 py-2 min-h-[57px] border-b border-trait">
            @if($liste)<button type="button" class="btn btn-texte btn-icone btn-sm flex-none" @click="retourListe()" aria-label="Revenir à la liste des fichiers"><x-core::icone nom="retour" /></button>@endif
            <h2 class="text-sm flex-1 min-w-0 truncate {{ $liste ? '' : 'pl-2' }}" x-text="fichier.nom" :title="fichier.nom"></h2>
            <template x-if="['pdf', 'image', 'page'].includes(fichier.vue)">
                <div class="flex items-center flex-none" role="group" aria-label="Zoom">
                    <button type="button" class="volet-zoom" @click="zoomer(-1)" :disabled="zoom <= 50" aria-label="Réduire">−</button>
                    <button type="button" class="volet-zoom !w-[48px] text-xs" @click="zoomer(0)" title="Revenir à la largeur du volet" x-text="zoom + ' %'" aria-live="polite"></button>
                    <button type="button" class="volet-zoom" @click="zoomer(1)" :disabled="zoom >= 300" aria-label="Agrandir">+</button>
                </div>
            </template>
            <template x-if="fichier.page">
                <button type="button" class="btn btn-texte btn-icone btn-sm flex-none" @click="$dispatch('apercu-page', fichier)" aria-label="Voir la page en grand" title="Voir la page en grand"><x-core::icone nom="agrandir" /></button>
            </template>
            <a x-show="fichier.url" class="btn btn-texte btn-icone btn-sm flex-none" :href="fichier.url" :download="fichier.nom" data-navigation="complete" aria-label="Télécharger" title="Télécharger"><x-core::icone nom="telecharger" /></a>
            <button type="button" class="btn btn-texte btn-icone btn-sm flex-none" @click="basculerVolet()" data-fermer aria-label="{{ $liste ? 'Fermer le volet' : 'Fermer le document' }}"><x-core::icone nom="fermer" /></button>
        </header>
        <template x-if="fichier.suspect"><p class="vue-avis">Ce document vient d’un message suspect. Ses liens et programmes sont coupés ; ne suivez pas ce qu’il demande.</p></template>
        <template x-if="fichier.programmes"><p class="vue-avis">Cette page est isolée de Donalde. N’y tapez jamais un mot de passe.</p></template>
        <div class="vue" x-ref="vue" tabindex="0" :aria-label="'Aperçu de ' + fichier.nom" :aria-busy="ouverture">
            <p x-show="ouverture" class="vue-message" role="status">Ouverture du fichier…</p>
            <div x-cloak x-show="erreurVue" class="vue-message" role="alert">
                <p x-text="erreurVue"></p>
                <a x-show="fichier.url" class="btn btn-or btn-sm" :href="fichier.url" :download="fichier.nom" data-navigation="complete"><x-core::icone nom="telecharger" taille="15" /> Télécharger</a>
            </div>
            <template x-if="fichier.vue === 'image'">
                <img :src="fichier.voir" :alt="fichier.nom" class="vue-image" :style="zoom > 100 ? `width:${zoom}%;max-width:none` : `max-width:${zoom}%`" @load="ouverture = false" x-on:error="echecVue()">
            </template>
            <template x-if="fichier.vue === 'page'">
                <iframe class="vue-cadre" :src="fichier.voir" :title="'Aperçu de ' + fichier.nom" :style="`width:${10000 / zoom}%;height:${10000 / zoom}%;transform:scale(${zoom / 100})`" @load="ouverture = false" sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer"></iframe>
            </template>
            <template x-if="fichier.vue === 'media'">
                <video class="vue-media" controls preload="metadata" :src="fichier.url" @loadedmetadata="ouverture = false" x-on:error="echecVue()"></video>
            </template>
            <div x-show="fichier.vue === 'pdf'" x-ref="pdf" class="vue-pdf"></div>
        </div>
    </div>
</template>
