@php
    use Modules\Courriels\Enums\CategorieCourriel;
    use Modules\Courriels\Services\Classement;

    $garder = array_filter(\Illuminate\Support\Arr::except($filtres, ['categorie', 'a_traiter', 'tous', 'expediteur']), fn ($v) => $v !== null && $v !== 'mois');
    $vers = fn (array $plus = []): string => route('courriels.index', [...$garder, ...$plus]);
    $principal = ! $aTraiter && $categorie === null && $filtres['tous'] === null && $filtres['expediteur'] === null && $filtres['q'] === null;
    $rubriques = [
        ['libelle' => 'À traiter', 'icone' => 'eclair', 'nombre' => $nombreATraiter, 'lien' => $vers(['a_traiter' => 1]), 'actif' => $aTraiter, 'fort' => $nombreATraiter > 0],
        ['libelle' => 'Écrits par des personnes', 'icone' => 'contacts', 'nombre' => $nombrePrincipal, 'lien' => $vers(), 'actif' => $principal],
        ['libelle' => 'Tous les messages', 'icone' => 'mail', 'nombre' => $nombreTotal, 'lien' => $vers(['tous' => 1]), 'actif' => $filtres['tous'] !== null || $filtres['q'] !== null && $categorie === null && ! $aTraiter],
    ];
    $dossiers = collect(CategorieCourriel::cases())->filter(fn ($c) => $parCategorie->has($c->value) || $categorie === $c)->map(fn ($c) => [
        'libelle' => $c->libelle(), 'nombre' => $parCategorie->get($c->value, 0), 'lien' => $vers(['categorie' => $c->value]), 'actif' => $categorie === $c, 'cle' => $c,
    ]);
    $periodes = ['jour' => "Aujourd'hui", 'semaine' => '7 derniers jours', 'mois' => '30 derniers jours'] + $mois + ['toutes' => 'Tout ce qui est gardé', 'dates' => 'Dates précises…'];
    $titreListe = match (true) {
        $expediteur !== null => $expediteur->expediteur(),
        $aTraiter => 'À traiter',
        $categorie !== null => $categorie->libelle(),
        $filtres['q'] !== null => 'Résultats pour « '.$filtres['q'].' »',
        $filtres['tous'] !== null => 'Tous les messages',
        default => 'Écrits par des personnes',
    };
    $total = $courriels->total();
    $enCours = $reprise['commencee'] && (! $reprise['terminee'] || $reprise['a_lire'] > 0);
@endphp
<x-core::layouts.app titre="Mail">
    <div x-data="{ fiche: null, categorie: '', domaine: false, classer(fiche) { this.fiche = fiche; this.categorie = fiche.categorie; this.domaine = fiche.large; }, choisir(valeur) { this.categorie = valeur; if (this.fiche.domaine) this.domaine = this.fiche.robot || (valeur === 'client' && this.fiche.client_large); } }" @keydown.escape.window="fiche = null">

    <div class="flex flex-wrap items-end justify-between gap-3 mb-5">
        <div class="min-w-0">
            <h1 class="text-3xl">Vos mails</h1>
            <p class="aide mt-1.5">Lus toutes les 10 minutes, jamais modifiés dans votre vraie boîte.@if($derniere) Dernière lecture {{ \Illuminate\Support\Carbon::parse($derniere)->diffForHumans() }}.@endif</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($anciens?->vu_le)<a href="{{ route('courriels.anciens') }}" class="btn btn-blanc btn-sm"><x-core::icone nom="mail" taille="15" /> Anciens mails</a>@endif
            @if(Route::has('bilans.index'))<a href="{{ route('bilans.index') }}" class="btn btn-blanc btn-sm"><x-core::icone nom="rapports" taille="15" /> Bilan du mois</a>@endif
            @if($configuree)
                <form method="POST" action="{{ route('courriels.relever') }}">@csrf<button class="btn btn-or btn-sm"><x-core::icone nom="report" taille="15" /> Lire maintenant</button></form>
            @endif
        </div>
    </div>

    @unless($configuree)
        <div class="carte p-5 mb-5 flex flex-wrap items-center gap-3">
            <span class="badge b-attention">Configuration pas terminée</span>
            <p class="text-sm m-0 flex-1 min-w-[220px]">Aucune boîte n’est encore reliée. <a href="{{ route('core.mes-connexions') }}" class="font-bold text-black">Ouvrir Connexions</a></p>
        </div>
    @endunless
    @if($configuree && ! $moteur)
        <p class="aide mb-4">Configuration pas terminée : sans la clé Claude, les mails sont rangés mais pas encore lus par Donalde.</p>
    @endif

    @if($enCours)
        <section class="carte p-4 md:p-5 mb-5" aria-label="Relecture en cours">
            <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <p class="font-bold m-0">{{ $reprise['terminee'] ? 'Je prépare le résumé de vos anciens mails' : 'Je relis vos mails depuis le '.$reprise['depuis']->isoFormat('Do MMMM') }}</p>
                <p class="aide m-0">{{ $reprise['lus'] }} relus sur {{ $reprise['total'] }}@if($reprise['a_lire']) · {{ $reprise['a_lire'] }} à résumer @endif</p>
            </div>
            <div class="barre or mt-2.5"><i style="width: {{ $reprise['total'] > 0 ? round($reprise['lus'] * 100 / $reprise['total']) : 0 }}%"></i></div>
            @if($reprise['boites']->count() > 1)
                <details class="mt-2"><summary class="aide cursor-pointer">Par boîte</summary>
                    <ul class="mt-2 grid gap-1 text-sm">
                        @foreach($reprise['boites'] as $b)
                            <li class="flex justify-between gap-3"><span class="truncate">{{ $b['nom'] }}</span><span class="aide flex-none">{{ $b['terminee'] ? 'relue, '.$b['total'].' messages' : ($b['total'] ? $b['lus'].' sur '.$b['total'] : 'en attente') }}</span></li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </section>
    @elseif($anciens && $anciens->vu_le === null)
        <a href="{{ route('courriels.anciens') }}" class="carte p-4 md:p-5 mb-5 flex flex-wrap items-center gap-x-4 gap-y-2 text-black no-underline !bg-or">
            <span class="flex-1 min-w-[220px]"><b class="block">Le résumé de vos anciens mails est prêt</b><span class="text-sm">{{ ucfirst($anciens->periodeEnClair()) }}, toutes boîtes réunies.</span></span>
            <span class="btn btn-noir btn-sm">Ouvrir le résumé</span>
        </a>
    @endif

    {{-- Une seule ligne d'outils : chercher, choisir la boîte, choisir la période. --}}
    <form method="GET" action="{{ route('courriels.index') }}" class="carte !rounded-2xl p-2 mb-5 flex flex-wrap items-center gap-2" x-data="{ dates: @js($filtres['periode'] === 'dates') }">
        @foreach(['categorie', 'a_traiter', 'tous'] as $cle)@if($filtres[$cle] !== null)<input type="hidden" name="{{ $cle }}" value="{{ $filtres[$cle] }}">@endif @endforeach
        <label class="relative flex-1 min-w-[200px]">
            <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-gris"><x-core::icone nom="recherche" /></span>
            <input type="search" name="q" value="{{ $filtres['q'] }}" class="saisie !pl-11 !border-transparent" placeholder="Nom, objet, mot du message" aria-label="Chercher dans les mails">
        </label>
        <select name="boite" class="saisie !w-full sm:!w-auto sm:max-w-[230px]" aria-label="Boîte" data-soumission-auto>
            <option value="">Toutes les boîtes</option>
            @foreach($boites as $b)
                <option value="{{ $b->id }}" @selected($filtres['boite'] === $b->id)>{{ $b->identifiant }}{{ $b->etat()->attendLEquipeTechnique() ? ' (configuration pas terminée)' : '' }}</option>
            @endforeach
        </select>
        <select name="periode" class="saisie !w-full sm:!w-auto" aria-label="Période" @change="dates = $event.target.value === 'dates'; if (! dates) $el.form.requestSubmit()">
            @foreach($periodes as $cle => $libelle)<option value="{{ $cle }}" @selected($filtres['periode'] === $cle)>{{ $libelle }}</option>@endforeach
        </select>
        <template x-if="dates">
            <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                <input type="date" name="date_debut" value="{{ $filtres['date_debut'] }}" class="saisie !w-auto flex-1" aria-label="Du">
                <input type="date" name="date_fin" value="{{ $filtres['date_fin'] }}" class="saisie !w-auto flex-1" aria-label="Au">
                <button class="btn btn-noir btn-sm">Voir</button>
            </div>
        </template>
    </form>

    <div class="grid grid-cols-1 lg:grid-cols-[272px_minmax(0,1fr)] gap-5 items-start">
        {{-- Rubriques : colonne sur ordinateur, liste déroulante sur téléphone. --}}
        <nav aria-label="Rubriques" class="min-w-0">
            <details class="carte !rounded-2xl lg:hidden">
                <summary class="flex items-center justify-between gap-3 px-4 min-h-[48px] cursor-pointer font-bold"><span class="truncate">{{ $titreListe }} <span class="aide">{{ $total }}</span></span><span class="aide flex items-center gap-1 flex-none">Changer <x-core::icone nom="chevron" taille="16" /></span></summary>
                <div class="p-2 pt-0">@include('courriels::partials.rubriques')</div>
            </details>
            <div class="hidden lg:block carte !rounded-2xl p-2 sticky top-[80px]">@include('courriels::partials.rubriques')</div>
        </nav>

        <section class="min-w-0">
            <header class="hidden lg:flex items-baseline gap-3 mb-3 px-1">
                <h2 class="text-xl truncate">{{ $titreListe }}</h2>
                <span class="aide">{{ $total }} message{{ $total > 1 ? 's' : '' }}@if($categorie === CategorieCourriel::Client && $total), de {{ $nombreClients }} client{{ $nombreClients > 1 ? 's' : '' }}@endif</span>
            </header>

            @if($expediteur)
                <div class="carte !rounded-2xl p-4 mb-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="aide m-0 break-all">{{ $expediteur->expediteur_email }}</p>
                        <div class="flex gap-2">
                            <form method="POST" action="{{ route('courriels.synthese') }}">@csrf<input type="hidden" name="expediteur" value="{{ $expediteur->expediteur_email }}"><input type="hidden" name="periode" value="{{ array_key_exists($filtres['periode'], \Modules\Courriels\Models\Courriel::PERIODES) ? $filtres['periode'] : 'mois' }}"><button class="btn btn-blanc btn-sm"><x-core::icone nom="donalde" taille="15" /> Résumer ces échanges</button></form>
                            <a href="{{ $vers() }}" class="btn btn-texte btn-sm">Retour à la liste</a>
                        </div>
                    </div>
                    @if(session('synthese.expediteur') === $expediteur->expediteur_email)
                        <p class="text-sm whitespace-pre-line mt-3 p-3 rounded-xl bg-or-pale">{{ session('synthese.texte') }}</p>
                    @endif
                </div>
            @endif

            @if($categorie === CategorieCourriel::AConfirmer && $total)
                <p class="aide mb-3 px-1">Ces personnes écrivent comme des clients, mais aucune fiche ne le confirme. Dites-le une fois par expéditeur, je m’en souviendrai.</p>
            @endif

            @forelse($groupes as $titre => $messages)
                <h3 class="micro text-gris mb-2 px-1 {{ $loop->first ? '' : 'mt-5' }}">{{ $titre }}</h3>
                <div class="carte !rounded-2xl">
                    @foreach($messages as $courriel)
                        @include('courriels::partials.ligne')
                    @endforeach
                </div>
            @empty
                <div class="carte !rounded-2xl"><x-core::vide icone="mail" :texte="$aTraiter ? 'Aucun mail n’attend votre retour.' : 'Aucun mail ici pour cette période.'" /></div>
            @endforelse

            @if($principal && $nombreTotal > $nombrePrincipal)
                <p class="aide mt-4 px-1">{{ $nombreTotal - $nombrePrincipal }} message{{ $nombreTotal - $nombrePrincipal > 1 ? 's' : '' }} automatique{{ $nombreTotal - $nombrePrincipal > 1 ? 's' : '' }} ou publicitaire{{ $nombreTotal - $nombrePrincipal > 1 ? 's' : '' }} rangé{{ $nombreTotal - $nombrePrincipal > 1 ? 's' : '' }} à part. <a href="{{ $vers(['tous' => 1]) }}" class="font-bold text-black">Tout voir</a></p>
            @endif
            @if($courriels->hasPages())
                <nav class="flex items-center justify-between gap-3 mt-5" aria-label="Pages">
                    <a @if($courriels->previousPageUrl()) href="{{ $courriels->previousPageUrl() }}" @endif class="btn btn-blanc btn-sm {{ $courriels->onFirstPage() ? 'invisible' : '' }}">Plus récents</a>
                    <span class="aide">Page {{ $courriels->currentPage() }} sur {{ $courriels->lastPage() }}</span>
                    <a @if($courriels->nextPageUrl()) href="{{ $courriels->nextPageUrl() }}" @endif class="btn btn-blanc btn-sm {{ $courriels->hasMorePages() ? '' : 'invisible' }}">Plus anciens</a>
                </nav>
            @endif
        </section>
    </div>

    {{-- Corriger un classement --}}
    <div x-cloak x-show="fiche" x-transition.opacity class="fixed inset-0 z-50 bg-black/50 flex items-end sm:items-center justify-center sm:p-4" @click.self="fiche = null">
        <div class="carte w-full max-w-md p-5 max-h-[90vh] overflow-y-auto max-sm:!rounded-b-none" role="dialog" aria-modal="true" aria-labelledby="titre-classer">
            <div class="flex items-start justify-between gap-3 mb-4">
                <div class="min-w-0"><h3 id="titre-classer" class="text-lg m-0">Où ranger cet expéditeur ?</h3><p class="aide m-0 mt-1 break-all" x-text="fiche?.adresse"></p></div>
                <button type="button" class="btn btn-texte btn-sm btn-icone" @click="fiche = null" aria-label="Fermer"><x-core::icone nom="fermer" /></button>
            </div>
            <form method="POST" :action="fiche?.action">
                @csrf<input type="hidden" name="action" value="classer"><input type="hidden" name="categorie" :value="categorie">
                <div class="grid grid-cols-2 gap-2">
                    @foreach(CategorieCourriel::auChoix() as $c)
                        <button type="button" class="seg !whitespace-normal !text-center !py-2" :class="categorie === '{{ $c->value }}' && 'actif'" @click="choisir('{{ $c->value }}')">{{ $c->libelle() }}</button>
                    @endforeach
                </div>
                <template x-if="fiche?.domaine">
                    <label class="flex items-center gap-2.5 mt-4 text-sm cursor-pointer"><input type="checkbox" class="w-5 h-5 accent-black" x-model="domaine"> <span>Pour toutes les adresses <b x-text="'@' + fiche.domaine"></b></span></label>
                </template>
                <input type="hidden" name="domaine" :value="domaine ? 1 : 0">
                <p class="aide mt-3">Ses messages déjà reçus et les prochains iront au même endroit. Votre vraie boîte n’est pas modifiée.</p>
                <button class="btn btn-noir w-full mt-4" :disabled="! categorie || categorie === 'a_confirmer'">Ranger</button>
            </form>
        </div>
    </div>
    </div>
</x-core::layouts.app>
