{{-- Les deux parties de la Mémoire. $actif : savoir | documents --}}
@if(Route::has('memoire.documents.index') && Gate::allows('gerer-documents'))
    <nav class="onglets-memoire" aria-label="Parties de la mémoire">
        <a href="{{ route('memoire.index') }}" class="{{ $actif === 'savoir' ? 'actif' : '' }}" @if($actif === 'savoir') aria-current="page" @endif><x-core::icone nom="journal" taille="17" /> Ce que Donalde sait</a>
        <a href="{{ route('memoire.documents.index') }}" class="{{ $actif === 'documents' ? 'actif' : '' }}" @if($actif === 'documents') aria-current="page" @endif><x-core::icone nom="dossier" taille="17" /> Gestion des documents</a>
    </nav>
@endif
