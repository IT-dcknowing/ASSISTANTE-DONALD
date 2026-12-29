{{-- Document ouvert à droite, sur toutes les pages sauf la discussion qui a son volet (resources/js/lecteur.js). --}}
<div x-data="lecteurDocuments" @donalde-voir.window="recevoir($event.detail)" @keydown.escape.window="$el.querySelector('dialog')?.open || fermer()">
    <aside id="lecteur" x-cloak x-show="fichier" class="lecteur" aria-label="Document ouvert">
        @include('assistant::volet.fichier', ['liste' => false])
    </aside>
    @include('assistant::partials.apercu-page')
</div>
