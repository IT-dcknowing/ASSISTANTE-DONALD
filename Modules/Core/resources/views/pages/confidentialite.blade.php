@php($contact = str_ends_with((string) config('mail.from.address'), 'example.com') ? null : config('mail.from.address'))
<x-core::layouts.base titre="Confidentialité">
<main class="min-h-screen px-5 py-10 md:py-16">
    <article class="max-w-2xl mx-auto flex flex-col gap-6 text-sm leading-relaxed">
        <a href="{{ route('core.presentation') }}" class="text-black no-underline"><x-core::marque grand /></a>
        <h1 class="text-3xl md:text-4xl m-0">Règles de confidentialité</h1>
        <p class="m-0">Donalde est une application privée de DC-KNOWING, utilisée par son propriétaire et les personnes qu’il autorise.</p>

        <section><h2 class="text-lg m-0 mb-2">Ce que l’application lit</h2>
            <p class="m-0">Seulement les comptes que leur titulaire relie lui-même : ses messages et leurs documents joints, ses rendez-vous, et les fichiers de son Drive qu’il demande à consulter.</p></section>
        <section><h2 class="text-lg m-0 mb-2">À quoi cela sert</h2>
            <p class="m-0">À lui rendre service, et à rien d’autre : résumer et classer ses messages, rappeler ses échéances, tenir son agenda, retrouver ses documents. Ces données ne sont ni vendues, ni utilisées pour de la publicité, ni employées pour entraîner un modèle d’intelligence artificielle par DC-KNOWING.</p></section>
        <section><h2 class="text-lg m-0 mb-2">Où elles sont gardées</h2>
            <p class="m-0">Sur le serveur de l’application. Le texte complet des messages, les mots de passe et les autorisations d’accès y sont chiffrés. Les documents joints sont dans un dossier privé, sans adresse publique.</p></section>
        <section><h2 class="text-lg m-0 mb-2">Avec qui elles sont partagées</h2>
            <p class="m-0">Pour comprendre un message ou un document, l’application en envoie le contenu au service d’intelligence artificielle Claude, de la société Anthropic, qui renvoie le résumé. Elle n’envoie rien à d’autres personnes sans l’ordre du propriétaire.</p></section>
        <section><h2 class="text-lg m-0 mb-2">Données reçues de Google</h2>
            <p class="m-0">L’utilisation des informations reçues des API de Google respecte les <a href="https://developers.google.com/terms/api-services-user-data-policy" class="text-black font-bold" rel="noopener">règles de Google sur les données des utilisateurs des services d’API</a>, y compris les exigences d’utilisation limitée.</p></section>
        <section><h2 class="text-lg m-0 mb-2">Retirer l’accès et effacer</h2>
            <p class="m-0">Le titulaire peut déconnecter un compte, ou le supprimer avec tous ses messages, à tout moment depuis la page Connexions. Il peut aussi retirer l’accès depuis son compte Google ou Microsoft.@if($contact) Pour toute question : <a href="mailto:{{ $contact }}" class="text-black font-bold">{{ $contact }}</a>.@endif</p></section>
    </article>
</main>
</x-core::layouts.base>
