<x-core::layouts.app titre="Connexions">
    <x-core::titre surtitre="Super administration" titre="Connexions et clés" sous="Les valeurs saisies ici sont chiffrées (AES-256) et priment sur le fichier .env. Une clé secrète n'est jamais réaffichée : laisser vide pour la conserver." />

    <div class="grid xl:grid-cols-2 gap-6 items-start">
        @foreach($services as $cle => $service)
            <form method="POST" action="{{ route('admin.connexions.update', $cle) }}" class="carte p-6 flex flex-col gap-4" autocomplete="off">
                @csrf @method('PUT')
                <div class="flex items-start gap-3">
                    <span class="avatar-carre"><x-core::icone :nom="$service['icone']" /></span>
                    <div class="min-w-0"><h2 class="text-lg">{{ $service['libelle'] }}</h2><p class="aide">{{ $service['description'] }}</p></div>
                </div>
                @foreach($service['champs'] as $cleChamp => $champ)
                    <div>
                        <x-core::champ :nom="$champ['nom']" :libelle="$champ['libelle']" :type="$champ['secret'] ? 'password' : 'text'" :valeur="$champ['valeur']"
                            :placeholder="$champ['secret'] && $champ['source'] ? '•••••••• (configuré)' : ''"
                            :reveler-url="$champ['secret'] && $champ['source'] ? route('admin.connexions.reveler') : null"
                            :reveler-cle="$cleChamp"
                            autocomplete="new-password" readonly data-sans-autofill />
                        <div class="flex items-center justify-between mt-1 text-xs">
                            <span class="muted">
                                @switch($champ['source'])
                                    @case('base') <x-core::icone nom="cadenas" taille="12" /> Enregistré ici (chiffré) @break
                                    @case('env') Défini dans le fichier .env du serveur @break
                                    @default Non renseigné
                                @endswitch
                            </span>
                            @if($champ['source'] === 'base')
                                <label class="flex items-center gap-1"><input type="checkbox" name="effacer[]" value="{{ $champ['nom'] }}" class="accent-black"> Effacer</label>
                            @endif
                        </div>
                    </div>
                @endforeach
                <div class="flex items-center justify-between gap-2">
                    @if($cle === 'boite_mail' && Route::has('courriels.boites.index'))
                        <a href="{{ route('courriels.boites.index') }}" class="btn btn-or btn-sm">Gérer les 4 boîtes (DCK / Google) →</a>
                    @elseif($cle === 'drive' && Route::has('admin.drives.index'))
                        <a href="{{ route('admin.drives.index') }}" class="btn btn-or btn-sm">Gérer mes Google Drives →</a>
                    @else
                        <span></span>
                    @endif
                    <button class="btn btn-noir btn-sm"><x-core::icone nom="cadenas" /> Enregistrer</button>
                </div>
            </form>
        @endforeach
    </div>
</x-core::layouts.app>
