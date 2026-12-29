<x-core::layouts.app :titre="$rapport->titre">
    <a href="{{ route('rituels.index') }}" class="btn btn-texte btn-sm mb-4"><x-core::icone nom="retour" /> Rapports</a>
    <div class="grid lg:grid-cols-[1fr_320px] gap-6 items-start">
        <div>
            <x-core::titre :surtitre="\Modules\Rituels\Models\Rapport::TYPES[$rapport->type] ?? $rapport->type" :titre="$rapport->titre" />
            @if($rapport->introduction)
                <div class="carte carte-noire p-5 mb-6 flex gap-3 items-start">
                    <span class="avatar lingot flex-none"><x-core::icone nom="donalde" taille="16" /></span>
                    <p class="text-[15px]">{{ $rapport->introduction }}</p>
                </div>
            @endif
            @include('rituels::partials.rubriques')
        </div>
        <aside class="carte p-5 flex flex-col gap-3">
            <p class="micro">Agir</p>
            <a href="{{ route('taches.index', ['vue' => 'jour']) }}" class="btn btn-blanc"><x-core::icone nom="tache" /> Mettre à jour les tâches</a>
            <a href="{{ route('assistant.index') }}" class="btn btn-or"><x-core::icone nom="micro" /> En parler à Donalde</a>
        </aside>
    </div>
</x-core::layouts.app>
