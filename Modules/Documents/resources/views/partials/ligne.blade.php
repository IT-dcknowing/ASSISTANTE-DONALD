@php($famille = \Modules\Assistant\Support\TypeFichier::famille($document->nom, (string) $document->mime))
@php($url = route('memoire.documents.fichier', $document))
<article class="document" draggable="true" data-document="{{ $document->id }}">
    <span class="fichier-icone fichier-{{ $famille }}"><x-core::icone :nom="\Modules\Assistant\Support\TypeFichier::icone($famille)" /></span>
    <div class="document-texte">
        <a href="{{ $url }}" class="document-nom" data-sans-prechargement draggable="false">{{ $document->nom }}</a>
        <p class="document-details">
            @if($document->suspect)<span class="badge b-alerte">Suspect</span>@endif
            {{ collect([$dossier ? null : $document->emplacement(), $document->provenance(), $document->arrive_le->translatedFormat('j M, H\hi'), $document->taille ? \Modules\Assistant\Support\TypeFichier::tailleAffichee($document->taille) : null])->filter()->join(' · ') }}
        </p>
        @if($document->objet)<p class="document-objet">{{ $document->objet }}</p>@endif
    </div>
    <div class="document-gestes">
        <a href="{{ $url }}" class="btn btn-noir btn-sm" data-sans-prechargement draggable="false">Ouvrir</a>
        <a href="{{ $url }}" download="{{ $document->nom }}" class="btn btn-blanc btn-sm" data-navigation="complete" data-sans-prechargement draggable="false" aria-label="Télécharger {{ $document->nom }}"><x-core::icone nom="telecharger" taille="15" /> <span class="document-libelle">Télécharger</span></a>
        <button type="button" class="btn btn-texte btn-sm btn-icone" @click="choisir({{ $document->id }}, @js($document->nom))" aria-label="Déplacer {{ $document->nom }}" title="Déplacer"><x-core::icone nom="fleche" taille="16" /></button>
        @if($document->source === \Modules\Documents\Models\Document::GARDE)
            <form method="POST" action="{{ route('memoire.documents.supprimer', $document) }}" data-confirmer="Supprimer définitivement « {{ $document->nom }} » ?">@csrf @method('DELETE')<button class="btn btn-texte btn-sm btn-icone" aria-label="Supprimer {{ $document->nom }}" title="Supprimer"><x-core::icone nom="poubelle" taille="15" /></button></form>
        @endif
    </div>
</article>
