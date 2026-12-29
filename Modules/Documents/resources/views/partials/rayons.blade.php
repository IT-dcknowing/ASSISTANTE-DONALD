{{-- Espaces du rangement, à gauche. Un document s'y dépose. $espace, $nombres, $drives ; $page : documents | drive --}}
<nav class="memoire-rayons" aria-label="Espaces">
    <a href="{{ route('memoire.documents.index') }}" class="rayon {{ $page === 'documents' && ! $espace ? 'actif' : '' }}" @if($page === 'documents' && ! $espace) aria-current="page" @endif><x-core::icone nom="dossier" taille="17" /><span>Tous</span><b>{{ $nombres->sum() }}</b></a>
    @foreach(\Modules\Documents\Enums\Espace::cases() as $e)
        <a href="{{ route('memoire.documents.index', ['espace' => $e->value]) }}" class="rayon {{ $espace === $e ? 'actif' : '' }}" @if($espace === $e) aria-current="page" @endif data-cible="{{ $e->value }}"><x-core::icone :nom="$e->icone()" taille="17" /><span>{{ $e->libelle() }}</span><b>{{ $nombres[$e->value] ?? 0 }}</b></a>
    @endforeach
    @if($drives)
        <a href="{{ route('memoire.documents.drive') }}" class="rayon {{ $page === 'drive' ? 'actif' : '' }}" @if($page === 'drive') aria-current="page" @endif><x-core::icone nom="applications" taille="17" /><span>Google Drive</span></a>
    @endif
</nav>
