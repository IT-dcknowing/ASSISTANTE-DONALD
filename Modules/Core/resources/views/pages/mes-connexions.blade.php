<x-core::layouts.app titre="Connexions">
    @php
        $aFaire = $comptes->filter(fn (array $c): bool => $c['etat']->attendLeProprietaire())->count();
        $aRegler = $comptes->filter(fn (array $c): bool => $c['etat']->attendLEquipeTechnique())->count();
        // Après une saisie refusée, ou depuis une alerte (« ouvrir ») : la fenêtre du mot de passe s'ouvre d'elle-même.
        $choisie = (string) old('boite', request()->query('ouvrir', ''));
        $ouvert = $choisie === '' ? null : $comptes->first(fn (array $c): bool => (string) $c['boite']->id === $choisie && ! $c['microsoft'] && ! $c['boite']->en_attente);
        $fiche = fn ($compte): array => [
            'id' => $compte['boite']->id,
            'adresse' => $compte['boite']->identifiant,
            'serveur' => $compte['boite']->serveur,
            'port' => $compte['boite']->port,
            'google' => $compte['google'],
            'suggere' => $compte['suggere'],
            'action' => route('core.mes-connexions.mot-de-passe', $compte['boite']),
        ];
    @endphp

    <div x-data="{ guide: false, boite: @js($ouvert ? [...$fiche($ouvert), 'serveur' => old('serveur', $ouvert['boite']->serveur), 'port' => old('port', $ouvert['boite']->port)] : null), reglages: @js($errors->hasAny(['serveur', 'port'])), ouvrir(fiche) { this.reglages = false; this.boite = fiche; } }">
        <x-core::titre surtitre="Mes accès" titre="Vos comptes" :sous="match (true) {
            $comptes->isEmpty() => 'Aucune adresse n’est encore préparée.',
            $aFaire === 0 && $aRegler === 0 => 'Tout est connecté. Je lis vos messages toutes les dix minutes.',
            $aFaire === 0 => 'Les comptes reliés marchent. Pour les autres, la configuration n’est pas terminée.',
            default => 'Un geste par adresse : un clic pour Google et Microsoft, votre mot de passe pour les autres.',
        }">
            <x-slot:actions>
                @if($comptes->contains(fn (array $c): bool => $c['boite']->aUnAcces()) || $autres !== [])
                    <form method="POST" action="{{ route('core.mes-connexions.verifier') }}">@csrf<button class="btn btn-blanc"><x-core::icone nom="report" /> Vérifier maintenant</button></form>
                @endif
            </x-slot:actions>
        </x-core::titre>

        <section class="carte" data-comptes>
            @forelse($comptes as $compte)
                @php
                    $boite = $compte['boite'];
                    $technique = $compte['etat']->attendLEquipeTechnique();
                    $connectee = in_array($compte['etat']->value, ['connectee', 'en_pause'], true);
                    $verbe = $boite->aUnAcces() ? 'Reconnecter' : 'Connecter';
                    $style = $connectee ? 'btn-blanc' : 'btn-or';
                @endphp
                <div class="p-5 {{ $loop->last ? '' : 'border-b border-trait' }} flex flex-wrap items-center gap-x-5 gap-y-3">
                    <span class="avatar-carre flex-none"><x-core::icone nom="mail" /></span>
                    <div class="flex-1 min-w-[220px]">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-bold break-all">{{ $boite->identifiant }}</span>
                            <span class="badge {{ $compte['etat']->badge() }}">{{ $compte['etat']->libelle() }}</span>
                        </div>
                        <p class="aide mt-1 mb-0">{{ $compte['detail'] }}</p>
                        @if($compte['acces'] !== [] && ! $technique)
                            <div class="flex flex-wrap gap-1.5 mt-2">
                                @foreach($compte['acces'] as $acces)
                                    <span class="badge {{ $acces['badge'] }}">{{ $acces['nom'] }} : {{ $acces['etat'] }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="flex items-center gap-2 w-full sm:w-auto">
                        @if($technique)
                            {{-- Pas de connexion possible encore ; pour Microsoft, la marche à suivre se lit ici. --}}
                            @if($compte['microsoft'] && ! $boite->en_attente)
                                <button type="button" class="btn btn-blanc btn-sm flex-1" @click="guide = true">Voir les étapes</button>
                            @endif
                        @elseif($compte['google'] || $compte['microsoft'])
                            <a href="{{ $compte['google'] ? route('google.oauth.rediriger', ['cible' => 'compte', 'boite' => $boite->id, 'retour' => 'admin']) : route('microsoft.oauth.rediriger', $boite) }}"
                               class="btn {{ $style }} btn-sm flex-1" data-navigation="complete" data-sans-prechargement>
                                {{ $verbe }} avec {{ $compte['google'] ? 'Google' : 'Microsoft' }}
                            </a>
                        @else
                            <button type="button" class="btn {{ $style }} btn-sm flex-1" @click="ouvrir(@js($fiche($compte)))"><x-core::icone nom="cle" taille="15" /> {{ $boite->aUnAcces() ? 'Changer le mot de passe' : 'Mettre le mot de passe' }}</button>
                        @endif

                        <div class="relative" x-data="{ menu: false }" @click.outside="menu = false" @keydown.escape="menu = false">
                            <button type="button" class="btn btn-texte btn-sm btn-icone" @click="menu = ! menu" :aria-expanded="menu" aria-label="Autres choix pour {{ $boite->identifiant }}"><x-core::icone nom="points" /></button>
                            <div x-cloak x-show="menu" x-transition.opacity role="menu" class="menu-deroulant !min-w-[250px]">
                                @if($compte['google'] && ! $boite->en_attente)
                                    <button type="button" role="menuitem" class="menu-element" @click="menu = false; ouvrir(@js($fiche($compte)))"><x-core::icone nom="cle" taille="15" /> Utiliser un mot de passe d’application</button>
                                @endif
                                @if($boite->aUnAcces())
                                    <form method="POST" action="{{ route('core.mes-connexions.delier', ['compte', $boite->id]) }}" data-confirmer="Déconnecter {{ $boite->identifiant }} ? Les messages déjà lus restent dans Donalde.">@csrf<button role="menuitem" class="menu-element"><x-core::icone nom="sortir" taille="15" /> Déconnecter</button></form>
                                @endif
                                <a href="{{ route('courriels.boites.effacer', $boite) }}" role="menuitem" class="menu-element text-alerte no-underline" data-sans-prechargement><x-core::icone nom="poubelle" taille="15" /> Supprimer avec ses messages</a>
                            </div>
                        </div>
                    </div>
                </div>
            @empty
                <x-core::vide icone="mail" texte="L’équipe technique prépare vos adresses ici. Vous pouvez déjà relier un compte Google." />
            @endforelse
        </section>

        @if($autres !== [])
            <section class="carte mt-6 overflow-hidden">
                <div class="p-5 border-b border-trait"><h2 class="text-base m-0">Autres accès Google</h2><p class="aide m-0 mt-1">Reliés à un compte qui n’est pas dans la liste ci-dessus.</p></div>
                @foreach($autres as $acces)
                    <div class="ligne">
                        <x-core::icone :nom="$acces['type'] === 'agenda' ? 'agenda' : 'dossier'" />
                        <span class="flex-1 min-w-0"><span class="font-bold block truncate">{{ $acces['nom'] }}</span><span class="aide block truncate">{{ $acces['adresse'] }}</span></span>
                        <span class="badge {{ $acces['refuse'] ? 'b-alerte' : 'b-ok' }}">{{ $acces['refuse'] ? 'À reconnecter' : 'Relié' }}</span>
                        @if($acces['refuse'] && $pret)
                            <a href="{{ route('core.mes-connexions.reconnecter', [$acces['type'], $acces['id']]) }}" class="btn btn-or btn-sm" data-navigation="complete" data-sans-prechargement>Reconnecter</a>
                        @endif
                        <form method="POST" action="{{ route('core.mes-connexions.delier', [$acces['type'], $acces['id']]) }}" data-confirmer="Délier {{ $acces['nom'] }} ({{ $acces['adresse'] }}) ?">@csrf<button class="btn btn-blanc btn-sm text-alerte">Délier</button></form>
                    </div>
                @endforeach
            </section>
        @endif

        @if($pret)
            <p class="mt-6 text-sm muted">Un autre compte Google à relier ?
                <a href="{{ route('google.oauth.rediriger', ['cible' => 'compte', 'retour' => 'admin']) }}" class="font-bold text-black" data-navigation="complete" data-sans-prechargement>Choisir le compte</a>
            </p>
        @endif

        @if($comptes->contains(fn (array $c): bool => $c['microsoft'] && $c['etat']->attendLEquipeTechnique()))
            <div x-cloak x-show="guide" x-transition.opacity class="fixed inset-0 z-50 bg-black/50 backdrop-blur-sm flex items-center justify-center p-4" @click.self="guide = false" @keydown.escape.window="guide = false">
                <div class="carte w-full max-w-xl p-6 max-h-[90vh] overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="titre-guide">
                    <div class="flex items-start justify-between gap-3 mb-4">
                        <h3 id="titre-guide" class="text-lg m-0">Terminer la configuration de Hotmail</h3>
                        <button type="button" class="btn btn-texte btn-sm btn-icone" @click="guide = false" aria-label="Fermer"><x-core::icone nom="fermer" /></button>
                    </div>
                    @include('courriels::partials.guide-microsoft', ['console' => false])
                </div>
            </div>
        @endif

        {{-- Mot de passe d'une boîte --}}
        <div x-cloak x-show="boite" x-transition.opacity class="fixed inset-0 z-50 bg-black/50 backdrop-blur-sm flex items-center justify-center p-4" @click.self="boite = null" @keydown.escape.window="boite = null">
            <div class="carte w-full max-w-md p-6 max-h-[90vh] overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="titre-mot-de-passe">
                <div class="flex items-start justify-between gap-3 mb-4">
                    <div class="min-w-0">
                        <p class="micro m-0" x-text="boite?.google ? 'Mot de passe d’application' : 'Mot de passe de la messagerie'"></p>
                        <h3 id="titre-mot-de-passe" class="text-lg m-0 mt-1 break-all" x-text="boite?.adresse"></h3>
                    </div>
                    <button type="button" class="btn btn-texte btn-sm btn-icone" @click="boite = null" aria-label="Fermer"><x-core::icone nom="fermer" /></button>
                </div>

                <form method="POST" :action="boite?.action" class="flex flex-col gap-4">
                    @csrf
                    <input type="hidden" name="boite" :value="boite?.id">
                    <p class="aide m-0" x-show="boite?.google">Google donne ce code de 16 lettres dans votre compte : Sécurité, Validation en deux étapes, Mots de passe des applications. Il ouvre les mails, pas l’agenda ni le Drive.</p>
                    <x-core::champ nom="mot_de_passe" libelle="Mot de passe" type="password" requis autocomplete="new-password" />
                    <div class="rounded-xl border border-trait p-3" x-show="! boite?.google">
                        <button type="button" class="flex w-full items-center justify-between gap-2 text-sm font-bold text-left" @click="reglages = ! reglages" :aria-expanded="reglages">
                            <span class="min-w-0 truncate">Serveur : <span x-text="boite?.serveur"></span></span>
                            <span class="aide" x-text="reglages ? 'Masquer' : 'Modifier'"></span>
                        </button>
                        <p class="aide m-0 mt-1" x-show="boite?.suggere">Nom proposé d’après votre adresse. Je le vérifie avant d’envoyer le mot de passe.</p>
                        <div x-show="reglages" class="mt-3 flex flex-col gap-3">
                            <div class="grid grid-cols-[1fr_90px] gap-3">
                                <x-core::champ nom="serveur" libelle="Serveur entrant" ::value="boite?.serveur" x-on:input="boite.serveur = $event.target.value" requis />
                                <x-core::champ nom="port" libelle="Port" type="number" ::value="boite?.port" requis />
                            </div>
                            <p class="aide m-0">Dans cPanel : Comptes de messagerie, puis « Connecter des appareils » en face de l’adresse. Recopiez la ligne « Serveur entrant ».</p>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-blanc" @click="boite = null">Annuler</button>
                        <button class="btn btn-noir"><x-core::icone nom="check" /> Essayer et connecter</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-core::layouts.app>
