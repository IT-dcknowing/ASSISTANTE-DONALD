{{-- État réel de la liaison, tel que le dernier contrôle l'a trouvé. --}}
@php
    $liaison = app(\Modules\Integrations\Services\LiaisonTaskFlow::class)->etat();
    $controle = $liaison['controle'];
    $enAttente = \Modules\Integrations\Models\TacheTaskFlow::query()->whereIn('etat', ['a_envoyer', 'a_retirer'])->count();
@endphp
<div class="carte p-6 flex flex-col gap-4" x-show="sous.flow === 'taskflow'">
    <div class="flex items-start gap-3">
        <span class="avatar-carre"><x-core::icone nom="applications" /></span>
        <div class="min-w-0 flex-1">
            <h2 class="text-lg">TASKFLOW</h2>
            <p class="aide">Les tâches du cabinet, l’équipe et le rapport de la semaine.</p>
        </div>
        @switch($liaison['etat'])
            @case('relie') <span class="badge b-ok">Relié</span> @break
            @case('lecture') <span class="badge b-or">Relié, en lecture seule</span> @break
            @case('a_controler') <span class="badge b-contour">À vérifier</span> @break
            @default <span class="badge b-contour">Configuration pas terminée</span>
        @endswitch
    </div>

    @if($liaison['etat'] === 'a_faire')
        <p class="text-sm m-0">Rien à remplir ici. TaskFlow est sur le même serveur que Donalde : une seule commande le relie, dans le terminal du serveur, depuis le dossier de Donalde.</p>
        <pre class="text-xs rounded-xl border border-trait p-3 overflow-x-auto m-0">php artisan donalde:taskflow NUMERO --adresse=https://adresse-de-taskflow</pre>
        <p class="aide m-0">NUMERO est le numéro du propriétaire dans TaskFlow. Donalde trouve le dossier, montre le nom et demande votre accord. En attendant, les tâches restent dans Donalde et partiront ensuite.</p>
    @elseif($liaison['etat'] === 'a_controler')
        <p class="text-sm m-0">Les réglages sont posés. Vérifiez la liaison, ou attendez une minute.</p>
    @elseif($liaison['etat'] === 'en_panne')
        <p class="text-sm m-0">{{ ucfirst($controle['message']) }}.</p>
    @else
        <p class="text-sm m-0">Donalde agit au nom de <strong>{{ $controle['nom'] ?? 'compte inconnu' }}</strong>. {{ $controle['actifs'] }} employés actifs, {{ $controle['ouvertes'] }} tâches ouvertes.</p>
        <p class="aide m-0">Donalde peut : {{ implode(', ', $controle['droits']) }}. Réglé sur le serveur, rien à remplir ici.</p>
    @endif

    @if($enAttente > 0)
        <p class="aide m-0">{{ $enAttente }} {{ $enAttente > 1 ? 'tâches attendent' : 'tâche attend' }} de partir dans TaskFlow.</p>
    @endif

    @if($liaison['etat'] !== 'a_faire')
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="aide">{{ $controle ? 'Vérifié '.\Illuminate\Support\Carbon::parse($controle['le'])->diffForHumans() : '' }}</span>
            <div class="flex gap-2">
                @if($liaison['adresse'])
                    <a href="{{ $liaison['adresse'] }}" target="_blank" rel="noopener noreferrer" class="btn btn-blanc btn-sm">Ouvrir TaskFlow</a>
                @endif
                <form method="POST" action="{{ route('integrations.taskflow.verifier') }}">@csrf<button class="btn btn-noir btn-sm">Vérifier</button></form>
            </div>
        </div>
    @endif
</div>
