<x-core::layouts.app titre="Notifications">
    <x-core::titre surtitre="Notifications" titre="Ce que Donalde vous a signalé">
        <x-slot:actions>
            @can('suivre')<a href="{{ route('core.alertes') }}" class="btn btn-or btn-sm"><x-core::icone nom="telephone" /> Alertes sur mes appareils</a>@endcan
            <form method="POST" action="{{ route('core.notifications.lues') }}">@csrf<button class="btn btn-blanc btn-sm"><x-core::icone nom="check" /> Tout marquer comme lu</button></form>
        </x-slot:actions>
    </x-core::titre>
    <div class="carte">
        @forelse($notifications as $notification)
            {{-- Un lien de reconnexion part chez Google : pas de navigation sans rechargement. --}}
            <a href="{{ $notification->data['lien'] ?? '#' }}" @if(str_contains($notification->data['lien'] ?? '', '/reconnecter/')) data-navigation="complete" @endif class="ligne no-underline text-black hover:bg-or-pale">
                <span class="feu {{ $notification->read_at ? 'bg-trait' : 'feu-orange' }}"></span>
                <span class="flex-1 min-w-0">
                    <span class="font-bold block">{{ $notification->data['titre'] ?? 'Notification' }}</span>
                    <span class="text-sm muted block line-clamp-2">{{ $notification->data['resume'] ?? $notification->data['message'] ?? '' }}</span>
                </span>
                <span class="aide">{{ $notification->created_at->diffForHumans() }}</span>
            </a>
        @empty
            <x-core::vide icone="cloche" texte="Aucune notification." />
        @endforelse
    </div>
    <div class="mt-4">{{ $notifications->links() }}</div>
</x-core::layouts.app>
