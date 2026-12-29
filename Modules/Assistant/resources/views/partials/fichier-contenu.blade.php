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
