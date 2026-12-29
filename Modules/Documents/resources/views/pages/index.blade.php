@php($filtres = fn (array $autres): array => array_filter([...['espace' => $dossier ? null : $espace?->value, 'dossier' => $dossier?->id, 'origine' => $origine, 'q' => $recherche], ...$autres]))
@php($visibles = $dossier ? [] : collect($espace ? [$espace->value => $dossiers[$espace->value] ?? []] : ($recherche !== '' ? $dossiers : []))->flatMap(fn (array $liste, string $e): array => array_map(fn (array $d): array => $d + ['espace' => $e], $liste))->when($recherche !== '', fn ($l) => $l->filter(fn (array $d): bool => str_contains(\Modules\Documents\Support\Texte::simplifier($d['nom']), \Modules\Documents\Support\Texte::simplifier($recherche))))->values())
<x-core::layouts.app titre="Gestion des documents">
    @include('administration::partials.memoire-onglets', ['actif' => 'documents'])

    <div x-data="rangementDocuments(@js(route('memoire.documents.deplacer')))" data-cote-a-cote @dragstart="prendre($event)" @dragover="survoler($event)" @dragleave="quitter($event)" @drop="lacher($event)" @dragend="terminer()">
        <div class="flex flex-wrap items-center gap-3 mb-5">
            <h1 class="text-2xl md:text-3xl min-w-0">
                @if($dossier)<a href="{{ route('memoire.documents.index', ['espace' => $espace->value]) }}" class="text-gris no-underline hover:underline">{{ $espace->libelle() }}</a> <span class="text-gris" aria-hidden="true">›</span> {{ $dossier->nom }}@else{{ $espace?->libelle() ?? 'Tous les documents' }}@endif
            </h1>
            @if($dossier)<button type="button" class="btn btn-texte btn-sm" @click="$refs.renommer.showModal()"><x-core::icone nom="crayon" taille="15" /> Renommer</button>@endif
        </div>

        <div class="memoire">
            @include('documents::partials.rayons', ['page' => 'documents'])

            <div class="min-w-0">
                <form method="GET" action="{{ route('memoire.documents.index') }}" class="mb-3" role="search" data-recherche-vive="#documents-liste">
                    @foreach($filtres(['q' => null]) as $nom => $valeur)<input type="hidden" name="{{ $nom }}" value="{{ $valeur }}">@endforeach
                    <span class="recherche block">
                        <x-core::icone nom="recherche" />
                        <input type="search" name="q" value="{{ $recherche }}" class="saisie" autocomplete="off" placeholder="{{ $dossier || $espace ? 'Chercher dans '.($dossier->nom ?? $espace->libelle()).'…' : 'Chercher un client, un dossier, un document…' }}" aria-label="Chercher un document">
                    </span>
                    <button class="sr-only">Chercher</button>
                </form>

                <div id="documents-liste" class="flex flex-col gap-5">
                    <div class="flex flex-wrap gap-2" role="group" aria-label="Provenance">
                        <a href="{{ route('memoire.documents.index', $filtres(['origine' => null])) }}" class="seg !min-h-[34px] {{ $origine ? '' : 'actif' }}">Tout</a>
                        @foreach(\Modules\Documents\Models\Document::ORIGINES as $cle => $libelle)
                            <a href="{{ route('memoire.documents.index', $filtres(['origine' => $cle])) }}" class="seg !min-h-[34px] {{ $origine === $cle ? 'actif' : '' }}">{{ $libelle }}</a>
                        @endforeach
                    </div>

                    @if(count($visibles) > 0)
                        <div class="dossiers">
                            @foreach($visibles as $d)
                                <a href="{{ route('memoire.documents.index', ['dossier' => $d['id']]) }}" class="dossier" data-cible="{{ $d['espace'] }}:{{ $d['id'] }}"><x-core::icone nom="dossier" taille="22" /><span>{{ $d['nom'] }}</span><b>{{ $d['nombre'] }}</b></a>
                            @endforeach
                        </div>
                    @endif

                    @if($espace === \Modules\Documents\Enums\Espace::AClasser && $documents->isNotEmpty())
                        <p class="muted text-sm">Glissez un document sur un espace à gauche, ou touchez « Déplacer » (la flèche). Les suivants du même expéditeur iront au même endroit.</p>
                    @endif

                    @forelse($parMois as $mois => $lot)
                        <section>
                            <h2 class="text-base mb-2">{{ $mois }}</h2>
                            <div class="carte overflow-hidden">@foreach($lot as $document)@include('documents::partials.ligne')@endforeach</div>
                        </section>
                    @empty
                        @if(count($visibles) === 0)
                            <div class="carte p-6"><p class="muted">{{ $recherche !== '' ? "Aucun document ne correspond à « {$recherche} »." : ($espace === \Modules\Documents\Enums\Espace::AClasser ? 'Tout est classé.' : 'Rien ici pour le moment. Les pièces jointes des mails, les fichiers donnés à Donalde et ceux qu’elle crée se rangent tout seuls.') }}</p></div>
                        @endif
                    @endforelse
                    @if($documents->hasPages())<div>{{ $documents->links() }}</div>@endif
                </div>
            </div>
        </div>

        <dialog class="boite" x-ref="deplacement" aria-labelledby="titre-deplacement">
            <form method="POST" action="{{ route('memoire.documents.deplacer') }}" class="flex flex-col gap-4">
                @csrf
                <input type="hidden" name="documents[]" :value="choisi?.id">
                <h2 id="titre-deplacement" class="text-xl">Déplacer</h2>
                <p class="muted text-sm break-words" x-text="choisi?.nom"></p>
                <label class="champ"><span class="etiquette">Où le ranger</span>
                    <select name="cible" class="saisie" required>
                        <option value="">Choisir…</option>
                        @foreach(\Modules\Documents\Enums\Espace::cases() as $e)
                            <optgroup label="{{ $e->libelle() }}">
                                <option value="{{ $e->value }}">{{ $e->libelle() }}{{ ($dossiers[$e->value] ?? []) === [] ? '' : ' (sans dossier)' }}</option>
                                @foreach($dossiers[$e->value] ?? [] as $d)<option value="{{ $e->value }}:{{ $d['id'] }}">{{ $e->libelle() }} › {{ $d['nom'] }}</option>@endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </label>
                <label class="champ"><span class="etiquette">Ou un nouveau dossier (facultatif)</span><input name="nouveau" maxlength="150" class="saisie" placeholder="Ex. le nom du client"><span class="aide">Il est créé dans l’espace choisi au-dessus.</span></label>
                <div class="flex justify-end gap-2"><button type="button" class="btn btn-texte btn-sm" @click="$refs.deplacement.close()">Annuler</button><button class="btn btn-or btn-sm">Ranger ici</button></div>
            </form>
        </dialog>

        @if($dossier)
            <dialog class="boite" x-ref="renommer" aria-labelledby="titre-renommer">
                <form method="POST" action="{{ route('memoire.documents.dossiers.renommer', $dossier) }}" class="flex flex-col gap-4">
                    @csrf @method('PATCH')
                    <h2 id="titre-renommer" class="text-xl">Renommer le dossier</h2>
                    <label class="champ"><span class="etiquette">Nom</span><input name="nom" value="{{ $dossier->nom }}" required maxlength="150" class="saisie"><span class="aide">Le nom d’un dossier qui existe déjà réunit les deux.</span></label>
                    <div class="flex justify-end gap-2"><button type="button" class="btn btn-texte btn-sm" @click="$refs.renommer.close()">Annuler</button><button class="btn btn-or btn-sm">Enregistrer</button></div>
                </form>
            </dialog>
        @endif
    </div>
</x-core::layouts.app>
