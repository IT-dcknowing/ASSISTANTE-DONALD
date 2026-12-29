<x-core::layouts.app titre="Envois">
    <x-core::titre surtitre="Correspondance" titre="Envois" sous="Les e-mails, SMS et WhatsApp que Donalde rédige pour vos correspondants. Rien ne part sans votre validation : ici, ou en répondant « envoie » à Donalde dans la discussion." />

    @unless($configuree)
        <div class="carte p-5 mb-6 flex items-start gap-3">
            <span class="badge b-attention">À brancher</span>
            <p class="text-sm">Configurer l’e-mail dans la console : le super administrateur renseigne le serveur d’envoi (rubrique « E-mail (SMTP) »). D’ici là, les messages validés attendent ici.</p>
        </div>
    @endunless

    <div class="flex flex-wrap items-center gap-2 mb-6">
        @foreach(['a-valider' => 'À valider', 'envoyes' => 'Envoyés', 'refuses' => 'Refusés'] as $cle => $libelle)
            <a href="{{ route('messages.index', ['onglet' => $cle]) }}" class="seg {{ $onglet === $cle ? 'actif' : '' }}">
                {{ $libelle }}@if($cle === 'a-valider' && $aValider > 0) <span class="badge b-or ml-1">{{ $aValider }}</span>@endif
            </a>
        @endforeach
    </div>

    <div class="grid gap-4 mb-10">
        @forelse($envois as $envoi)
            <section class="carte">
                <header class="p-5 border-b border-trait flex flex-wrap items-center gap-3">
                    <div class="flex-1 min-w-0">
                        <h2 class="text-lg truncate">{{ $envoi->objet }}</h2>
                        <p class="aide truncate">À {{ $envoi->destinataire() }}</p>
                    </div>
                    <span class="badge {{ $envoi->statut->badge() }}">{{ $envoi->statut->libelle() }}</span>
                </header>

                @if($envoi->estModifiable())
                    <form method="POST" action="{{ route('messages.valider', $envoi) }}" class="p-5 grid gap-4" data-confirmer="Envoyer ce message à {{ $envoi->destinataire_adresse }} ?">
                        @csrf
                        <div class="grid sm:grid-cols-2 gap-4">
                            <x-core::champ nom="destinataire_nom" libelle="Destinataire" :valeur="$envoi->destinataire_nom" />
                            <x-core::champ nom="destinataire_adresse" :libelle="$envoi->canal === 'mail' ? 'Adresse e-mail' : 'Numéro (international)'" :type="$envoi->canal === 'mail' ? 'email' : 'text'" :valeur="$envoi->destinataire_adresse" requis />
                        </div>
                        @if($envoi->canal === 'mail')
                            <x-core::champ nom="objet" libelle="Objet" :valeur="$envoi->objet" requis />
                        @endif
                        <x-core::champ nom="corps" libelle="Message" type="textarea" :valeur="$envoi->corps" rows="10" requis />
                        @if($envoi->statut === \Modules\Messages\Enums\StatutEnvoi::Echec)
                            <p class="aide erreur">L’envoi a échoué : vérifiez le réglage de ce canal dans la console, puis réessayez.</p>
                        @endif
                        <div class="flex flex-wrap items-center gap-2">
                            <button class="btn btn-or btn-sm"><x-core::icone nom="mail" taille="15" /> Valider et envoyer</button>
                            <span class="aide">Préparé {{ $envoi->prepare_par === 'donalde' ? 'par Donalde' : 'par vous' }} le {{ $envoi->created_at->format('d/m/Y à H\hi') }}</span>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('messages.refuser', $envoi) }}" class="px-5 pb-5" data-confirmer="Refuser ce message ? Il ne sera pas envoyé.">
                        @csrf
                        <button class="btn btn-texte btn-sm">Refuser</button>
                    </form>
                @else
                    <div class="p-5">
                        <p class="text-sm whitespace-pre-line">{{ $envoi->corps }}</p>
                        <p class="aide mt-4">
                            Préparé {{ $envoi->prepare_par === 'donalde' ? 'par Donalde' : 'par vous' }} le {{ $envoi->created_at->format('d/m/Y à H\hi') }}
                            @if($envoi->valide_le) · validé le {{ $envoi->valide_le->format('d/m/Y à H\hi') }}@if($envoi->validePar) par {{ $envoi->validePar->name }}@endif @endif
                            @if($envoi->envoye_le) · envoyé le {{ $envoi->envoye_le->format('d/m/Y à H\hi') }}@endif
                        </p>
                    </div>
                @endif
            </section>
        @empty
            <div class="carte"><x-core::vide icone="mail" texte="Aucun message dans cette rubrique." /></div>
        @endforelse
    </div>

    @if(Route::has('integrations.sms.envoyer'))
        <section class="carte p-5 mb-6">
            <h2 class="text-lg mb-1">Envoyer un SMS (Infobip)</h2>
            <p class="aide mb-4">Envoi manuel direct vers un numéro au format international (ex. 2250700000000).</p>
            <form method="POST" action="{{ route('integrations.sms.envoyer') }}" class="grid sm:grid-cols-3 gap-3 items-end" data-confirmer="Envoyer ce SMS maintenant ?">
                @csrf
                <x-core::champ nom="destinataire" libelle="Numéro destinataire" placeholder="2250700000000" requis />
                <div class="sm:col-span-2 flex flex-col sm:flex-row gap-3 items-stretch sm:items-end">
                    <div class="flex-1"><x-core::champ nom="message" libelle="Message SMS" placeholder="Votre message…" requis /></div>
                    <button class="btn btn-noir btn-sm"><x-core::icone nom="envoyer" taille="15" /> Envoyer le SMS</button>
                </div>
            </form>
        </section>
    @endif

    <section class="carte">
        <header class="p-5 border-b border-trait">
            <h2 class="text-lg">Activité de Donalde</h2>
            <p class="aide">Ce que Donalde a préparé ou fait récemment pour vous.</p>
        </header>
        @forelse($activite as $entree)
            <article class="ligne">
                <span class="aide w-28 flex-none">{{ $entree->created_at->format('d/m H\hi') }}</span>
                <span class="flex-1 min-w-0 truncate">{{ $entree->libelle() }}</span>
            </article>
        @empty
            <x-core::vide icone="donalde" texte="Aucune action de Donalde pour le moment." />
        @endforelse
    </section>
</x-core::layouts.app>
