{{-- Aperçu d'une page HTML créée ou reçue, ouvert par l'événement « apercu-page ». La page est isolée : ni session, ni données de Donalde (EnTetesSecurite). --}}
<dialog class="apercu-page" x-data="{ page: null, etroit: false }" aria-label="Aperçu de la page"
    @apercu-page.window="page = $event.detail; etroit = false; $el.showModal()" @close="page = null">
    <div class="apercu-page-barre">
        <span class="fichier-nom flex-1 min-w-0" x-text="page?.nom"></span>
        <button type="button" class="btn btn-blanc btn-sm hidden sm:inline-flex" @click="etroit = !etroit" :aria-pressed="etroit"><x-core::icone nom="telephone" taille="16" /> <span x-text="etroit ? 'Voir en grand' : 'Voir comme sur téléphone'"></span></button>
        <a class="btn btn-or btn-sm" :href="page?.url" :download="page?.nom" data-navigation="complete" aria-label="Télécharger la page"><x-core::icone nom="telecharger" taille="16" /> <span class="hidden sm:inline">Télécharger</span></a>
        <button type="button" class="btn btn-blanc btn-icone btn-sm" @click="$root.close()" aria-label="Fermer l’aperçu"><x-core::icone nom="fermer" taille="16" /></button>
    </div>
    <template x-if="page">
        <iframe class="apercu-page-cadre" :class="etroit && 'apercu-page-etroit'" :src="page.page" :title="'Aperçu de ' + page.nom" sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer"></iframe>
    </template>
</dialog>
