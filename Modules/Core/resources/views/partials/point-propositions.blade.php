@foreach($point->actions as $action)
    @if($action->apercu)
        <details class="mt-2">
            <summary class="aide cursor-pointer">Voir ce que je propose : {{ mb_strtolower($action->libelle) }}</summary>
            <p class="text-sm whitespace-pre-line mt-2 p-3 rounded-xl bg-or-pale">{{ $action->apercu }}</p>
        </details>
    @endif
@endforeach
