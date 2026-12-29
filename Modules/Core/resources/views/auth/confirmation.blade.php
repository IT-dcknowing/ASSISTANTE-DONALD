<x-core::layouts.app titre="Confirmation">
    <div class="max-w-md mx-auto">
        <x-core::titre surtitre="Sécurité" titre="Confirmez votre identité" sous="Cette action est sensible. Ressaisissez votre mot de passe{{ $doubleAuth ? ' et votre code' : '' }} : la confirmation reste valable 10 minutes." />
        <form method="POST" action="{{ route('core.confirmation.confirmer') }}" class="carte p-6 flex flex-col gap-4">
            @csrf
            <x-core::champ nom="password" libelle="Mot de passe" type="password" requis autocomplete="current-password" autofocus />
            @if($doubleAuth)
                <x-core::champ nom="code" :libelle="$parMail ? 'Code reçu par mail, ou code de secours' : 'Code d’authentification'" requis autocomplete="one-time-code" />
            @endif
            <button class="btn btn-noir w-full"><x-core::icone nom="cadenas" /> Confirmer</button>
        </form>
        @if($parMail)
            <form method="POST" action="{{ route('core.confirmation.code') }}" class="mt-3">@csrf<button class="btn btn-blanc w-full"><x-core::icone nom="mail" /> M’envoyer un code par mail</button></form>
        @endif
    </div>
</x-core::layouts.app>
