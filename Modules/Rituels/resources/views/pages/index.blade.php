<x-core::layouts.app titre="Rapports">
    <x-core::titre surtitre="Rituels" titre="Briefings et rapports" sous="Le matin : ce qui a été fait hier, les réunions et leurs décisions, le programme et les urgences. Le soir : ce qui est fait, ce qui reste ouvert, ce qui est reporté. Les heures se règlent dans Réglages.">
        <x-slot:actions>
            @foreach(['briefing' => 'soleil', 'relance' => 'message', 'rapport' => 'rapports'] as $cle => $icone)
                <form method="POST" action="{{ route('rituels.lancer') }}">@csrf<input type="hidden" name="type" value="{{ $cle }}"><button class="btn {{ $loop->first ? 'btn-or' : 'btn-blanc' }} btn-sm"><x-core::icone :nom="$icone" taille="15" /> {{ \Modules\Rituels\Models\Rapport::TYPES[$cle] }}</button></form>
            @endforeach
        </x-slot:actions>
    </x-core::titre>
    <div class="flex flex-wrap gap-2 mb-6">
        <a href="{{ route('rituels.index') }}" class="seg {{ $type ? '' : 'actif' }}">Tous</a>
        @foreach(\Modules\Rituels\Models\Rapport::TYPES as $cle => $libelle)
            <a href="{{ route('rituels.index', ['type' => $cle]) }}" class="seg {{ $type === $cle ? 'actif' : '' }}">{{ $libelle }}</a>
        @endforeach
    </div>
    <div class="carte">
        @forelse($rapports as $rapport)
            <a href="{{ $rapport->conversation_id ? route('assistant.index', ['conversation' => $rapport->conversation_id]) : route('rituels.show', $rapport) }}" class="ligne no-underline text-black hover:bg-or-pale">
                <span class="grid place-items-center w-10 h-10 rounded-xl {{ $rapport->type === 'briefing' ? 'bg-or border border-black' : ($rapport->type === 'rapport' ? 'lingot' : 'border border-trait') }}"><x-core::icone :nom="['briefing' => 'soleil', 'relance' => 'message', 'rapport' => 'rapports', 'preparation' => 'agenda'][$rapport->type] ?? 'rapports'" /></span>
                <span class="flex-1 min-w-0"><b class="block truncate">{{ $rapport->titre }}</b><span class="aide block truncate">{{ $rapport->introduction }}</span></span>
                @if($rapport->aDesAlertes())<span class="badge b-alerte">Alerte</span>@endif
                <span class="aide hidden sm:block">{{ $rapport->created_at->format('H\hi') }}</span>
            </a>
        @empty
            <x-core::vide icone="rapports" texte="Aucun rapport. Le planificateur les produira automatiquement ; vous pouvez aussi en lancer un." />
        @endforelse
    </div>
    <div class="mt-4">{{ $rapports->links() }}</div>
</x-core::layouts.app>
