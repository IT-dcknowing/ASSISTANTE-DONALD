<x-core::layouts.app titre="Connexions">
    <x-core::titre surtitre="Système d'information" titre="Connexions" sous="Ce qui est branché à Donalde. Les clés sont gérées par l'administrateur, chiffrées et jamais affichées.">
        <x-slot:actions>@can('administrer')<a href="{{ route('admin.connexions.index') }}" class="btn btn-noir"><x-core::icone nom="cle" /> Gérer les connexions</a>@endcan</x-slot:actions>
    </x-core::titre>
    <div class="grid md:grid-cols-2 gap-4 mb-8">
        @foreach($connexions as $connexion)
            <div class="carte p-5 flex gap-4 items-start">
                <span class="feu {{ $connexion['actif'] ? 'feu-vert' : 'feu-orange' }} mt-2"></span>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 justify-between"><h2 class="text-base">{{ $connexion['nom'] }}</h2><span class="badge {{ $connexion['actif'] ? 'b-ok' : 'b-contour' }}">{{ $connexion['actif'] ? 'Connecté' : 'À configurer' }}</span></div>
                    <p class="aide mt-1">{{ $connexion['role'] }}</p>
                </div>
            </div>
        @endforeach
    </div>
    <div class="carte carte-noire p-5">
        <p class="micro text-or mb-3">Limites assumées</p>
        @foreach($limites as $titre => $texte)
            <p class="mb-2 text-sm"><b class="text-or">{{ $titre }}.</b> {{ $texte }}</p>
        @endforeach
    </div>
</x-core::layouts.app>
