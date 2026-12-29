{{-- Ce que Donalde propose : rien ne se fait sans un clic ici ou un ordre dans la discussion. --}}
<h3 class="volet-titre">Ce que je vous propose <a href="{{ route('core.suivi') }}">Tout voir</a></h3>
@forelse($points->take(30) as $point)
    <div data-recherche="{{ $point->titre }} {{ $point->detail }} {{ $point->domaine }}">
        @include('core::partials.point')
    </div>
@empty
    <p class="aide px-4 pb-3">Rien n’attend votre retour. Les prochaines propositions arrivent ici.</p>
@endforelse
