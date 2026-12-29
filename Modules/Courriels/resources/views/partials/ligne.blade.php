@php
    use Modules\Courriels\Enums\CategorieCourriel;
    use Modules\Courriels\Services\Classement;
    $ouvert = $courriel->suivi === \Modules\Courriels\Enums\SuiviCourriel::ATraiter;
    $domaine = Classement::domainePropre($courriel->expediteur_email);
    $pieces = count($courriel->pieces_jointes ?? []);
    $fiche = [
        'adresse' => $courriel->expediteur_email, 'categorie' => (string) $courriel->categorie?->value, 'domaine' => $domaine,
        'robot' => Classement::estUneAdresseDeRobot($courriel->expediteur_email),
        'client_large' => $domaine !== null && Classement::viseLeDomaine($courriel->expediteur_email, CategorieCourriel::Client),
        'large' => $courriel->categorie !== null && Classement::viseLeDomaine($courriel->expediteur_email, $courriel->categorie),
        'action' => route('courriels.suivi', $courriel),
    ];
@endphp
<article class="relative flex gap-3 p-4 border-b border-trait last:border-b-0 hover:bg-or-pale/60 first:rounded-t-2xl last:rounded-b-2xl">
    <span class="grid place-items-center w-9 h-9 flex-none rounded-xl font-bold text-sm {{ $ouvert ? 'bg-or border border-black' : 'bg-[#EDEDED]' }}" aria-hidden="true">{{ mb_strtoupper(mb_substr($courriel->expediteur(), 0, 1)) }}</span>
    <div class="flex-1 min-w-0">
        <div class="flex items-baseline gap-2">
            <a href="{{ route('courriels.index', ['expediteur' => $courriel->expediteur_email, 'periode' => 'toutes']) }}" class="relative z-10 truncate text-[13px] font-semibold text-gris no-underline hover:underline" title="Voir tous ses messages">{{ $courriel->expediteur() }}</a>
            <time class="aide ml-auto flex-none" datetime="{{ $courriel->recu_le?->toIso8601String() }}">{{ $courriel->recu_le?->isToday() || ! $aTraiter ? $courriel->recu_le?->format('H\hi') : $courriel->recu_le?->translatedFormat('j M') }}</time>
        </div>
        <a href="{{ route('courriels.show', $courriel) }}" class="line-clamp-2 [overflow-wrap:anywhere] font-bold text-black no-underline mt-0.5 after:absolute after:inset-0 after:content-['']">{{ $courriel->sujet ?: '(sans objet)' }}</a>
        <p class="text-sm mt-0.5 line-clamp-2 [overflow-wrap:anywhere] {{ $courriel->resume ? '' : 'muted' }}">{{ $courriel->apercu() }}</p>
        @if($aTraiter)<p class="aide mt-1">{{ $courriel->expediteur() }}, reçu le {{ $courriel->recuEnClair() }}@if($courriel->echeance_le)<b> · échéance : {{ $courriel->echeanceEnClair() }}</b>@endif</p>@endif
        @if($courriel->signal || $courriel->suspect || $ouvert || $courriel->suivi !== \Modules\Courriels\Enums\SuiviCourriel::Aucun || $pieces || $courriel->analyse_le === null)
            <div class="flex flex-wrap items-center gap-1.5 mt-2">
                @include('courriels::partials.etiquettes', ['sansCategorie' => true])
                @if($courriel->analyse_le === null)<span class="badge b-neutre">{{ $courriel->ancien ? 'Pas encore résumé' : 'Pas encore expliqué' }}</span>@endif
                @if($pieces)<span class="aide inline-flex items-center gap-1 whitespace-nowrap"><x-core::icone nom="trombone" taille="14" /> {{ $pieces }} document{{ $pieces > 1 ? 's' : '' }}</span>@endif
            </div>
        @endif
        @if($courriel->categorie === CategorieCourriel::AConfirmer)
            <div class="relative z-10 flex flex-wrap items-center gap-2 mt-2.5">
                <span class="text-sm font-semibold">Est-ce un client ?</span>
                @foreach(['client' => 'Oui', 'partenaire' => 'Non'] as $valeur => $mot)
                    <form method="POST" action="{{ route('courriels.suivi', $courriel) }}">@csrf<input type="hidden" name="action" value="classer"><input type="hidden" name="categorie" value="{{ $valeur }}"><button class="btn {{ $valeur === 'client' ? 'btn-noir' : 'btn-blanc' }} btn-sm" @if($valeur !== 'client') title="Range dans Partenaires et prospects" @endif>{{ $mot }}</button></form>
                @endforeach
                <button type="button" class="btn btn-texte btn-sm" @click="classer(@js($fiche))">Autre</button>
            </div>
        @endif
    </div>
    <div class="relative z-10 flex-none self-start -mr-2 -mt-1" x-data="{ menu: false }" @click.outside="menu = false" @keydown.escape="menu = false">
        <button type="button" class="btn btn-texte btn-sm btn-icone" @click="menu = ! menu" :aria-expanded="menu" aria-label="Actions pour ce message"><x-core::icone nom="points" /></button>
        <div x-cloak x-show="menu" role="menu" class="menu-deroulant !min-w-[210px]">
            <form method="POST" action="{{ route('courriels.suivi', $courriel) }}">@csrf<input type="hidden" name="action" value="{{ $ouvert ? 'traite' : 'rouvrir' }}"><button role="menuitem" class="menu-element"><x-core::icone :nom="$ouvert ? 'check' : 'eclair'" taille="15" /> {{ $ouvert ? 'C’est réglé' : 'Mettre à traiter' }}</button></form>
            <button type="button" role="menuitem" class="menu-element" @click="menu = false; classer(@js($fiche))"><x-core::icone nom="dossier" taille="15" /> Changer de rubrique</button>
        </div>
    </div>
</article>
