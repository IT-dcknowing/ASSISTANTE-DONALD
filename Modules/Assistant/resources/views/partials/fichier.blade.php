{{-- Carte d'un fichier (variable Alpine « fichier ») : icône ou miniature, nom, type et taille. --}}
@php($remis ??= false)
<div :class="fichier.page ? 'fichier-page' : 'contents'">
    @if($remis)
        <template x-if="fichier.apercu">
            <a class="fichier-visuel" :href="fichier.url" :download="fichier.nom" data-navigation="complete">
                <img :src="fichier.apercu" :alt="fichier.nom" loading="lazy">
                <span><span class="fichier-nom flex-1 min-w-0" x-text="fichier.nom"></span><x-core::icone nom="telecharger" taille="16" /></span>
            </a>
        </template>
    @endif
    <template x-if="{{ $remis ? '!fichier.apercu' : 'true' }}">
        <a class="fichier" :href="fichier.url" :download="fichier.url && fichier.nom" :title="fichier.nom" data-navigation="complete">
            <span class="fichier-icone" :class="'fichier-' + fichier.famille">
                <template x-if="fichier.apercu"><img :src="fichier.apercu" alt="" loading="lazy"></template>
                <template x-if="!fichier.apercu && fichier.famille === 'image'"><x-core::icone nom="image" /></template>
                <template x-if="!fichier.apercu && ['audio', 'video'].includes(fichier.famille)"><x-core::icone nom="son" /></template>
                <template x-if="!fichier.apercu && fichier.famille === 'tableur'"><x-core::icone nom="tableau" /></template>
                <template x-if="!fichier.apercu && fichier.famille === 'archive'"><x-core::icone nom="dossier" /></template>
                <template x-if="!fichier.apercu && fichier.famille === 'courriel'"><x-core::icone nom="mail" /></template>
                <template x-if="!fichier.apercu && !['image', 'audio', 'video', 'tableur', 'archive', 'courriel'].includes(fichier.famille)"><x-core::icone nom="rapports" /></template>
            </span>
            <span class="flex-1 min-w-0">
                <span class="fichier-nom" x-text="fichier.nom"></span>
                <span class="fichier-details" x-text="[fichier.extension, fichier.taille].filter(Boolean).join(' · ')"></span>
                <template x-if="fichier.probleme"><span class="fichier-details text-alerte" x-text="'Non lu : ' + fichier.probleme"></span></template>
            </span>
            @if($remis)
                <x-core::icone nom="telecharger" taille="18" />
            @endif
        </a>
    </template>
    <template x-if="fichier.page">
        <button type="button" class="btn btn-noir btn-sm" @click="$dispatch('apercu-page', fichier)"><x-core::icone nom="oeil" taille="16" /> Voir la page</button>
    </template>
</div>
