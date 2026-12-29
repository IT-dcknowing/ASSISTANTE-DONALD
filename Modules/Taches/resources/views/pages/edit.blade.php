<x-core::layouts.app titre="Modifier la tâche">
    <a href="{{ route('taches.show', $tache) }}" class="btn btn-texte btn-sm mb-4 -ml-3"><x-core::icone nom="retour" /> La tâche</a>
    <x-core::titre surtitre="Modifier" :titre="$tache->titreCourt()" />
    @include('taches::partials.taskflow')
    <form method="POST" action="{{ route('taches.update', $tache) }}" class="carte p-6 max-w-3xl">
        @csrf @method('PUT')
        @include('taches::partials.formulaire')
        <div class="flex justify-between gap-2 mt-6">
            <button form="supprimer" class="btn btn-texte text-alerte"><x-core::icone nom="poubelle" /> Retirer</button>
            <button class="btn btn-noir"><x-core::icone nom="check" /> Enregistrer</button>
        </div>
    </form>
    <form id="supprimer" method="POST" action="{{ route('taches.destroy', $tache) }}" data-confirmer="Retirer cette tâche ?">@csrf @method('DELETE')</form>
</x-core::layouts.app>
