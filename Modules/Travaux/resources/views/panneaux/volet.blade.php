{{-- Agents dans le volet de la discussion : chacun s'ouvre sur place, avec ses étapes, sa réponse et ses fichiers. --}}
@php($nombre = $auTravail->count())
<section aria-label="Agents">
    <h3 class="volet-titre">Agents <span>{{ $nombre === 0 ? 'aucun au travail' : $nombre.' au travail' }} · {{ $places }} place{{ $places > 1 ? 's' : '' }}</span></h3>
    @if($arretes)
        <p class="volet-annonce t-alerte !mt-1 !mb-2" role="status">Les agents n’avancent plus : la file d’attente du serveur semble arrêtée. Rien n’est perdu, ils reprennent dès qu’elle repart.</p>
    @endif
    @forelse($auTravail->concat($enAttente) as $travail)
        @php($actif = $travail->statut === \Modules\Travaux\Enums\StatutTravail::EnCours)
        <details class="volet-ligne" data-cle="travail-{{ $travail->id }}" data-recherche="{{ $travail->titre }}">
            <summary>
                <span class="{{ $actif ? 'rond-actif' : 'rond-attente' }}" aria-hidden="true"></span>
                <span class="flex-1 min-w-0">
                    <b>{{ $travail->titre }}</b>
                    <small><em>{{ $actif ? 'Au travail' : ($placeLibre ? 'Va démarrer' : 'Attend une place') }}</em>@if($actif && $travail->derniereEtape()) · {{ $travail->derniereEtape() }}@endif</small>
                </span>
                <time>{{ $actif ? $travail->duree() : $travail->created_at->format('H\hi') }}</time>
            </summary>
            <div class="volet-detail">
                @if($actif)
                    <ol class="volet-etapes">
                        @foreach(array_slice($travail->journal ?? [], -8) as $etape)
                            <li class="{{ $etape['type'] === 'erreur' ? 'text-alerte' : '' }}"><span>{{ mb_substr($etape['heure'], 0, 5) }}</span>{{ \Illuminate\Support\Str::limit($etape['texte'], 160) }}</li>
                        @endforeach
                    </ol>
                @else
                    <p class="aide">{{ $placeLibre ? 'Cet agent démarre dans quelques secondes.' : ($places === 1 ? 'La seule place est prise' : 'Les '.$places.' places sont prises').' : cet agent part tout seul dès qu’un autre a fini.' }}</p>
                @endif
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('travaux.show', $travail) }}" class="btn btn-blanc btn-sm">Ouvrir</a>
                    <form method="POST" action="{{ route('travaux.annuler', $travail) }}" data-confirmer="Arrêter cet agent ?">
                        @csrf<button class="btn btn-texte btn-sm"><x-core::icone nom="stop" taille="13" /> Arrêter</button>
                    </form>
                </div>
            </div>
        </details>
    @empty
        <p class="aide px-4 pb-3">Confiez un travail ci-dessus, ou demandez-le dans la discussion : plusieurs agents peuvent avancer en même temps.</p>
    @endforelse
</section>

@if($finis->isNotEmpty())
    <section aria-label="Agents qui ont fini">
        <h3 class="volet-titre">Finis récemment <a href="{{ route('travaux.index') }}">Tout voir</a></h3>
        @foreach($finis as $travail)
            @php($reussi = $travail->statut === \Modules\Travaux\Enums\StatutTravail::Termine)
            <details class="volet-ligne" data-cle="travail-{{ $travail->id }}" data-recherche="{{ $travail->titre }}">
                <summary>
                    <span class="{{ $reussi ? 'rond-fini' : 'rond-arrete' }}" aria-hidden="true"></span>
                    <span class="flex-1 min-w-0">
                        <b>{{ $travail->titre }}</b>
                        <small><em class="{{ $reussi ? 'text-ok' : 'text-gris' }}">{{ $reussi ? 'À relire' : $travail->statut->libelle() }}</em>@if($travail->sorties->isNotEmpty()) · {{ $travail->sorties->count() }} fichier{{ $travail->sorties->count() > 1 ? 's' : '' }}@endif</small>
                    </span>
                    <time>{{ $travail->fin_at?->isToday() ? $travail->fin_at->format('H\hi') : $travail->fin_at?->translatedFormat('j M') }}</time>
                </summary>
                <div class="volet-detail">
                    @if($travail->erreur)<p class="text-sm text-alerte">{{ $travail->erreur }}</p>@endif
                    @foreach($travail->sorties as $fichier)
                        <div class="flex items-center gap-1 max-w-full">
                            @if($vue = $fichier->pourLeVolet())
                                <button type="button" class="btn btn-or btn-sm justify-start min-w-0" data-voir="{{ json_encode($vue) }}"><x-core::icone nom="oeil" taille="15" /><span class="truncate">{{ $fichier->nom }}</span></button>
                            @endif
                            <a href="{{ route('travaux.fichier', [$travail, $fichier]) }}" class="btn {{ $vue ? 'btn-texte btn-icone flex-none' : 'btn-or min-w-0' }} btn-sm" download data-navigation="complete" aria-label="Télécharger {{ $fichier->nom }}"><x-core::icone nom="telecharger" taille="15" />@unless($vue)<span class="truncate">{{ $fichier->nom }}</span>@endunless</a>
                        </div>
                    @endforeach
                    @if(filled($travail->reponse))
                        <div class="reponse !text-sm">{!! \Illuminate\Support\Str::markdown(\Illuminate\Support\Str::limit($travail->reponse, 1200, '…', preserveWords: true), ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>
                    @endif
                    <div><a href="{{ route('travaux.show', $travail) }}" class="btn btn-blanc btn-sm">Tout lire</a></div>
                </div>
            </details>
        @endforeach
    </section>
@endif
