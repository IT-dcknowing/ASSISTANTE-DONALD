<x-core::layouts.app titre="Réunions">
    <x-core::titre surtitre="Réunions" titre="Donalde assiste à vos réunions" sous="Elle écoute pendant toute la réunion, même une journée entière, puis rédige le compte rendu : points abordés, décisions, actions, points en suspens." />

    @if($enCours)
        <a href="{{ route('reunions.show', $enCours) }}" class="carte p-5 mb-6 flex flex-wrap items-center gap-3 no-underline text-black hover:bg-or-pale">
            <span class="feu feu-vert"></span>
            <div class="flex-1 min-w-0">
                <b class="block truncate">{{ $enCours->titre }}</b>
                <span class="aide">En cours depuis {{ $enCours->debut_at->format('H\hi') }} ({{ $enCours->duree() }})</span>
            </div>
            <span class="btn btn-or btn-sm">Rejoindre <x-core::icone nom="fleche" taille="15" /></span>
        </a>
    @else
        <form method="POST" action="{{ route('reunions.store') }}" class="carte p-6 mb-6">
            @csrf
            <div class="grid md:grid-cols-[2fr_1fr] gap-4">
                <x-core::champ nom="titre" libelle="Réunion" placeholder="ex. Point mensuel du cabinet" maxlength="150" requis />
                <x-core::champ nom="pole" libelle="Pôle" :options="\Modules\Core\Enums\Pole::options()" valeur="cabinet" requis />
                <div class="md:col-span-2">
                    <x-core::champ nom="participants" libelle="Participants" placeholder="ex. Constant, Awa (comptable), M. Koné (client)" maxlength="1000" aide="Facultatif : aide Donalde à attribuer les actions." />
                </div>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3 mt-5">
                <p class="aide max-w-xl">
                    @if($modeServeur)
                        Transcription renforcée : le navigateur transcrit en direct et l’audio est aussi transcrit par le serveur, minute par minute (fichiers supprimés ensuite).
                    @else
                        Transcription par le navigateur (Chrome ou Edge). Gardez cette page ouverte et l’appareil branché pendant la réunion.
                    @endif
                    @unless($moteur) Le compte rendu sera rédigé dès que le moteur sera branché. @endunless
                </p>
                <button class="btn btn-or btn-lg"><x-core::icone nom="micro" /> Démarrer l’enregistrement</button>
            </div>
        </form>
    @endif

    <div class="carte">
        @forelse($reunions as $reunion)
            <a href="{{ route('reunions.show', $reunion) }}" class="ligne no-underline text-black hover:bg-or-pale">
                <span class="aide w-24 flex-none">{{ $reunion->debut_at->format('d/m/Y') }}<br>{{ $reunion->debut_at->format('H\hi') }}</span>
                <div class="flex-1 min-w-0">
                    <b class="block truncate">{{ $reunion->titre }}</b>
                    <span class="aide truncate block">{{ $reunion->pole->court() }} · {{ $reunion->duree() }}@if($reunion->participants) · {{ $reunion->participants }}@endif</span>
                </div>
                <span class="badge {{ $reunion->statut->badge() }}">{{ $reunion->statut->libelle() }}</span>
            </a>
        @empty
            <x-core::vide icone="micro" texte="Aucune réunion pour l’instant. Lancez-en une : Donalde prendra les notes." />
        @endforelse
    </div>
    <div class="mt-4">{{ $reunions->links() }}</div>
</x-core::layouts.app>
