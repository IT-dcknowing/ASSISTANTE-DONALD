<x-core::layouts.app titre="Sécurité">
    <x-core::titre surtitre="Sécurité du compte" titre="Vos données, verrouillées" sous="Double authentification, appareils connectés et historique : les actions sensibles demandent une confirmation." />

    <div class="grid lg:grid-cols-[1fr_380px] gap-6 items-start">
        <div class="flex flex-col gap-6">
            @if($codes)
                <section class="p-5 rounded-2xl bg-or-pale border border-or">
                    <p class="font-bold text-sm">Codes de secours : notez-les maintenant, ils ne seront plus affichés.</p>
                    <p class="text-sm mt-1">Chacun ouvre Donalde une fois, même si le téléphone est perdu ou si le mail n’arrive pas.</p>
                    <ul class="grid grid-cols-2 gap-2 mt-3 font-mono text-sm">
                        @foreach($codes as $code)<li>{{ $code }}</li>@endforeach
                    </ul>
                </section>
            @endif

            <section class="carte p-6" data-code-mail>
                <div class="flex items-start justify-between gap-4 flex-wrap">
                    <div>
                        <p class="micro">Double authentification</p>
                        <h2 class="text-xl mt-1">Code envoyé par mail</h2>
                        <p class="muted text-sm mt-1 max-w-xl">Après le mot de passe, un code à 6 chiffres part vers l’adresse choisie. Rien à installer.</p>
                    </div>
                    <span class="badge {{ $utilisateur->codeMailActif() ? 'b-ok' : '' }}">{{ $utilisateur->codeMailActif() ? 'Actif' : ($codeMailPret ? 'Désactivé' : \Modules\Core\Support\Configuration::PAS_TERMINEE) }}</span>
                </div>

                @if($utilisateur->codeMailActif())
                    <p class="text-sm mt-4">Le code part vers <b class="break-all">{{ $utilisateur->code_mail_adresse }}</b>. Codes de secours restants : <b>{{ $utilisateur->codesSecoursRestants() }}</b>.</p>
                    @if($utilisateur->codesSecoursRestants() < 3)
                        <p class="text-sm mt-1 text-alerte">Il vous reste peu de codes de secours : créez-en de nouveaux.</p>
                    @endif
                    <div class="flex gap-2 mt-4 flex-wrap">
                        <form method="POST" action="{{ route('core.securite.codes') }}">@csrf<button class="btn btn-blanc btn-sm"><x-core::icone nom="report" /> Nouveaux codes de secours</button></form>
                        <form method="POST" action="{{ route('core.securite.code-mail.desactiver') }}" data-confirmer="Ne plus demander de code reçu par mail à la connexion ?">@csrf @method('DELETE')<button class="btn btn-texte btn-sm text-alerte"><x-core::icone nom="fermer" /> Désactiver</button></form>
                    </div>
                @elseif(! $codeMailPret)
                    <p class="text-sm mt-4">Il manque la boîte qui envoie les codes. L’équipe technique la règle dans la console : Clés et connexions, E-mails, « Code par mail ».</p>
                @else
                    <form method="POST" action="{{ route('core.securite.code-mail.essai') }}" class="mt-5 flex gap-3 items-end flex-wrap">
                        @csrf
                        <x-core::champ nom="adresse" libelle="1. Adresse qui reçoit le code" type="email" :valeur="$essaiVers" requis autocomplete="email" class="min-w-[260px]" />
                        <button class="btn {{ $essaiVers ? 'btn-blanc' : 'btn-or' }}"><x-core::icone nom="mail" /> {{ $essaiVers ? 'Renvoyer un essai' : 'Envoyer un essai' }}</button>
                    </form>
                    <p class="aide mt-2">Choisissez une boîte que vous pouvez ouvrir sans passer par Donalde.</p>
                    @if($essaiVers)
                        <form method="POST" action="{{ route('core.securite.code-mail.activer') }}" class="mt-5 flex gap-3 items-end flex-wrap">
                            @csrf
                            <x-core::champ nom="code_mail" libelle="2. Code reçu" requis autocomplete="one-time-code" inputmode="numeric" class="max-w-[200px]" />
                            <button class="btn btn-noir"><x-core::icone nom="check" /> Activer</button>
                        </form>
                        <p class="aide mt-2">Tant que ce code n’est pas recopié, rien ne change à votre connexion.</p>
                    @endif
                @endif
            </section>

            <section class="carte p-6">
                <div class="flex items-start justify-between gap-4 flex-wrap">
                    <div>
                        <p class="micro">Double authentification</p>
                        <h2 class="text-xl mt-1">Application d'authentification (TOTP)</h2>
                        <p class="muted text-sm mt-1 max-w-xl">Google Authenticator, Microsoft Authenticator, 1Password… Obligatoire pour l'espace d'administration et, demain, pour valider un paiement.</p>
                    </div>
                    @if($utilisateur->applicationActive())
                        <span class="badge b-ok"><x-core::icone nom="check" taille="14" /> Active</span>
                    @else
                        <span class="badge b-alerte">Inactive</span>
                    @endif
                </div>

                @if($secret)
                    <div class="mt-5 grid gap-4">
                        <ol class="text-sm flex flex-col gap-2 list-decimal pl-5">
                            <li>Dans votre application, ajoutez un compte avec cette clé : <span class="font-mono font-bold break-all select-all">{{ trim(chunk_split($secret, 4, ' ')) }}</span></li>
                            <li>Sur téléphone, vous pouvez aussi <a href="{{ $uri }}" class="font-bold">ouvrir directement l'application</a>.</li>
                            <li>Saisissez le code affiché pour confirmer.</li>
                        </ol>
                        <form method="POST" action="{{ route('core.securite.confirmer') }}" class="flex gap-3 items-end flex-wrap">
                            @csrf
                            <x-core::champ nom="code" libelle="Code à 6 chiffres" requis autocomplete="one-time-code" inputmode="numeric" class="max-w-[200px]" />
                            <button class="btn btn-noir"><x-core::icone nom="check" /> Confirmer</button>
                        </form>
                    </div>
                @elseif($utilisateur->applicationActive())
                    <p class="text-sm mt-4">Codes de secours restants : <b>{{ $utilisateur->codesSecoursRestants() }}</b></p>
                    <div class="flex gap-2 mt-4 flex-wrap">
                        <form method="POST" action="{{ route('core.securite.codes') }}">@csrf<button class="btn btn-blanc btn-sm"><x-core::icone nom="report" /> Nouveaux codes de secours</button></form>
                        <form method="POST" action="{{ route('core.securite.desactiver') }}">@csrf @method('DELETE')<button class="btn btn-texte btn-sm text-alerte"><x-core::icone nom="fermer" /> Désactiver</button></form>
                    </div>
                @else
                    <form method="POST" action="{{ route('core.securite.preparer') }}" class="mt-5">@csrf<button class="btn btn-or"><x-core::icone nom="bouclier" /> Activer l’application</button></form>
                @endif
            </section>

            <form method="POST" action="{{ route('core.securite.mot-de-passe') }}" class="carte p-6 grid sm:grid-cols-3 gap-4 items-end">
                @csrf @method('PUT')
                <div class="sm:col-span-3"><p class="micro">Mot de passe</p><h2 class="text-xl mt-1">Changer de mot de passe</h2><p class="aide">12 caractères minimum, majuscules, minuscules et chiffres ; les mots de passe ayant fuité sont refusés.</p></div>
                <x-core::champ nom="mot_de_passe_actuel" libelle="Actuel" type="password" requis autocomplete="current-password" />
                <x-core::champ nom="password" libelle="Nouveau" type="password" requis autocomplete="new-password" />
                <x-core::champ nom="password_confirmation" libelle="Confirmation" type="password" requis autocomplete="new-password" />
                <div class="sm:col-span-3 flex justify-end"><button class="btn btn-noir btn-sm"><x-core::icone nom="cadenas" /> Modifier</button></div>
            </form>

            <section class="carte">
                <div class="p-5 border-b border-trait flex items-center justify-between gap-3 flex-wrap">
                    <div><p class="micro">Appareils</p><h2 class="text-lg mt-1">Sessions ouvertes</h2></div>
                    <form method="POST" action="{{ route('core.securite.sessions') }}">@csrf @method('DELETE')<button class="btn btn-blanc btn-sm"><x-core::icone nom="sortir" /> Déconnecter les autres appareils</button></form>
                </div>
                @forelse($sessions->take(8) as $session)
                    <div class="ligne text-sm">
                        <x-core::icone nom="serveur" />
                        <span class="flex-1 min-w-0 truncate">{{ $session['appareil'] }} <span class="muted">· {{ $session['ip'] }}</span></span>
                        @if($session['courante'])<span class="badge b-or">Cet appareil</span>@endif
                        <span class="aide">{{ $session['activite']->diffForHumans() }}</span>
                    </div>
                @empty
                    <x-core::vide icone="serveur" texte="Aucune session listée." />
                @endforelse
                @if($sessions->count() > 8)
                    <p class="aide px-5 py-3">Et {{ $sessions->count() - 8 }} session(s) plus ancienne(s) : « Déconnecter les autres appareils » les ferme toutes.</p>
                @endif
            </section>
        </div>

        <section class="carte">
            <div class="p-5 border-b border-trait"><p class="micro">Historique</p><h2 class="text-lg mt-1">Événements de sécurité</h2></div>
            @forelse($evenements as $evenement)
                <div class="ligne text-sm">
                    <span class="flex-1 min-w-0 truncate">{{ $evenement->libelle() }}</span>
                    <span class="aide whitespace-nowrap">{{ $evenement->ip }} · {{ $evenement->created_at->diffForHumans() }}</span>
                </div>
            @empty
                <x-core::vide icone="journal" texte="Rien pour l'instant." />
            @endforelse
        </section>
    </div>
</x-core::layouts.app>
