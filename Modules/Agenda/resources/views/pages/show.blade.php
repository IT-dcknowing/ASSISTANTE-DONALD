@php
    $court = \Modules\Core\Support\TitreCourt::deFiche($evenement->titre);
    $invitation = $evenement->source === \Modules\Agenda\Models\Evenement::SOURCE_INVITATION;
    $reste = $evenement->finEffective()->isPast() ? null : new \Modules\Core\Support\TempsRestant($evenement->debut_at, ! $evenement->toute_journee);
@endphp
<x-core::layouts.app titre="Rendez-vous">
    <div x-data="{ modif: {{ $errors->any() ? 'true' : 'false' }} }">
        <a href="{{ route('agenda.jour', $evenement->debut_at->toDateString()) }}" class="btn btn-texte btn-sm mb-4 -ml-3"><x-core::icone nom="retour" /> {{ ucfirst($evenement->debut_at->translatedFormat('l j F')) }}</a>
        <article class="carte p-5 md:p-7 max-w-3xl" x-show="! modif">
            <div class="flex flex-wrap items-center gap-2 mb-3">
                <x-core::pole :pole="$evenement->pole" />
                @if($reste && ! $reste->estDepasse())<span class="badge {{ $reste->badge() }}">{{ $reste->enClair() }}</span>@elseif($reste)<span class="badge b-or">En cours</span>@else<span class="badge">Passé</span>@endif
                @if($evenement->creneau_protege)<span class="badge b-noir"><x-core::icone nom="cadenas" taille="12" /> Protégé</span>@endif
                @if($evenement->google_event_id)<span class="badge b-ok">Google</span>@endif
            </div>
            <h1 class="text-2xl md:text-3xl">{{ $court }}</h1>
            <dl class="fiche-reperes mt-5">
                <dt>Quand</dt><dd>{{ ucfirst($evenement->quand()) }}</dd>
                @if($evenement->lieu)<dt>Lieu</dt><dd>{{ $evenement->lieu }}</dd>@endif
                @if($evenement->tache_id)<dt>Tâche</dt><dd><a href="{{ route('taches.show', $evenement->tache_id) }}" class="underline text-black">Voir la tâche</a></dd>@endif
            </dl>
            <h2 class="micro text-gris mt-7 mb-2 !font-sans">Le détail</h2>
            @if($court !== $evenement->titre)<p class="font-semibold mb-3">{{ $evenement->titre }}</p>@endif
            @if(filled($evenement->description))
                <p class="whitespace-pre-line leading-relaxed [overflow-wrap:anywhere]">{{ $evenement->description }}</p>
            @elseif($court === $evenement->titre)
                <p class="muted">{{ $invitation ? 'Invitation reçue dans Google Agenda : son texte se lit là-bas.' : 'Pas encore de détail.' }}</p>
            @endif
            <div class="flex flex-wrap gap-2 mt-7">
                <button type="button" class="btn btn-noir" @click="modif = true"><x-core::icone nom="crayon" /> Modifier</button>
                <form method="POST" action="{{ route('agenda.destroy', $evenement) }}" data-confirmer="Retirer cet événement ?">
                    @csrf @method('DELETE')<button class="btn btn-texte text-alerte"><x-core::icone nom="poubelle" /> Retirer</button>
                </form>
            </div>
        </article>

        <form x-cloak x-show="modif" method="POST" action="{{ route('agenda.update', $evenement) }}" class="carte p-6 max-w-3xl grid sm:grid-cols-2 gap-4">
            @csrf @method('PUT')
            @include('agenda::partials.formulaire')
            @if($invitation)<p class="aide sm:col-span-2">C’est une invitation : la changer ici ne prévient pas l’organisateur.</p>@endif
            <div class="sm:col-span-2 flex justify-end gap-2">
                <button type="button" class="btn btn-blanc" @click="modif = false">Annuler</button>
                <button class="btn btn-noir"><x-core::icone nom="check" /> Enregistrer</button>
            </div>
        </form>
    </div>
</x-core::layouts.app>
