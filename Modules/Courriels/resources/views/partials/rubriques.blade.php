@foreach($rubriques as $r)
    <a href="{{ $r['lien'] }}" class="lien-lateral {{ $r['actif'] ? 'actif' : '' }}" @if($r['actif']) aria-current="page" @endif><x-core::icone :nom="$r['icone']" /><span class="flex-1 min-w-0 truncate">{{ $r['libelle'] }}</span><span class="{{ ($r['fort'] ?? false) ? 'compteur' : 'text-xs opacity-70' }}">{{ $r['nombre'] }}</span></a>
@endforeach
@if($dossiers->isNotEmpty())
    <p class="micro text-gris px-3 pt-3 pb-1.5 mt-2 border-t border-trait">Classés par Donalde</p>
    @foreach($dossiers as $d)
        <a href="{{ $d['lien'] }}" class="lien-lateral {{ $d['actif'] ? 'actif' : '' }}" @if($d['actif']) aria-current="page" @endif><span class="flex-1 min-w-0 truncate">{{ $d['libelle'] }}</span><span class="text-xs opacity-70 whitespace-nowrap">{{ $d['nombre'] }}</span></a>
    @endforeach
@endif
