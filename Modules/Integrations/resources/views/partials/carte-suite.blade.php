{{-- État réel de la liaison d'une application reliée par son dossier. Le détail est dans « Applications reliées ». --}}
@php
    $fiche = app(\Modules\Integrations\Services\CatalogueSuite::class)->toutes()[$cleSuite];
    $liaison = app(\Modules\Integrations\Services\LiaisonSuite::class)->etat($cleSuite);
@endphp
<div class="carte p-6 flex flex-col gap-4" x-show="sous.flow === '{{ $cleSuite }}'">
    <div class="flex items-start gap-3">
        <span class="avatar-carre"><x-core::icone nom="applications" /></span>
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-lg">{{ $fiche['nom'] }}</h2>
                @include('integrations::partials.badge-liaison', ['etat' => $liaison['etat']])
            </div>
            <p class="aide">{{ $fiche['role'] }}.</p>
        </div>
    </div>
    @if($liaison['etat'] === 'relie')
        <p class="text-sm m-0">Donalde agit au nom de <strong>{{ $liaison['controle']['nom'] }}</strong>.</p>
    @elseif($liaison['etat'] === 'en_panne')
        <p class="text-sm m-0">{{ ucfirst($liaison['controle']['message']) }}.</p>
    @else
        <p class="text-sm m-0">Rien à remplir ici. L’application est sur le même serveur que Donalde : une seule commande la relie.</p>
    @endif
    <div class="flex justify-end">
        <a href="{{ route('admin.applications', ['section' => $cleSuite]) }}" class="btn btn-blanc btn-sm">Voir le détail et la commande</a>
    </div>
</div>
