<x-core::layouts.app titre="À suivre">
    <x-core::titre surtitre="Suivi de Donalde" titre="À suivre" sous="Tout ce qui attend un geste de votre part, du plus pressé au moins pressé, avec la prochaine étape que je propose. Rien ne se fait sans votre clic ou votre ordre dans la discussion.">
        <x-slot:actions><a href="{{ route('core.reglages') }}" class="btn btn-blanc btn-sm"><x-core::icone nom="horloge" taille="15" /> Heures des rappels</a></x-slot:actions>
    </x-core::titre>

    <div class="grid gap-6">
        @forelse($points as $domaine => $liste)
            <section class="carte">
                <header class="p-5 border-b border-trait flex items-center justify-between gap-3">
                    <h2 class="text-lg">{{ $domaine }}</h2>
                    <span class="badge">{{ $liste->count() }}</span>
                </header>
                @foreach($liste as $point)
                    @include('core::partials.point')
                @endforeach
            </section>
        @empty
            <div class="carte"><x-core::vide icone="check" texte="Rien n’attend votre retour. Je vous préviens dès que quelque chose bouge." /></div>
        @endforelse

        @if($reportes->isNotEmpty())
            <details class="carte">
                <summary class="p-5 cursor-pointer font-semibold">Pour plus tard ({{ $reportes->count() }})</summary>
                @foreach($reportes as $point)
                    @include('core::partials.point')
                @endforeach
            </details>
        @endif
    </div>
</x-core::layouts.app>
