<x-core::layouts.app titre="Alertes">
    <x-core::titre surtitre="Alertes" titre="Être prévenu sans ouvrir Donalde" sous="Rendez-vous, relances et urgences arrivent sur vos appareils, même quand l’application est fermée." />

    <div class="grid lg:grid-cols-[1fr_360px] gap-6 items-start">
        <div class="flex flex-col gap-6 min-w-0">
            <section class="carte p-6" data-alertes data-cle="{{ $clePublique }}" data-url-navigateur="{{ route('core.alertes.navigateur') }}" data-url-android="{{ route('core.alertes.android') }}">
                <p class="micro">Cet appareil</p>
                <h2 class="text-xl mt-1" data-alertes-etat>Vérification…</h2>
                <p class="text-sm muted mt-2" data-alertes-aide></p>
                <div class="flex flex-wrap gap-2 mt-4">
                    <button type="button" class="btn btn-or" data-alertes-activer hidden><x-core::icone nom="cloche" /> Activer sur cet appareil</button>
                </div>
                {{-- Montré seulement par l'application Android (resources/js/alertes.js). --}}
                <div class="mt-5 pt-5 border-t border-trait" data-plein-ecran hidden>
                    <h3 class="text-base" data-plein-ecran-etat></h3>
                    <p class="text-sm muted mt-1" data-plein-ecran-aide aria-live="polite"></p>
                    <div class="flex flex-wrap gap-2 mt-3">
                        <button type="button" class="btn btn-or btn-sm" data-plein-ecran-autoriser hidden>Autoriser</button>
                        <button type="button" class="btn btn-blanc btn-sm" data-plein-ecran-essai><x-core::icone nom="cloche" taille="15" /> Essayer dans 10 secondes</button>
                    </div>
                </div>
            </section>

            <section class="carte">
                <div class="p-5 border-b border-trait flex flex-wrap items-center justify-between gap-3">
                    <div><p class="micro">Appareils prévenus</p><h2 class="text-lg mt-1">{{ $appareils->count() ?: 'Aucun' }} appareil{{ $appareils->count() > 1 ? 's' : '' }}</h2></div>
                    @if($appareils->isNotEmpty())
                        <form method="POST" action="{{ route('core.alertes.essai') }}">@csrf<button class="btn btn-blanc btn-sm"><x-core::icone nom="envoyer" /> Envoyer une alerte d’essai</button></form>
                    @endif
                </div>
                @forelse($appareils as $appareil)
                    <div class="ligne">
                        <x-core::icone :nom="$appareil->type === 'android' ? 'telephone' : 'applications'" />
                        <span class="flex-1 min-w-0">
                            <span class="font-bold block truncate">{{ $appareil->nom }}</span>
                            <span class="aide block">Dernier contact {{ $appareil->actif_le?->diffForHumans() ?? 'inconnu' }}</span>
                        </span>
                        <form method="POST" action="{{ route('core.alertes.destroy', $appareil) }}" data-confirmer="Ne plus envoyer d’alertes sur « {{ $appareil->nom }} » ?">@csrf @method('DELETE')<button class="btn btn-texte btn-icone btn-sm" aria-label="Retirer {{ $appareil->nom }}"><x-core::icone nom="poubelle" /></button></form>
                    </div>
                @empty
                    <x-core::vide icone="cloche" texte="Activez les alertes depuis chaque téléphone ou ordinateur à prévenir." />
                @endforelse
            </section>
        </div>

        <aside class="flex flex-col gap-6 min-w-0">
            <section class="carte p-5">
                <p class="micro">Travail autonome</p>
                @if($etat['veille_active'])
                    <h2 class="text-lg mt-1">Donalde veille</h2>
                    <p class="text-sm muted mt-1">Dernier passage {{ $etat['dernier_passage']->diffForHumans() }}, sans que personne soit connecté.</p>
                @else
                    <h2 class="text-lg mt-1 text-alerte">Donalde ne tourne pas seule</h2>
                    <p class="text-sm muted mt-1">{{ $etat['dernier_passage'] ? 'Dernier passage '.$etat['dernier_passage']->diffForHumans().'.' : 'Aucun passage enregistré.' }} Le planificateur du serveur est à vérifier : sans lui, aucune alerte ne part.</p>
                @endif
                @if($etat['file_bloquee'])
                    <p class="text-sm text-alerte mt-3 mb-0">Des envois attendent depuis plus de 15 minutes : le service de file d’attente du serveur est arrêté. Les briefings et rapports ne partent plus.</p>
                @endif
            </section>

            <section class="carte p-5">
                <p class="micro">Confidentialité</p>
                <h2 class="text-lg mt-1">{{ $detail ? 'Détail affiché' : 'Notifications discrètes' }}</h2>
                <p class="text-sm muted mt-1">{{ $detail ? 'Le titre et le détail s’affichent dans les notifications du navigateur, y compris sur l’écran verrouillé.' : 'Le navigateur affiche seulement « Rendez-vous à 14h30 », sans nom ni détail. L’application Android montre le détail une fois le téléphone déverrouillé.' }}</p>
                <form method="POST" action="{{ route('core.alertes.detail') }}" class="mt-3">
                    @csrf @method('PUT')
                    <input type="hidden" name="detail" value="{{ $detail ? 0 : 1 }}">
                    <button class="btn btn-blanc btn-sm">{{ $detail ? 'Masquer le détail' : 'Afficher le détail' }}</button>
                </form>
            </section>

            <p class="aide">Les délais et les heures sans son se règlent dans <a href="{{ route('core.reglages') }}">Réglages</a>.</p>
        </aside>
    </div>
</x-core::layouts.app>
