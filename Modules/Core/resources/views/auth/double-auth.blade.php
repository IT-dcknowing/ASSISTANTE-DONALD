<x-core::layouts.auth titre="Double authentification">
    <h2 class="text-2xl">Vérification</h2>
    <p class="muted text-sm mt-1">
        @if($parMail)
            Saisissez le code à 6 chiffres reçu par mail{{ $application ? ', celui de votre application d’authentification' : '' }}, ou l’un de vos codes de secours.
        @else
            Saisissez le code à 6 chiffres de votre application d'authentification, ou l'un de vos codes de secours.
        @endif
    </p>

    @if($envoi)
        <p class="text-sm mt-4 p-3 rounded-xl border {{ $envoi['ok'] ? 'bg-or-pale border-or' : 'border-alerte text-alerte' }}" role="status">{{ $envoi['message'] }}</p>
    @endif

    <form method="POST" action="{{ route('core.double-auth.verifier') }}" class="mt-6 flex flex-col gap-4">
        @csrf
        <x-core::champ nom="code" libelle="Code" requis autocomplete="one-time-code" autofocus />
        <button class="btn btn-noir btn-lg w-full"><x-core::icone nom="bouclier" /> Vérifier</button>
    </form>

    <div class="mt-3 flex flex-col gap-2">
        @if($parMail)
            <form method="POST" action="{{ route('core.double-auth.renvoyer') }}">@csrf<button class="btn btn-blanc w-full"><x-core::icone nom="mail" /> Envoyer un autre code</button></form>
        @endif
        <a href="{{ route('login') }}" class="btn btn-texte"><x-core::icone nom="retour" /> Recommencer</a>
    </div>
</x-core::layouts.auth>
