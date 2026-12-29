<x-core::layouts.app :titre="$reunion->titre">
    @php($rapport = $reunion->rapport ?? [])
    @php($statut = $reunion->statut)

    <x-core::titre :surtitre="'Compte rendu · '.$reunion->debut_at->translatedFormat('l j F Y, H\hi')" :titre="$reunion->titre"
                   :sous="$reunion->pole->libelle().' · '.$reunion->duree().($reunion->participants ? ' · '.$reunion->participants : '')">
        <x-slot:actions>
            <a href="{{ route('reunions.transcription', $reunion) }}" class="btn btn-blanc btn-sm print:hidden"><x-core::icone nom="journal" taille="15" /> Transcription</a>
            <a href="{{ route('reunions.telecharger-texte', $reunion) }}" class="btn btn-blanc btn-sm print:hidden" data-navigation="complete">Télécharger (.txt)</a>
            @if($reunion->fichiersAudio() !== [])
                <a href="{{ route('reunions.telecharger-audio', $reunion) }}" class="btn btn-blanc btn-sm print:hidden" data-navigation="complete">Télécharger audio</a>
            @endif
            @if($statut === \Modules\Reunions\Enums\StatutReunion::Terminee)
                <button type="button" class="btn btn-blanc btn-sm print:hidden" x-data @click="window.print()"><x-core::icone nom="rapports" taille="15" /> Imprimer</button>
            @endif
            <form method="POST" action="{{ route('reunions.destroy', $reunion) }}" class="print:hidden" data-confirmer="Supprimer cette réunion, sa transcription et son compte rendu ?">
                @csrf @method('DELETE')
                <button class="btn btn-texte btn-sm text-alerte"><x-core::icone nom="poubelle" taille="15" /> Supprimer</button>
            </form>
        </x-slot:actions>
    </x-core::titre>

    <form method="POST" action="{{ route('reunions.demander', $reunion) }}" class="carte p-4 md:p-5 mb-6 flex flex-col gap-3 print:hidden">
        @csrf
        <label for="demande-reunion" class="font-display font-extrabold text-lg flex items-center gap-2">
            <x-core::icone nom="donalde" /> Demander à Donalde de travailler sur cette réunion
        </label>
        <textarea id="demande-reunion" name="demande" rows="2" maxlength="2000" required class="saisie !min-h-[72px]"
                  placeholder="ex. Fais un compte rendu à envoyer aux participants · Liste les décisions avec leurs responsables · Prépare le courrier de suivi pour M. Koné">{{ old('demande') }}</textarea>
        @error('demande')<p class="text-sm text-alerte m-0">{{ $message }}</p>@enderror
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="aide m-0">Donalde lit la réunion (compte rendu et transcription), puis vous répond dans une discussion. Elle propose, vous validez : rien n’est envoyé sans vous.</p>
            <button class="btn btn-noir"><x-core::icone nom="envoyer" /> Demander à Donalde</button>
        </div>
    </form>

    @if($statut === \Modules\Reunions\Enums\StatutReunion::Redaction)
        <div class="carte p-6 flex flex-wrap items-center gap-4" x-data="reunionAttente({ urlEtat: @js(route('reunions.etat', $reunion)), statut: @js($statut->value) })">
            <span class="onde text-or-brun"><i></i><i></i><i></i><i></i></span>
            <div class="flex-1 min-w-[220px]">
                <p class="font-bold m-0">Rédaction en cours…</p>
                <p class="aide m-0 mt-0.5">Si cela dure trop longtemps (file d’attente inactive), cliquez sur « Relancer maintenant » ou supprimez cette réunion.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="POST" action="{{ route('reunions.regenerer', $reunion) }}">@csrf<button class="btn btn-or btn-sm"><x-core::icone nom="report" taille="15" /> Relancer maintenant</button></form>
                <form method="POST" action="{{ route('reunions.destroy', $reunion) }}" data-confirmer="Supprimer cette réunion et sa transcription ?">
                    @csrf @method('DELETE')
                    <button class="btn btn-blanc btn-sm text-alerte"><x-core::icone nom="poubelle" taille="15" /> Supprimer</button>
                </form>
            </div>
        </div>
    @elseif($statut === \Modules\Reunions\Enums\StatutReunion::EnAttenteMoteur)
        <div class="carte p-6 flex flex-wrap items-center gap-3">
            <span class="badge b-attention">Rapport en attente du moteur</span>
            <p class="flex-1 text-sm">La transcription est enregistrée. Le compte rendu sera rédigé dès que le moteur (clé API Claude) répondra ; vous pouvez aussi relancer maintenant.</p>
            <form method="POST" action="{{ route('reunions.regenerer', $reunion) }}">@csrf<button class="btn btn-or btn-sm"><x-core::icone nom="report" taille="15" /> Relancer la rédaction</button></form>
        </div>
    @else
        <div class="grid lg:grid-cols-[1fr_320px] gap-6 items-start">
            <article class="carte p-6 md:p-8 flex flex-col gap-6">
                @if(filled($rapport['contexte'] ?? null))
                    <section><h2 class="text-lg mb-2">Contexte</h2><p class="whitespace-pre-line">{{ $rapport['contexte'] }}</p></section>
                @endif
                @foreach(['points' => 'Points abordés', 'decisions' => 'Décisions', 'suspens' => 'Points en suspens'] as $cle => $titre)
                    @if(! empty($rapport[$cle]))
                        <section>
                            <h2 class="text-lg mb-2">{{ $titre }}</h2>
                            <ul class="list-disc pl-5 flex flex-col gap-1.5">
                                @foreach($rapport[$cle] as $ligne)<li>{{ $ligne }}</li>@endforeach
                            </ul>
                        </section>
                    @endif
                @endforeach
                @if($reunion->actions() !== [])
                    <section>
                        <h2 class="text-lg mb-2">Actions</h2>
                        <div class="flex flex-col">
                            @foreach($reunion->actions() as $action)
                                <div class="ligne !px-0">
                                    <span class="badge b-or flex-none">{{ $action['qui'] ?? 'À attribuer' }}</span>
                                    <span class="flex-1">{{ $action['quoi'] }}</span>
                                    @if(filled($action['echeance'] ?? null))<span class="aide flex-none">{{ $action['echeance'] }}</span>@endif
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif
                @if(filled($rapport['prochaine_etape'] ?? null))
                    <section><h2 class="text-lg mb-2">Prochaine étape</h2><p>{{ $rapport['prochaine_etape'] }}</p></section>
                @endif
                <p class="aide">Compte rendu rédigé par Donalde {{ $reunion->rapport_at ? 'le '.$reunion->rapport_at->format('d/m/Y à H\hi') : '' }} à partir de la transcription : relisez avant de le diffuser.</p>
            </article>

            <aside class="flex flex-col gap-4 print:hidden">
                @if(! empty($rapport['participants']))
                    <div class="carte p-5">
                        <p class="micro mb-2">Participants</p>
                        <p class="text-sm">{{ implode(', ', $rapport['participants']) }}</p>
                    </div>
                @endif
                <div class="carte p-5 flex flex-col gap-3">
                    <p class="micro">Suites</p>
                    @if($reunion->actions() === [])
                        <p class="aide">Aucune action relevée.</p>
                    @elseif($reunion->taches_creees_at)
                        <p class="text-sm"><span class="badge b-ok">Fait</span> Tâches créées le {{ $reunion->taches_creees_at->format('d/m à H\hi') }}.</p>
                        <a href="{{ route('taches.index') }}" class="btn btn-blanc btn-sm">Voir les tâches</a>
                    @else
                        <form method="POST" action="{{ route('reunions.taches', $reunion) }}">
                            @csrf
                            <button class="btn btn-noir btn-sm w-full"><x-core::icone nom="tache" taille="15" /> Créer les {{ count($reunion->actions()) }} tâche(s)</button>
                        </form>
                        <p class="aide">Chaque action devient une tâche du pôle {{ $reunion->pole->court() }}.</p>
                    @endif
                    <form method="POST" action="{{ route('reunions.regenerer', $reunion) }}">@csrf<button class="btn btn-texte btn-sm"><x-core::icone nom="report" taille="15" /> Rédiger à nouveau</button></form>
                    <form method="POST" action="{{ route('reunions.destroy', $reunion) }}" data-confirmer="Supprimer cette réunion, sa transcription et son compte rendu ?">
                        @csrf @method('DELETE')
                        <button class="btn btn-texte btn-sm text-alerte"><x-core::icone nom="poubelle" taille="15" /> Supprimer</button>
                    </form>
                </div>
            </aside>
        </div>
    @endif
</x-core::layouts.app>
