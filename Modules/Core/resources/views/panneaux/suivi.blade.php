@can('suivre')
    <section class="carte apparait">
        <div class="flex items-center justify-between gap-3 p-5 {{ $points->isNotEmpty() ? 'border-b border-trait' : '' }}">
            <div>
                <p class="micro">Donalde a relevé</p>
                <h2 class="text-xl mt-1">{{ $points->isEmpty() ? 'Rien n’attend votre retour' : $points->count().' point'.($points->count() > 1 ? 's' : '').' à suivre' }} @if($haut = $points->where('haute', true)->count())<span class="badge b-alerte align-middle ml-1">{{ $haut }} prioritaire{{ $haut > 1 ? 's' : '' }}</span>@endif</h2>
            </div>
            <a href="{{ route('core.suivi') }}" class="btn btn-blanc btn-sm">Tout voir <x-core::icone nom="fleche" taille="15" /></a>
        </div>
        @foreach($points->take(4) as $point)
            @include('core::partials.point', ['compact' => true])
        @endforeach
    </section>
@endcan
