<x-core::layouts.app titre="Supprimer une boîte">
    <div class="mb-4"><a href="{{ $retour }}" class="btn btn-blanc btn-sm"><x-core::icone nom="retour" taille="15" /> Retour</a></div>

    <x-core::titre surtitre="Suppression" titre="Supprimer cette boîte ?" :sous="$apercu['adresse']" />

    <div class="carte p-6 max-w-2xl flex flex-col gap-5">
        <div>
            <h2 class="text-base m-0">Ce qui sera effacé de Donalde</h2>
            <ul class="mt-3 mb-0 pl-5 list-disc flex flex-col gap-1 text-sm">
                <li>{{ $apercu['courriels'] - $apercu['gardes'] }} message(s), {{ $apercu['documents'] }} document(s) joint(s), {{ $apercu['propositions'] }} proposition(s) et les alertes qui en parlent</li>
                <li>L’accès à cette adresse</li>
                @if($apercu['agenda'])<li>L’accès à son agenda, et {{ $apercu['rendez_vous'] }} rendez-vous lus dedans</li>@endif
                @if($apercu['drives'] > 0)<li>L’accès à son Drive</li>@endif
            </ul>
            @if($apercu['gardes'] > 0)<p class="aide mt-3 mb-0">{{ $apercu['gardes'] }} message(s) aussi reçu(s) dans une autre de vos boîtes y resteront.</p>@endif
            <p class="aide mt-3 mb-0">Rien n’est supprimé dans la boîte elle-même. Les discussions et rapports déjà écrits ne changent pas.</p>
        </div>

        <form method="POST" action="{{ route('courriels.boites.destroy', $boite) }}" class="flex flex-col gap-4 border-t border-trait pt-5" autocomplete="off">
            @csrf @method('DELETE')
            @if($apercu['suites'] > 0)
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="avec_suites" value="1" class="accent-black w-4 h-4 mt-0.5"> <span>Supprimer aussi les {{ $apercu['suites'] }} tâche(s), rendez-vous et brouillon(s) créés à partir de ces messages</span></label>
            @endif
            <x-core::champ nom="adresse" libelle="Recopiez l’adresse pour confirmer" requis autocomplete="off" />
            <div class="flex flex-wrap justify-end gap-2">
                <a href="{{ $retour }}" class="btn btn-blanc">Annuler</a>
                <button class="btn btn-noir"><x-core::icone nom="poubelle" /> Supprimer définitivement</button>
            </div>
        </form>
    </div>
</x-core::layouts.app>
