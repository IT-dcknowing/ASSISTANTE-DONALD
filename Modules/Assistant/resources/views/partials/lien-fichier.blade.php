{{-- Fichier servi par l'application ($url, $nom, $taille en octets) : un clic l'ouvre à droite, la flèche le télécharge. --}}
@php($famille = \Modules\Assistant\Support\TypeFichier::famille($nom))
<div class="fichier fichier-ouvrable" title="{{ $nom }}">
    <a class="fichier-corps" href="{{ $url }}" data-sans-prechargement>
        <span class="fichier-icone fichier-{{ $famille }}"><x-core::icone :nom="\Modules\Assistant\Support\TypeFichier::icone($famille)" /></span>
        <span class="flex-1 min-w-0">
            <span class="fichier-nom">{{ $nom }}</span>
            <span class="fichier-details">{{ collect([mb_strtoupper(\Modules\Assistant\Support\TypeFichier::extension($nom)), $taille ? \Modules\Assistant\Support\TypeFichier::tailleAffichee((int) $taille) : null])->filter()->join(' · ') }}</span>
        </span>
    </a>
    <a class="fichier-telecharger" href="{{ $url }}" download="{{ $nom }}" data-navigation="complete" data-sans-prechargement aria-label="Télécharger {{ $nom }}" title="Télécharger"><x-core::icone nom="telecharger" taille="17" /></a>
</div>
