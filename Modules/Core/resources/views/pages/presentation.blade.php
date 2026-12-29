<x-core::layouts.base titre="Présentation">
<main class="min-h-screen px-5 py-10 md:py-16">
    <div class="max-w-2xl mx-auto flex flex-col gap-6">
        <x-core::marque grand />
        <h1 class="text-3xl md:text-4xl m-0">L’assistante personnelle d’un dirigeant</h1>
        <p class="m-0">Donalde est une application privée de DC-KNOWING. Elle aide une seule personne, son propriétaire, à suivre ses messages, ses rendez-vous, ses documents et ses tâches.</p>
        <div class="carte p-6">
            <h2 class="text-lg m-0">Pourquoi relier un compte Google ou Microsoft</h2>
            <ul class="mt-3 mb-0 pl-5 list-disc flex flex-col gap-2 text-sm">
                <li><strong>Mails :</strong> Donalde les lit pour les résumer, les classer par échéance et rappeler ceux qui attendent une réponse. Elle ne supprime rien et ne marque rien comme lu.</li>
                <li><strong>Agenda :</strong> elle lit les rendez-vous pour les rappeler, et y ajoute ceux que son propriétaire lui demande.</li>
                <li><strong>Drive :</strong> elle retrouve et lit un document quand il est demandé, et y enregistre une note sur demande.</li>
            </ul>
        </div>
        <p class="m-0 text-sm">L’accès est réservé aux personnes autorisées par DC-KNOWING. Il n’y a pas d’inscription publique.</p>
        <p class="m-0 flex flex-wrap gap-3">
            <a href="{{ route('core.confidentialite') }}" class="btn btn-or">Règles de confidentialité</a>
            <a href="{{ route('login') }}" class="btn btn-blanc">Se connecter</a>
        </p>
    </div>
</main>
</x-core::layouts.base>
