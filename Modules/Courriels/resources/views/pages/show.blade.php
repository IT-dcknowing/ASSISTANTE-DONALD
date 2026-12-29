@php($aTraiter = $courriel->suivi === \Modules\Courriels\Enums\SuiviCourriel::ATraiter)
<x-core::layouts.app :titre="$courriel->sujet ?: 'Courriel'">
    <a href="{{ route('courriels.index') }}" class="btn btn-texte btn-sm mb-4"><x-core::icone nom="retour" /> Mail</a>
    <x-core::titre :surtitre="$courriel->expediteur().' · '.$courriel->recu_le?->translatedFormat('l j F Y à H\hi')" :titre="$courriel->sujet ?: '(sans objet)'" />

    <div class="grid lg:grid-cols-[1fr_360px] gap-6 items-start">
        <div class="flex flex-col gap-6 min-w-0">
            @if($courriel->suspect)
                <div class="carte p-5 border-alerte/40 flex items-start gap-3">
                    <span class="badge b-alerte">Suspect</span>
                    <p class="text-sm m-0">Ce message ressemble à une tentative d’escroquerie. Ne payez rien, n’ouvrez pas les pièces et n’envoyez aucun code avant d’avoir joint l’expéditeur par un numéro que vous connaissez déjà.</p>
                </div>
            @endif

            @if($courriel->resume)
                <section class="carte p-5">
                    <p class="micro mb-2">Résumé de Donalde</p>
                    <p class="text-[15px]">{{ $courriel->resume }}</p>
                    @if($courriel->action)<p class="text-sm mt-3"><b>À faire :</b> {{ $courriel->action }}@if($courriel->echeance_le), avant le {{ $courriel->echeance_le->translatedFormat('l j F') }}@endif.</p>@endif
                    @if($courriel->signal_extrait)<p class="text-sm mt-3 p-3 rounded-xl bg-alerte-pale">« {{ $courriel->signal_extrait }} »</p>@endif
                    <div class="flex flex-wrap items-center gap-1.5 mt-4">@include('courriels::partials.etiquettes')</div>
                </section>
            @endif

            @if($courriel->explication || ! empty($courriel->documents))
                <section class="carte p-5">
                    @if($courriel->explication)
                        <p class="micro mb-2">Ce qu’il faut savoir</p>
                        <p class="text-[15px] whitespace-pre-line">{{ $courriel->explication }}</p>
                    @endif
                    @if(! empty($courriel->documents))
                        <p class="micro mb-2 {{ $courriel->explication ? 'mt-4' : '' }}">Documents joints</p>
                        @foreach($courriel->documents as $document)
                            <p class="text-sm mt-2">@php($idx = collect($courriel->pieces_jointes ?? [])->search(fn (array $p): bool => trim((string) ($p['nom'] ?? '')) === trim($document['nom'])))@if($idx !== false)<a href="{{ route('courriels.piece', [$courriel, $idx]) }}" class="font-bold text-black underline decoration-or decoration-2 underline-offset-2" data-sans-prechargement>{{ $document['nom'] }}</a>@else<b>{{ $document['nom'] }}</b>@endif : @if($document['probleme'])<span class="muted">non lu, {{ $document['probleme'] }}.</span>@else{{ $document['contenu'] ?: 'lu, rien à signaler.' }}@endif</p>
                        @endforeach
                    @endif
                </section>
            @endif

            @if($courriel->analyse_le && ($courriel->explication === null || (! empty($courriel->pieces_jointes) && $courriel->documents_lus === 0)))
                <form method="POST" action="{{ route('courriels.documents', $courriel) }}">@csrf<button class="btn btn-blanc btn-sm"><x-core::icone nom="donalde" taille="15" /> {{ match (true) { $courriel->explication !== null => 'Lire les documents joints', empty($courriel->pieces_jointes) => 'Expliquer ce mail', default => 'Expliquer ce mail et ses documents' } }}</button></form>
            @endif

            @foreach($courriel->propositions->where('statut', \Modules\Courriels\Enums\StatutProposition::Proposee) as $proposition)
                <section class="carte p-5">
                    <p class="micro mb-2">Donalde propose</p>
                    <p class="font-semibold">{{ $proposition->enClair() }}</p>
                    @if($proposition->texte)
                        <p class="aide mt-1">À {{ $courriel->adresseDeReponse() }}@if($courriel->repondre_a) (adresse de réponse indiquée par l’expéditeur, différente de la sienne)@endif</p>
                        <p class="text-sm whitespace-pre-line mt-3 p-3 rounded-xl bg-or-pale">{{ $proposition->texte }}</p>
                    @endif
                    <div class="flex flex-wrap gap-2 mt-4">
                        <form method="POST" action="{{ route('courriels.proposition', $proposition) }}">@csrf<input type="hidden" name="decision" value="accepter"><button class="btn btn-or btn-sm"><x-core::icone :nom="$proposition->type->icone()" taille="15" /> {{ $proposition->type->bouton() }}</button></form>
                        <form method="POST" action="{{ route('courriels.proposition', $proposition) }}">@csrf<input type="hidden" name="decision" value="ecarter"><button class="btn btn-texte btn-sm">Non merci</button></form>
                    </div>
                </section>
            @endforeach

            <section class="carte p-5">
                <p class="micro mb-2">Message</p>
                <p class="aide mb-4">De <a href="{{ route('courriels.index', ['expediteur' => $courriel->expediteur_email, 'periode' => 'toutes']) }}" class="text-black" title="Voir tous ses messages">{{ $courriel->expediteur_email }}</a>@if($courriel->destinataires), à {{ \Illuminate\Support\Str::limit($courriel->destinataires, 200) }}@endif</p>
                <p class="text-sm whitespace-pre-line break-words">{{ $courriel->corps ?: $courriel->extrait }}</p>
                @if(! empty($courriel->pieces_jointes))
                    <div class="fichiers-grille mt-4">
                        @foreach($courriel->pieces_jointes as $idx => $piece)
                            @include('assistant::partials.lien-fichier', ['url' => route('courriels.piece', [$courriel, $idx]), 'nom' => $piece['nom'] ?? 'document', 'taille' => $piece['taille'] ?? 0])
                        @endforeach
                    </div>
                @endif
            </section>
        </div>

        <aside class="carte p-5 flex flex-col gap-4">
            <div>
                <p class="micro mb-2">Suivi</p>
                <p class="text-sm">{{ $courriel->suivi->libelle() }}@if($courriel->repondu_le) · réponse vue le {{ $courriel->repondu_le->translatedFormat('j F à H\hi') }}@endif</p>
            </div>
            <form method="POST" action="{{ route('courriels.suivi', $courriel) }}">
                @csrf<input type="hidden" name="action" value="{{ $aTraiter ? 'traite' : 'rouvrir' }}">
                <button class="btn {{ $aTraiter ? 'btn-noir' : 'btn-blanc' }} btn-sm w-full">{{ $aTraiter ? 'C’est réglé' : 'Remettre à traiter' }}</button>
            </form>
            <form method="POST" action="{{ route('courriels.suivi', $courriel) }}" class="grid gap-2">
                @csrf<input type="hidden" name="action" value="classer">
                <x-core::champ nom="categorie" libelle="Classement" :options="$categories" :valeur="$courriel->categorie?->value" requis />
                @if($domaine)<label class="flex items-center gap-2 text-sm cursor-pointer"><input type="hidden" name="domaine" value="0"><input type="checkbox" name="domaine" value="1" class="w-5 h-5 accent-black" @checked($courriel->categorie && \Modules\Courriels\Services\Classement::viseLeDomaine($courriel->expediteur_email, $courriel->categorie))> <span class="break-all">Toutes les adresses {{ '@'.$domaine }}</span></label>@endif
                <button class="btn btn-blanc btn-sm">Corriger le classement</button>
                <p class="aide">Vaut pour ses messages déjà reçus et les prochains. Votre vraie boîte n’est pas modifiée.</p>
            </form>
        </aside>
    </div>
</x-core::layouts.app>
