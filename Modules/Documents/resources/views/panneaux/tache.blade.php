{{-- Documents du courriel d'où vient la tâche. $courriel, $documents --}}
@if($courriel)
    <section class="carte p-5" aria-label="Courriel et documents">
        <h2 class="font-bold !font-sans text-base !tracking-normal mb-3">{{ $documents->isEmpty() ? 'Le mail' : 'Le mail et ses documents' }}</h2>
        <a href="{{ route('courriels.show', $courriel) }}" class="block text-black underline [overflow-wrap:anywhere]">{{ $courriel->sujet ?: 'Sans objet' }}</a>
        <p class="muted text-sm">{{ $courriel->expediteur() }}, {{ $courriel->recu_le?->translatedFormat('j F à H\hi') }}</p>
        @if($documents->isNotEmpty())
            <div class="grid gap-2 mt-3">
                @foreach($documents as $document)
                    @include('assistant::partials.lien-fichier', ['url' => route('memoire.documents.fichier', $document), 'nom' => $document->nom, 'taille' => $document->taille])
                @endforeach
            </div>
        @endif
    </section>
@endif
