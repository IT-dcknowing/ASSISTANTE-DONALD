<x-core::layouts.auth titre="Application mobile">
    <p class="micro">Application Android</p>
    <h2 class="script text-5xl mt-2">Donald sur votre téléphone</h2>
    <p class="aide mt-3">Briefing, tâches, agenda, échéances clients et Donald à portée de voix, partout.</p>

    <div class="mt-4 rounded-xl bg-or-pale border border-or/40 px-3 py-2 overflow-hidden">
        <marquee behavior="scroll" direction="left" scrollamount="4" class="text-xs font-medium text-black">
            Application mobile Donald disponible · Téléchargez l’APK ci-dessous sans attendre, installez-le sur Android et retrouvez vos tâches, agendas, courriels et WhatsApp en direct.
        </marquee>
    </div>

    @if($version)
        <div class="mt-6 flex flex-col gap-3">
            <a href="{{ route('mobile.telecharger.fichier') }}" class="btn btn-noir w-full justify-center" data-sans-prechargement download>
                <x-core::icone nom="fleche" class="rotate-90" /> Télécharger l’APK · v{{ $version->version }}
            </a>
            <p class="aide text-center">{{ $version->tailleLisible() }} · publiée le {{ $version->created_at->translatedFormat('j F Y') }}</p>
        </div>

        @if($version->notes)
            <div class="mt-6 border-t border-trait pt-4">
                <p class="micro">Nouveautés</p>
                <p class="text-sm mt-2 whitespace-pre-line">{{ $version->notes }}</p>
            </div>
        @endif

        <ol class="mt-6 border-t border-trait pt-4 text-sm flex flex-col gap-2 list-decimal pl-5">
            <li>Ouvrez le fichier téléchargé sur votre téléphone Android.</li>
            <li>Autorisez l’installation depuis cette source si Android le demande.</li>
            <li>Connectez-vous avec vos identifiants Donald (et votre code de double authentification).</li>
        </ol>
        <p class="aide mt-4 break-all"><x-core::icone nom="bouclier" taille="12" /> Empreinte SHA-256 : <code>{{ $version->sha256 }}</code></p>
    @else
        <div class="mt-6 carte p-5 text-center">
            <x-core::icone nom="horloge" />
            <p class="font-semibold mt-2">L’application arrive bientôt.</p>
            <p class="aide">En attendant, ajoutez Donald à l’écran d’accueil depuis votre navigateur.</p>
        </div>
    @endif

    <p class="mt-6 text-center text-sm"><a href="{{ route('login') }}">Retour à la connexion</a></p>
</x-core::layouts.auth>
