{{-- Où en est la tâche dans TaskFlow ; rien si elle reste dans Donalde. À inclure partout où une tâche est détaillée. --}}
@php($taskflow = app(\Modules\Taches\Contracts\MiroirTaches::class)->etat($tache))
@if($taskflow)
    <p class="text-sm mb-4 flex flex-wrap items-center gap-2 max-w-3xl">
        <span class="badge {{ $taskflow['relie'] ? 'b-ok' : 'b-contour' }}">TaskFlow</span>
        <span>{{ $taskflow['phrase'] }}</span>
        @if($taskflow['lien'])
            <a href="{{ $taskflow['lien'] }}" target="_blank" rel="noopener noreferrer" class="underline">Ouvrir dans TaskFlow</a>
        @endif
    </p>
@endif
