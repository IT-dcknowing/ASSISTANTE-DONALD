<x-core::layouts.app titre="Mail">
    <x-core::titre surtitre="Boîte mail" titre="Vos courriels" sous="Donalde lit vos boîtes mail toutes les 10 minutes, sans rien y envoyer, déplacer ni supprimer. Elle lit chaque message et ses documents, les explique, les classe, repère ce qu’on attend de vous et propose la suite.">
        <x-slot:actions>
            @if($configuree)
                <form method="POST" action="{{ route('courriels.relever') }}">@csrf<button class="btn btn-or btn-sm"><x-core::icone nom="report" taille="15" /> Relever maintenant</button></form>
            @endif
        </x-slot:actions>
    </x-core::titre>

    @unless($configuree)
        <div class="carte p-5 mb-6 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-start gap-3">
                <span class="badge b-attention">À brancher</span>
                <p class="text-sm m-0">Aucune boîte mail n’est encore reliée. Demandez au Super Admin d’ajouter vos boîtes (Mail DCK ou Mail Google) ou connectez votre Gmail dans <strong>Connexions</strong>.</p>
            </div>
        </div>
    @endunless

    @if($configuree && ! $moteur)
        <p class="aide mb-4">Le cerveau Claude n’est pas branché : les courriels sont rangés, mais pas encore résumés.</p>
    @endif

    {{-- Sections par boîte mail (Tous + chaque boîte configurée) --}}
    @if($boites->isNotEmpty())
        <div class="flex flex-wrap items-center gap-2 mb-3">
            <a href="{{ route('courriels.index', array_filter(['periode' => $periode, 'date_debut' => $dateDebut, 'date_fin' => $dateFin])) }}"
               class="seg {{ $boiteActive === null ? 'actif' : '' }}">Toutes les boîtes</a>
            @foreach($boites as $b)
                <a href="{{ route('courriels.index', array_filter(['boite' => $b->id, 'periode' => $periode, 'date_debut' => $dateDebut, 'date_fin' => $dateFin])) }}"
                   class="seg {{ $boiteActive === $b->id ? 'actif' : '' }}">{{ $b->libelle }}</a>
            @endforeach
        </div>
    @endif

    {{-- Classement de Donalde : ce qui attend un retour, puis les catégories présentes --}}
    <div class="flex flex-wrap items-center gap-2 mb-3">
        <a href="{{ route('courriels.index', array_filter(['boite' => $boiteActive, 'a_traiter' => $aTraiter ? null : 1, 'periode' => $periode])) }}" class="seg {{ $aTraiter ? 'actif' : '' }}">À traiter @if($nombreATraiter)<span class="badge b-or">{{ $nombreATraiter }}</span>@endif</a>
        @foreach(\Modules\Courriels\Enums\CategorieCourriel::cases() as $c)
            @if($parCategorie->has($c->value) || $categorie === $c)
                <a href="{{ route('courriels.index', array_filter(['boite' => $boiteActive, 'periode' => $periode, 'date_debut' => $dateDebut, 'date_fin' => $dateFin, 'a_traiter' => $aTraiter ? 1 : null, 'categorie' => $categorie === $c ? null : $c->value])) }}"
                   class="seg {{ $categorie === $c ? 'actif' : '' }}">{{ $c->libelle() }} <span class="aide">{{ $parCategorie->get($c->value, 0) }}</span></a>
            @endif
        @endforeach
    </div>

    {{-- Filtres de date simples --}}
    <div class="flex flex-wrap items-center gap-2 mb-6">
        @foreach(['jour' => "Aujourd'hui", 'semaine' => '7 jours', 'mois' => '30 jours', 'toutes' => 'Tous'] as $cle => $libelle)
            <a href="{{ route('courriels.index', array_filter(['boite' => $boiteActive, 'periode' => $cle])) }}"
               class="seg {{ $dateDebut === '' && $dateFin === '' && $periode === $cle ? 'actif' : '' }}">{{ $libelle }}</a>
        @endforeach

        <form method="GET" action="{{ route('courriels.index') }}" class="flex flex-wrap items-center gap-2">
            @if($boiteActive !== null)
                <input type="hidden" name="boite" value="{{ $boiteActive }}">
            @endif
            <input type="date" name="date_debut" value="{{ $dateDebut }}" class="saisie !w-auto !py-1.5 text-xs" aria-label="Date de début">
            <span class="aide">→</span>
            <input type="date" name="date_fin" value="{{ $dateFin }}" class="saisie !w-auto !py-1.5 text-xs" aria-label="Date de fin">
            <button class="btn btn-blanc btn-sm">Filtrer</button>
        </form>

        <span class="aide ml-auto">{{ $total }} courriel(s) @unless($aTraiter)· {{ $expediteurs->count() }} expéditeur(s)@endunless @if($derniere) · dernier relevé {{ \Illuminate\Support\Carbon::parse($derniere)->diffForHumans() }}@endif</span>
    </div>

    <div class="grid gap-4">
        @forelse($expediteurs as $email => $messages)
            @php($premier = $messages->first())
            <section class="carte">
                @if($aTraiter)
                <header class="p-5 border-b border-trait flex items-center justify-between gap-3">
                    <h2 class="text-lg">{{ $email }}</h2>
                    <span class="badge {{ $email === 'Échéance dépassée' ? 'b-alerte' : '' }}">{{ $messages->count() }}</span>
                </header>
                @else
                <header class="p-5 border-b border-trait flex flex-wrap items-center gap-3">
                    <span class="grid place-items-center w-10 h-10 rounded-xl bg-or border border-black font-bold">{{ mb_strtoupper(mb_substr($premier->expediteur(), 0, 1)) }}</span>
                    <div class="flex-1 min-w-0">
                        <h2 class="text-lg truncate">{{ $premier->expediteur() }}</h2>
                        <p class="aide truncate">{{ $email }} · {{ $messages->count() }} message(s) · dernier {{ $premier->recu_le?->format('d/m H\hi') }}</p>
                    </div>
                    <form method="POST" action="{{ route('courriels.synthese') }}">
                        @csrf
                        <input type="hidden" name="expediteur" value="{{ $email }}">
                        <input type="hidden" name="periode" value="{{ $periode === 'toutes' ? 'mois' : $periode }}">
                        <button class="btn btn-blanc btn-sm"><x-core::icone nom="donalde" taille="15" /> Synthétiser</button>
                    </form>
                </header>
                @endif

                @if(session('synthese.expediteur') === $email)
                    <div class="p-5 border-b border-trait bg-or-pale">
                        <p class="micro mb-2">Synthèse de Donalde</p>
                        <p class="text-sm whitespace-pre-line">{{ session('synthese.texte') }}</p>
                    </div>
                @endif

                @foreach($messages as $courriel)
                    <article class="ligne items-start">
                        <span class="aide w-16 flex-none pt-0.5">{{ $courriel->recu_le?->format('d/m H\hi') }}</span>
                        <div class="flex-1 min-w-0">
                            <a href="{{ route('courriels.show', $courriel) }}" class="block truncate font-bold text-black no-underline hover:underline">{{ $courriel->sujet ?: '(sans objet)' }}</a>
                            @if($aTraiter)<p class="aide mt-1">{{ $courriel->expediteur() }} · reçu le {{ $courriel->recuEnClair() }}@if($courriel->echeance_le) · <b>échéance : {{ $courriel->echeanceEnClair() }}</b>@endif</p>@endif
                            <p class="text-sm mt-1 {{ $courriel->resume ? '' : 'muted' }}">{{ $courriel->apercu() }}</p>
                            @if($courriel->analyse_le)
                                <div class="flex flex-wrap items-center gap-1.5 mt-2">@include('courriels::partials.etiquettes')</div>
                            @endif
                            @if(! empty($courriel->pieces_jointes))
                                <div class="flex flex-wrap gap-1.5 mt-2">
                                    @foreach($courriel->pieces_jointes as $idx => $piece)
                                        <a href="{{ route('courriels.piece', [$courriel, $idx]) }}" class="badge b-neutre no-underline hover:border-black" data-sans-prechargement>
                                            📎 {{ $piece['nom'] ?? 'Pièce' }} ({{ max(1, (int) round(($piece['taille'] ?? 0) / 1024)) }} Ko)
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </article>
                @endforeach
            </section>
        @empty
            <div class="carte"><x-core::vide icone="mail" texte="Aucun courriel sur cette période." /></div>
        @endforelse
    </div>
</x-core::layouts.app>
