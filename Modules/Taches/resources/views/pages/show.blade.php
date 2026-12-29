@php
    $faite = $tache->statut === \Modules\Taches\Enums\StatutTache::Faite;
    $reste = $tache->statut->estOuverte() ? $tache->reste() : null;
    $court = \Modules\Core\Support\TitreCourt::deFiche($tache->titre);
    $sources = ['manuel' => 'Ajoutée à la main', 'donalde' => 'Créée par Donalde', 'donald' => 'Créée par Donalde', 'mobile' => 'Ajoutée depuis le téléphone', 'reunion' => 'Issue d’une réunion'];
@endphp
<x-core::layouts.app titre="Tâche">
    <a href="{{ $tache->lienDuJour() }}" class="btn btn-texte btn-sm mb-4 -ml-3"><x-core::icone nom="retour" /> {{ $tache->echeance_at ? ucfirst($tache->echeance_at->translatedFormat('l j F')) : 'Sans échéance' }}</a>

    <div class="grid lg:grid-cols-[1fr_340px] gap-6 items-start">
        <article class="carte p-5 md:p-7">
            <div class="flex flex-wrap items-center gap-2 mb-3">
                <span class="badge {{ $tache->statut->badge() }}">{{ $tache->statut->libelle() }}</span>
                @if($reste)<span class="badge {{ $reste->badge() }}">{{ $reste->enClair() }}</span>@endif
                <x-core::pole :pole="$tache->pole" />
            </div>
            <h1 class="text-2xl md:text-3xl {{ $faite ? 'line-through opacity-60' : '' }}">{{ $court }}</h1>
            <div class="flow-root pt-4 -mb-4">@include('taches::partials.taskflow')</div>

            <h2 class="micro text-gris mt-7 mb-2 !font-sans">Le détail</h2>
            @if($court !== $tache->titre)<p class="font-semibold mb-3">{{ $tache->titre }}</p>@endif
            @if(filled($tache->description))
                <p class="whitespace-pre-line leading-relaxed [overflow-wrap:anywhere]">{{ $tache->description }}</p>
            @elseif($court === $tache->titre)
                <p class="muted">Pas encore de détail. Ajoutez-le avec Modifier, ou demandez-le à Donalde.</p>
            @endif

            <div class="flex flex-wrap gap-2 mt-7">
                <form method="POST" action="{{ route('taches.basculer', $tache) }}">
                    @csrf<button class="btn {{ $faite ? 'btn-blanc' : 'btn-or' }}"><x-core::icone :nom="$faite ? 'report' : 'check'" /> {{ $faite ? 'Rouvrir' : 'Terminer' }}</button>
                </form>
                <a href="{{ route('taches.edit', $tache) }}" class="btn btn-noir"><x-core::icone nom="crayon" /> Modifier</a>
                <form method="POST" action="{{ route('taches.destroy', $tache) }}" data-confirmer="Retirer cette tâche ?">
                    @csrf @method('DELETE')<button class="btn btn-texte text-alerte"><x-core::icone nom="poubelle" /> Retirer</button>
                </form>
            </div>
        </article>

        <div class="grid gap-4">
            <section class="carte p-5" aria-label="Repères">
                <dl class="fiche-reperes">
                    <dt>Échéance</dt><dd>{{ $tache->quand() ? ucfirst($tache->quand()) : 'Aucune' }}</dd>
                    <dt>Priorité</dt><dd><span class="feu {{ $tache->priorite->feu() }}"></span> {{ $tache->priorite->libelle() }}</dd>
                    @if($tache->interlocuteur)<dt>Avec</dt><dd>{{ $tache->interlocuteur }}</dd>@endif
                    @if($creneaux->isNotEmpty())
                        <dt>Agenda</dt>
                        <dd>@foreach($creneaux as $creneau)<a href="{{ route('agenda.show', $creneau) }}" class="block underline text-black">{{ $creneau->debut_at->translatedFormat('D j M, H\hi') }}–{{ $creneau->finEffective()->format('H\hi') }}</a>@endforeach</dd>
                    @endif
                    @if($tache->terminee_at)<dt>Terminée</dt><dd>{{ $tache->terminee_at->translatedFormat('j F à H\hi') }}</dd>@endif
                    @if($tache->reports)<dt>Reportée</dt><dd>{{ $tache->reports }} fois</dd>@endif
                    <dt>Origine</dt><dd>{{ $sources[$tache->source] ?? 'Ajoutée' }} le {{ $tache->created_at->translatedFormat('j F') }}</dd>
                </dl>
            </section>
            @foreach(app(\Modules\Core\Support\Panneaux::class)->rendre('tache') as $panneau)
                @include($panneau['vue'], $panneau['donnees'])
            @endforeach
            @if($tache->statut->estOuverte())
                <section class="carte p-5">
                    <h2 class="font-bold !font-sans text-base !tracking-normal mb-3">Reporter</h2>
                    <form method="POST" action="{{ route('taches.reporter', $tache) }}" class="flex flex-wrap gap-2 mb-3">
                        @csrf
                        @php($avance = $tache->echeance_at?->gte(today()->addDay()) ?? false)
                        <button name="jours" value="1" class="btn btn-blanc btn-sm">{{ $avance ? '+ 1 jour' : 'Demain' }}</button>
                        <button name="jours" value="3" class="btn btn-blanc btn-sm">{{ $avance ? '+ 3 jours' : 'Dans 3 jours' }}</button>
                        <button name="jours" value="7" class="btn btn-blanc btn-sm">{{ $avance ? '+ 7 jours' : 'Dans 7 jours' }}</button>
                    </form>
                    <form method="POST" action="{{ route('taches.reporter', $tache) }}" class="flex flex-wrap items-end gap-2">
                        @csrf
                        <div class="flex-1 min-w-[190px]"><x-core::champ nom="echeance_at" libelle="Une autre date" type="datetime-local" requis /></div>
                        <button class="btn btn-blanc">Reporter</button>
                    </form>
                </section>
            @endif
        </div>
    </div>
</x-core::layouts.app>
