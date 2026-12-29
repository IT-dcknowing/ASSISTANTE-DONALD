<x-core::layouts.auth titre="Connexion">
    <p class="micro text-or-brun">Accès réservé</p>
    <h2 class="text-2xl mt-2">Connexion à <span class="script text-4xl font-normal align-middle">Donalde</span></h2>
    <p class="muted text-sm mt-1">Saisissez vos identifiants pour retrouver votre journée.</p>

    <form method="POST" action="{{ route('core.connexion') }}" class="mt-6 flex flex-col gap-4">
        @csrf
        <x-core::champ nom="email" libelle="Adresse e-mail" type="email" requis autocomplete="username" autofocus />
        <x-core::champ nom="password" libelle="Mot de passe" type="password" requis autocomplete="current-password" />
        <div class="flex items-center justify-between gap-3 flex-wrap">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="souvenir" value="1" class="accent-black w-4 h-4"> Rester connecté</label>
            <a href="{{ route('core.mot-de-passe.demande') }}" class="text-sm font-bold text-black">Mot de passe oublié ?</a>
        </div>
        <button class="btn btn-noir btn-lg w-full mt-1"><x-core::icone nom="cadenas" /> Se connecter</button>
    </form>
    @if(! str_contains((string) request()->userAgent(), 'DonaldAndroid') && Route::has('mobile.telecharger'))
        <a href="{{ route('mobile.telecharger') }}" class="mt-6 pt-5 border-t border-trait flex items-center justify-center gap-2 text-sm font-bold text-black no-underline"><x-core::icone nom="telephone" taille="16" /> Installer l’application Android</a>
    @endif
</x-core::layouts.auth>
