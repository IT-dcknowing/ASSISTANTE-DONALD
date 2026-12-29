{{-- Fil de la réflexion de Donalde. $lignes : expression Alpine de la liste ; $vive : la réponse est encore en préparation. --}}
<template x-for="(ligne, rang) in {{ $lignes }}" :key="rang">
    <li :class="ligne.type === 'geste' ? 'reflexion-geste' : 'reflexion-pensee'" @if($vive ?? false) x-show="!(ligne.type === 'geste' && ligne.texte === etape && rang === {{ $lignes }}.length - 1)" @endif x-text="ligne.texte"></li>
</template>
