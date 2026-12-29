{{-- Créer l'application Microsoft de Donalde, une seule fois. $console : affiché là où se collent les deux valeurs. --}}
@php($retourMicrosoft = route('microsoft.oauth.callback'))
<div class="text-sm flex flex-col gap-3" data-guide-microsoft>
    <p class="m-0"><b>Une seule application pour Donalde, créée une fois.</b> Ensuite, chaque compte Hotmail ou Outlook.com se relie d’un clic.</p>
    <ol class="list-decimal pl-5 flex flex-col gap-2 m-0">
        <li>Ouvrez <a href="https://entra.microsoft.com" target="_blank" rel="noopener noreferrer" class="font-bold">entra.microsoft.com</a> avec un compte Azure. Pas encore de compte ? <a href="https://azure.microsoft.com/free" target="_blank" rel="noopener noreferrer" class="font-bold">Créez-le ici</a> : Microsoft peut demander une carte bancaire.</li>
        <li>Allez dans <b>Entra ID</b>, <b>App registrations</b>, <b>New registration</b>. Nom : Donalde. Comptes acceptés : <b>Personal accounts only</b>.</li>
        <li>Adresse de retour (<b>Redirect URI</b>), type <b>Web</b> :
            <span class="mt-1 flex flex-wrap items-center gap-2" x-data="{ copie: false }">
                <code class="break-all select-all rounded-lg bg-or-pale border border-or px-2 py-1 text-xs">{{ $retourMicrosoft }}</code>
                <button type="button" class="btn btn-blanc btn-sm" @click="navigator.clipboard?.writeText(@js($retourMicrosoft)).then(() => { copie = true; setTimeout(() => copie = false, 2000); })"><x-core::icone nom="copier" taille="14" /> <span x-text="copie ? 'Copié' : 'Copier'"></span></button>
            </span>
            Puis <b>Register</b>.
        </li>
        <li>Page <b>Overview</b> : copiez <b>Application (client) ID</b>.</li>
        <li><b>Certificates &amp; secrets</b>, <b>New client secret</b> : copiez tout de suite la colonne <b>Value</b>, pas « Secret ID ». Notez sa date de fin : il faudra le refaire ce jour-là.</li>
        <li>{{ $console ? 'Collez les deux valeurs ci-dessous et enregistrez.' : 'Collez les deux valeurs dans la console de Donalde : Clés et connexions, E-mails, Microsoft (Hotmail).' }}</li>
        <li>Dans la boîte Hotmail, sur Outlook.com : Paramètres, Courrier, <b>Transfert et IMAP</b>, autorisez IMAP. Puis, dans Donalde, page Connexions : <b>Connecter avec Microsoft</b>.</li>
    </ol>
    <p class="aide m-0">Si les menus sont en français : Inscriptions d’applications, Nouvelle inscription, Vue d’ensemble, Certificats et secrets, colonne Valeur.</p>
</div>
