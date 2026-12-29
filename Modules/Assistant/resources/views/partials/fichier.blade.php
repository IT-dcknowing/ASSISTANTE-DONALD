{{-- Carte d'un fichier (variable Alpine « fichier ») : un clic l'ouvre dans le volet de droite, la flèche le télécharge. --}}
@php($remis ??= false)
<div class="contents">
    @if($remis)
        <template x-if="fichier.apercu">
            <div class="fichier-visuel">
                <button type="button" @click="$dispatch('donalde-voir', fichier)" :aria-label="'Ouvrir ' + fichier.nom + ' à côté de la discussion'"><img :src="fichier.apercu" alt="" loading="lazy"></button>
                <span><span class="fichier-nom flex-1 min-w-0" x-text="fichier.nom"></span>@include('assistant::partials.fichier-telecharger')</span>
            </div>
        </template>
    @endif
    <template x-if="{{ $remis ? '!fichier.apercu' : 'true' }}">
        <div class="fichier" :class="fichier.vue && 'fichier-ouvrable'" :title="fichier.nom">
            <template x-if="fichier.vue">
                <button type="button" class="fichier-corps" @click="$dispatch('donalde-voir', fichier)" :aria-label="'Ouvrir ' + fichier.nom + ' à côté de la discussion'">@include('assistant::partials.fichier-contenu')</button>
            </template>
            <template x-if="!fichier.vue">
                <a class="fichier-corps" :href="fichier.url" :download="fichier.url && fichier.nom" data-navigation="complete">@include('assistant::partials.fichier-contenu')</a>
            </template>
            <template x-if="fichier.url">@include('assistant::partials.fichier-telecharger')</template>
        </div>
    </template>
</div>
