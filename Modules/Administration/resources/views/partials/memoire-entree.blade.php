{{-- Texte entier d'une entrée et ses gestes, chargés à l'ouverture de sa ligne (resources/js/memoire.js). --}}
<div x-data="{ edition: false }" class="flex flex-col gap-3">
    <div x-show="!edition" class="flex flex-col gap-3">
        <p class="text-[15px] whitespace-pre-line break-words max-w-[75ch]">{{ $entree->contenu }}</p>
        <p class="aide">{{ collect([$entree->source, $entree->estDeBase() ? ($entree->estCorrigee() ? 'mémoire de base, corrigée par vous' : 'mémoire de base') : null, 'modifiée le '.$entree->updated_at?->translatedFormat('j F Y'), $entree->identifiant])->filter()->join(' · ') }}</p>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="btn btn-noir btn-sm" @click="edition = true; $nextTick(() => $refs.titre.focus())"><x-core::icone nom="crayon" taille="15" /> Modifier</button>
            <a href="{{ route($prefixeRoute.'.entrees.telecharger', [$entree->categorie, $entree]) }}" class="btn btn-blanc btn-sm" data-navigation="complete" download data-sans-prechargement><x-core::icone nom="telecharger" taille="15" /> Télécharger</a>
            <form method="POST" action="{{ route($prefixeRoute.'.entrees.destroy', [$entree->categorie, $entree]) }}" data-confirmer="Supprimer « {{ $entree->titre }} » de la mémoire ?">
                @csrf @method('DELETE')
                <button class="btn btn-texte btn-sm"><x-core::icone nom="poubelle" taille="15" /> Supprimer</button>
            </form>
        </div>
    </div>

    <form x-cloak x-show="edition" method="POST" action="{{ route($prefixeRoute.'.entrees.update', [$entree->categorie, $entree]) }}" class="flex flex-col gap-3" data-sur-place>
        @csrf @method('PUT')
        <label class="champ"><span class="etiquette">Nom</span><input x-ref="titre" name="titre" value="{{ $entree->titre }}" required maxlength="180" class="saisie"></label>
        <label class="champ"><span class="etiquette">Texte</span><textarea name="contenu" rows="8" required class="saisie">{{ $entree->contenu }}</textarea></label>
        <label class="champ"><span class="etiquette">Client, compte ou source</span><input name="source" value="{{ $entree->source }}" maxlength="140" class="saisie"></label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="actif" value="1" class="accent-black w-5 h-5" @checked($entree->actif)> Donalde s’en sert</label>
        <div class="flex flex-wrap gap-2">
            <button class="btn btn-or btn-sm">Enregistrer</button>
            <button type="button" class="btn btn-texte btn-sm" @click="edition = false">Annuler</button>
        </div>
    </form>
</div>
