<x-core::layouts.app titre="Connexions">
    <div x-data="{ boiteDck: null }">
        <x-core::titre surtitre="Mes accès" titre="Connecter vos comptes en 1 clic" sous="Reliez vos comptes Google (Drive, Gmail, Agenda) en 1 clic ou saisissez simplement le mot de passe de vos boîtes DC-KNOWING." />

        <div class="grid md:grid-cols-3 gap-6 items-start">
            {{-- 1. Google Drive --}}
            <div class="carte p-6 flex flex-col gap-4">
                <div class="flex items-start gap-3">
                    <span class="avatar-carre"><x-core::icone nom="dossier" /></span>
                    <div>
                        <h2 class="text-lg m-0">Google Drive</h2>
                        <p class="aide m-0">Permet à Donald de consulter et classer vos documents.</p>
                    </div>
                </div>

                <a href="{{ route('google.oauth.rediriger', ['cible' => 'drive', 'retour' => 'admin']) }}" class="btn btn-or w-full">
                    <x-core::icone nom="plus" /> Connecter un Google Drive
                </a>

                <div class="border-t border-trait pt-3 flex flex-col gap-2">
                    @forelse($drives as $drive)
                        <div class="flex items-center justify-between gap-2 text-sm">
                            <span class="truncate">{{ $drive->email ?: $drive->libelle }}</span>
                            <div class="flex items-center gap-1.5 flex-none">
                                <span class="badge b-ok">Connecté</span>
                                <form method="POST" action="{{ route('core.mes-connexions.delier', ['drive', $drive->id]) }}">
                                    @csrf
                                    <button class="btn btn-blanc btn-sm text-alerte">Délier</button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <p class="aide m-0">Aucun Drive connecté.</p>
                    @endforelse
                </div>
            </div>

            {{-- 2. Gmail --}}
            <div class="carte p-6 flex flex-col gap-4">
                <div class="flex items-start gap-3">
                    <span class="avatar-carre"><x-core::icone nom="courriel" /></span>
                    <div>
                        <h2 class="text-lg m-0">Mail Google (Gmail)</h2>
                        <p class="aide m-0">Permet à Donald de lire et résumer vos boîtes Gmail.</p>
                    </div>
                </div>

                <a href="{{ route('google.oauth.rediriger', ['cible' => 'mail', 'retour' => 'admin']) }}" class="btn btn-or w-full">
                    <x-core::icone nom="plus" /> Connecter un compte Gmail
                </a>

                <div class="border-t border-trait pt-3 flex flex-col gap-2">
                    @forelse($boitesGoogle as $boite)
                        <div class="flex items-center justify-between gap-2 text-sm">
                            <span class="truncate">{{ $boite->identifiant }}</span>
                            <div class="flex items-center gap-1.5 flex-none">
                                <span class="badge b-ok">Connecté</span>
                                <form method="POST" action="{{ route('core.mes-connexions.delier', ['boite', $boite->id]) }}">
                                    @csrf
                                    <button class="btn btn-blanc btn-sm text-alerte">Délier</button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <p class="aide m-0">Aucun compte Gmail connecté.</p>
                    @endforelse
                </div>
            </div>

            {{-- 3. Google Agenda --}}
            <div class="carte p-6 flex flex-col gap-4">
                <div class="flex items-start gap-3">
                    <span class="avatar-carre"><x-core::icone nom="agenda" /></span>
                    <div>
                        <h2 class="text-lg m-0">Google Agenda</h2>
                        <p class="aide m-0">Synchronise vos rendez-vous avec votre calendrier Google.</p>
                    </div>
                </div>

                <a href="{{ route('google.oauth.rediriger', ['cible' => 'agenda', 'retour' => 'admin']) }}" class="btn btn-or w-full">
                    <x-core::icone nom="plus" /> Connecter un Google Agenda
                </a>

                <div class="border-t border-trait pt-3 flex flex-col gap-2 text-sm">
                    <div class="flex items-center justify-between gap-2">
                        <span>Agenda principal</span>
                        <div class="flex items-center gap-1.5">
                            <span class="badge {{ $agendaConnecte ? 'b-ok' : 'b-neutre' }}">{{ $agendaConnecte ? 'Connecté' : 'Non connecté' }}</span>
                            @if($agendaConnecte)
                                <form method="POST" action="{{ route('core.mes-connexions.delier', ['agenda', 1]) }}">
                                    @csrf
                                    <button class="btn btn-blanc btn-sm text-alerte">Délier</button>
                                </form>
                            @endif
                        </div>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span>Agenda secondaire</span>
                        <div class="flex items-center gap-1.5">
                            <span class="badge {{ $agendaSecondaire ? 'b-ok' : 'b-neutre' }}">{{ $agendaSecondaire ? 'Connecté' : 'Optionnel' }}</span>
                            @if($agendaSecondaire)
                                <form method="POST" action="{{ route('core.mes-connexions.delier', ['agenda', 2]) }}">
                                    @csrf
                                    <button class="btn btn-blanc btn-sm text-alerte">Délier</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Boîtes professionnelles DC-KNOWING (saisie directe du mot de passe par l'Admin) --}}
        <div class="carte p-6 mt-6">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h3 class="text-base m-0">Boîtes professionnelles DC-KNOWING</h3>
                    <p class="aide m-0">Pré-configurées par l’équipe technique : cliquez sur une boîte pour saisir ou mettre à jour son mot de passe.</p>
                </div>
            </div>

            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
                @forelse($boitesDck as $boite)
                    @php($ok = $boite->actif && blank($boite->derniere_erreur) && filled($boite->mot_de_passe))
                    <div class="border border-trait rounded-xl p-4 flex flex-col gap-3 bg-white">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="font-bold text-sm truncate m-0">{{ $boite->libelle }}</p>
                                <p class="aide truncate m-0">{{ $boite->identifiant }}</p>
                            </div>
                            <span class="badge {{ $ok ? 'b-ok' : 'b-attention' }}">{{ $ok ? 'Connectée' : 'À connecter' }}</span>
                        </div>
                        @if($boite->derniere_erreur)
                            <p class="text-xs text-alerte m-0 line-clamp-2">{{ $boite->derniere_erreur }}</p>
                        @endif
                        <div class="flex items-center gap-2">
                            <button type="button"
                                    class="btn {{ $ok ? 'btn-blanc' : 'btn-or' }} btn-sm flex-1"
                                    @click="boiteDck = { id: {{ $boite->id }}, libelle: @js($boite->libelle), identifiant: @js($boite->identifiant), action: @js(route('core.mes-connexions.dck.mot-de-passe', $boite)) }">
                                <x-core::icone nom="cle" taille="15" /> {{ $ok ? 'Modifier le mot de passe' : 'Mettre le mot de passe' }}
                            </button>
                            @if($ok)
                                <form method="POST" action="{{ route('core.mes-connexions.delier', ['boite-dck', $boite->id]) }}">
                                    @csrf
                                    <button class="btn btn-blanc btn-sm text-alerte">Délier</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="aide m-0">Aucune boîte DC-KNOWING configurée par le Super Admin.</p>
                @endforelse
            </div>
        </div>

        {{-- Pop-up mot de passe boîte DC-KNOWING --}}
        <div x-cloak x-show="boiteDck" x-transition.opacity class="fixed inset-0 z-50 bg-black/50 backdrop-blur-sm flex items-center justify-center p-4" @click.self="boiteDck = null" @keydown.escape.window="boiteDck = null">
            <div class="carte w-full max-w-md p-6 bg-white shadow-2xl" x-show="boiteDck" x-transition>
                <div class="flex items-start justify-between gap-3 mb-4">
                    <div>
                        <p class="micro m-0">Boîte DC-KNOWING</p>
                        <h3 class="text-lg m-0 mt-1" x-text="boiteDck?.identifiant"></h3>
                    </div>
                    <button type="button" class="btn btn-texte btn-icone" @click="boiteDck = null" aria-label="Fermer"><x-core::icone nom="fermer" /></button>
                </div>

                <form method="POST" :action="boiteDck?.action" class="flex flex-col gap-4">
                    @csrf
                    <div>
                        <label for="mot-de-passe-dck" class="libelle">Mot de passe de la messagerie</label>
                        <input id="mot-de-passe-dck" name="mot_de_passe" type="password" required autocomplete="new-password"
                               class="saisie" placeholder="Saisissez le mot de passe de cette adresse"
                               x-effect="boiteDck && $nextTick(() => $el.focus())">
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-blanc" @click="boiteDck = null">Annuler</button>
                        <button class="btn btn-noir"><x-core::icone nom="check" /> Enregistrer et connecter</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-core::layouts.app>
