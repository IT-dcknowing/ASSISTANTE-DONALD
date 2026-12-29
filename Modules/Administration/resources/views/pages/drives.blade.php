<x-core::layouts.app titre="Google Drives">
    <div class="mb-4">
        <a href="{{ route('admin.connexions.index') }}" class="btn btn-blanc btn-sm">← Retour aux connexions</a>
    </div>

    <x-core::titre surtitre="Super administration" titre="Google Drives connectés" sous="Connectez autant de Google Drive que nécessaire (Cabinet @dcknowing.com, Personnel @gmail.com, etc.). Tous les secrets sont chiffrés en base." />

    <div class="grid lg:grid-cols-2 gap-6 items-start">
        {{-- Ajouter un Google Drive --}}
        <div class="carte p-6 flex flex-col gap-5">
            <div>
                <h2 class="text-lg m-0 mb-1">Connecter un Google Drive</h2>
                <p class="aide m-0 mb-3">Choisissez votre compte Google (Cabinet ou Personnel) en un clic : aucun ID ou jeton à copier.</p>
                <a href="{{ route('google.oauth.rediriger', 'drive') }}" class="btn btn-or w-full" data-navigation="complete" data-sans-prechargement>
                    <x-core::icone nom="dossier" /> Connecter avec Google (1 clic)
                </a>
            </div>

            <details class="border-t border-trait pt-4">
                <summary class="cursor-pointer text-sm font-medium text-gris">Configuration manuelle avancée (ID & Refresh token)</summary>
                <form method="POST" action="{{ route('admin.drives.store') }}" class="flex flex-col gap-4 mt-4" autocomplete="off">
                    @csrf
                    <div class="grid sm:grid-cols-2 gap-3">
                        <div>
                            <label class="micro block mb-1.5" for="type">Type</label>
                            <select id="type" name="type" class="saisie">
                                <option value="cabinet">Drive Cabinet</option>
                                <option value="personnel">Drive Personnel</option>
                                <option value="autre">Autre Drive</option>
                            </select>
                        </div>
                        <x-core::champ nom="libelle" libelle="Nom affiché" placeholder="Ex. Drive Cabinet DCK" requis />
                    </div>

                    <x-core::champ nom="email" libelle="Compte Google associé (facultatif)" type="email" autocomplete="new-password" readonly data-sans-autofill />
                    <x-core::champ nom="client_id" libelle="Client ID Google" autocomplete="new-password" readonly data-sans-autofill requis />
                    <x-core::champ nom="client_secret" libelle="Client secret Google" type="password" autocomplete="new-password" readonly data-sans-autofill requis />
                    <x-core::champ nom="refresh_token" libelle="Refresh token (scope Drive)" type="password" autocomplete="new-password" readonly data-sans-autofill requis />
                    <x-core::champ nom="dossier_id" libelle="ID du dossier racine (facultatif)" autocomplete="new-password" readonly data-sans-autofill />

                    <button class="btn btn-noir w-full"><x-core::icone nom="plus" /> Enregistrer manuellement</button>
                </form>
            </details>
        </div>

        {{-- Liste des Google Drives enregistrés --}}
        <div class="carte p-6 flex flex-col gap-4">
            <h2 class="text-lg m-0">Drives enregistrés ({{ $drives->count() }})</h2>

            @forelse($drives as $drive)
                <div class="p-4 rounded-xl border border-trait flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2 mb-1">
                            <span class="badge {{ $drive->type === 'cabinet' ? 'b-noir' : 'b-or' }}">{{ ucfirst($drive->type) }}</span>
                            <span class="font-bold text-sm truncate">{{ $drive->libelle }}</span>
                            <span class="badge {{ $drive->actif ? 'b-ok' : 'b-neutre' }}">{{ $drive->actif ? 'Actif' : 'En pause' }}</span>
                        </div>
                        <p class="aide m-0 truncate">{{ $drive->email ?: 'Compte Google' }}@if($drive->dossier_id) · Dossier {{ $drive->dossier_id }}@endif</p>
                    </div>
                    <div class="flex items-center gap-1">
                        <form method="POST" action="{{ route('admin.drives.basculer', $drive) }}">
                            @csrf
                            <button class="btn btn-blanc btn-sm">{{ $drive->actif ? 'Pause' : 'Activer' }}</button>
                        </form>
                        <form method="POST" action="{{ route('admin.drives.destroy', $drive) }}" data-confirmer="Supprimer le Drive « {{ $drive->libelle }} » ?">
                            @csrf @method('DELETE')
                            <button class="btn btn-texte btn-sm btn-icone" aria-label="Supprimer {{ $drive->libelle }}"><x-core::icone nom="poubelle" taille="15" /></button>
                        </form>
                    </div>
                </div>
            @empty
                <p class="aide m-0">Aucun Google Drive enregistré ici pour le moment.</p>
            @endforelse
        </div>
    </div>
</x-core::layouts.app>
