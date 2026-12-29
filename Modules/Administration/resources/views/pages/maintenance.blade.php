<x-core::layouts.app titre="Remise à neuf">
    <x-core::titre surtitre="Super administration" titre="Remise à neuf" sous="Après des essais : tout ce que Donalde a lu, écrit ou appris part. Elle repart avec les réglages, les clés, les adresses du propriétaire et sa mémoire de base." />

    @if($remise = session('remise'))
        <div class="carte p-6 mb-6 flex flex-col gap-2 text-sm" role="status">
            <h2 class="text-lg m-0">Contrôle après l’effacement</h2>
            @foreach($remise['restes'] as $reste)
                <p class="m-0">{{ $reste }}</p>
            @endforeach
            @if(! $remise['cherche'])
                <p class="m-0">Aucune adresse ni aucun nom à rechercher n’a été indiqué.</p>
            @elseif($remise['trouves'] === null)
                <p class="m-0">L’effacement est fait, mais la recherche des adresses et des noms n’a pas abouti.</p>
            @elseif($remise['trouves'] === [])
                <p class="m-0">Les adresses et les noms des essais n’apparaissent plus nulle part.</p>
            @else
                <p class="m-0">Les adresses ou les noms des essais apparaissent encore ici :</p>
                <ul class="list-disc pl-5 m-0">
                    @foreach($remise['trouves'] as $endroit => $nombre)
                        <li>{{ $endroit }} : {{ $nombre }}</li>
                    @endforeach
                </ul>
                <p class="aide m-0">Le journal d’audit garde la trace de qui a fait quoi : il n’est jamais modifié, et Donalde n’y lit plus rien d’avant la remise à neuf.</p>
            @endif
        </div>
    @endif

    <div class="grid lg:grid-cols-2 gap-6 items-start">
        <div class="carte p-6 flex flex-col gap-4">
            <h2 class="text-lg m-0">Ce qui part</h2>
            <table class="tableau">
                <thead><tr><th>Contenu</th><th class="text-right">Nombre</th></tr></thead>
                <tbody>
                    @foreach($apercu['lignes'] as $libelle => $nombre)
                        <tr><td class="text-sm">{{ $libelle }}</td><td class="text-right text-sm font-bold">{{ $nombre }}</td></tr>
                    @endforeach
                    @foreach($apercu['fichiers'] as $libelle => $nombre)
                        <tr><td class="text-sm">{{ $libelle }}</td><td class="text-right text-sm font-bold">{{ $nombre }}</td></tr>
                    @endforeach
                    <tr><td class="text-sm">Journal technique</td><td class="text-right text-sm font-bold">{{ $apercu['journaux'] }}</td></tr>
                </tbody>
            </table>

            <h2 class="text-lg m-0">Ce qui reste</h2>
            <ul class="list-disc pl-5 m-0 text-sm">
                @foreach($gardees as $libelle)
                    <li>{{ $libelle }}</li>
                @endforeach
                <li>La mémoire de base, rechargée à la fin</li>
            </ul>
            <p class="aide m-0">Rien n’est supprimé chez Google, chez Microsoft ni dans les applications Flow. Les rendez-vous que Donalde a écrits dans un agenda Google y restent, mais elle ne les relira pas.</p>
            @foreach($apercu['avertissements'] as $avertissement)
                <p class="text-sm m-0 font-bold">{{ $avertissement }}</p>
            @endforeach
            @if($apercu['inconnues'] !== [])
                <p class="aide m-0">Tables inconnues, laissées telles quelles : {{ implode(', ', $apercu['inconnues']) }}</p>
            @endif
        </div>

        <form method="POST" action="{{ route('admin.maintenance.vider') }}" class="carte p-6 flex flex-col gap-4" data-confirmer="Effacer définitivement tout ce qui est listé dans « Ce qui part » ? Seule votre sauvegarde permettrait de revenir en arrière.">
            @csrf
            <h2 class="text-lg m-0">Remettre à neuf</h2>

            <fieldset class="flex flex-col gap-2 border-0 p-0 m-0">
                <legend class="micro mb-1.5">Comptes d’essai à retirer, avec leur agenda et leur Drive</legend>
                @forelse($adresses as $adresse)
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="essais[]" value="{{ $adresse }}" class="accent-black" @checked(in_array($adresse, (array) old('essais', []), true))>
                        <span class="break-all">{{ $adresse }}</span>
                    </label>
                @empty
                    <p class="aide m-0">Aucun compte n’est relié.</p>
                @endforelse
                <p class="aide m-0">Les adresses non cochées restent, avec leur connexion. Donalde y reprend aux nouveaux messages.</p>
            </fieldset>

            <x-core::champ nom="noms" libelle="Noms à rechercher à la fin, séparés par des virgules (facultatif)" placeholder="Ex. prénom et nom de la personne qui a fait les essais" />

            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="garder_memoire" value="1" class="accent-black" @checked(old('garder_memoire'))>
                Garder toute la Mémoire IA
            </label>
            <p class="aide m-0">Sans cette case, ce qui a été ajouté ou corrigé en mémoire part aussi, et la mémoire de base revient telle qu’elle est dans le cahier des charges.</p>

            <div>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="sauvegarde" value="1" class="accent-black">
                    J’ai sauvegardé la base (cPanel, phpMyAdmin, Exporter)
                </label>
                @error('sauvegarde')<p class="text-xs text-alerte mt-1">{{ $message }}</p>@enderror
            </div>

            <x-core::champ nom="confirmation" libelle="Saisissez VIDER en majuscules pour confirmer" placeholder="VIDER" requis />

            <button class="btn btn-noir"><x-core::icone nom="poubelle" taille="16" /> Remettre Donalde à neuf</button>
        </form>
    </div>
</x-core::layouts.app>
