<x-core::layouts.app titre="Google Drive">
    @include('administration::partials.memoire-onglets', ['actif' => 'documents'])

    <div data-cote-a-cote>
        <h1 class="text-2xl md:text-3xl mb-5">Google Drive</h1>
        <div class="memoire">
            @include('documents::partials.rayons', ['page' => 'drive', 'espace' => null, 'drives' => true, 'nombres' => \Modules\Documents\Models\Document::query()->toBase()->selectRaw('espace, count(*) as nombre')->groupBy('espace')->pluck('nombre', 'espace')])
            <div class="min-w-0 flex flex-col gap-4">
                @if($comptes->isEmpty())
                    <div class="carte p-6"><p class="muted">Aucun Google Drive n’est relié. Reliez un compte dans <a href="{{ route('core.mes-connexions') }}" class="font-bold text-black">Mes connexions</a>.</p></div>
                @else
                    @if($comptes->count() > 1)
                        <div class="flex flex-wrap gap-2" role="group" aria-label="Compte">
                            @foreach($comptes as $c)<a href="{{ route('memoire.documents.drive', array_filter(['compte' => $c->id, 'q' => $recherche])) }}" class="seg !min-h-[34px] {{ $compte->is($c) ? 'actif' : '' }}">{{ $c->libelle }}</a>@endforeach
                        </div>
                    @endif
                    <form method="GET" action="{{ route('memoire.documents.drive') }}" class="flex gap-2" role="search">
                        <input type="hidden" name="compte" value="{{ $compte->id }}">
                        <span class="recherche"><x-core::icone nom="recherche" /><input type="search" name="q" value="{{ $recherche }}" class="saisie" placeholder="Chercher un nom dans {{ $compte->libelle }}…" aria-label="Chercher dans Google Drive"></span>
                        <button class="btn btn-noir btn-sm !min-h-[44px]">Chercher</button>
                    </form>
                    @if($erreur)
                        <div class="carte p-6"><p>{{ $erreur }}</p></div>
                    @elseif($fichiers === [])
                        <div class="carte p-6"><p class="muted">{{ $recherche !== '' ? "Aucun document ne porte « {$recherche} » dans son nom." : 'Ce Drive ne montre aucun document.' }}</p></div>
                    @else
                        <section>
                            <h2 class="text-base mb-2">{{ $recherche !== '' ? 'Documents trouvés' : 'Modifiés récemment' }}</h2>
                            <div class="carte overflow-hidden">
                                @foreach($fichiers as $f)
                                    @php($url = route('memoire.documents.drive.fichier', [$compte, $f['id']]))
                                    @php($famille = match(true) { str_contains($f['type'], 'spreadsheet') => 'tableur', str_contains($f['type'], 'presentation') => 'presentation', $f['type'] === 'application/vnd.google-apps.document' => 'document', default => \Modules\Assistant\Support\TypeFichier::famille($f['nom'], $f['type']) })
                                    <article class="document">
                                        <span class="fichier-icone fichier-{{ $famille }}"><x-core::icone :nom="\Modules\Assistant\Support\TypeFichier::icone($famille)" /></span>
                                        <div class="document-texte">
                                            <a href="{{ $url }}" class="document-nom" data-sans-prechargement>{{ $f['nom'] }}</a>
                                            @if($f['modifie_le'])<p class="document-details">Modifié le {{ \Illuminate\Support\Carbon::parse($f['modifie_le'])->timezone(config('app.timezone'))->translatedFormat('j F Y') }}</p>@endif
                                        </div>
                                        <div class="document-gestes">
                                            <a href="{{ $url }}" class="btn btn-noir btn-sm" data-sans-prechargement>Ouvrir</a>
                                            <a href="{{ $url }}" download class="btn btn-blanc btn-sm" data-navigation="complete" data-sans-prechargement aria-label="Télécharger {{ $f['nom'] }}"><x-core::icone nom="telecharger" taille="15" /> <span class="document-libelle">Télécharger</span></a>
                                            @if($f['lien'])<a href="{{ $f['lien'] }}" target="_blank" rel="noopener noreferrer" class="btn btn-texte btn-sm btn-icone" aria-label="Voir {{ $f['nom'] }} dans Google Drive" title="Voir dans Google Drive"><x-core::icone nom="agrandir" taille="16" /></a>@endif
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        </section>
                    @endif
                @endif
            </div>
        </div>
    </div>
</x-core::layouts.app>
