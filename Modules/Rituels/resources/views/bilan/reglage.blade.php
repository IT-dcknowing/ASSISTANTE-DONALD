<form method="POST" action="{{ route('bilans.adresse') }}" id="bilan" class="carte p-6 mt-6 scroll-mt-24">
    @csrf @method('PUT')
    <h2 class="text-lg m-0">Bilan du mois par mail</h2>
    <p class="aide mt-1.5 mb-4">Le PDF part à la fin de chaque mois, à une adresse à vous. Rien ne part tant que vous n’avez pas confirmé.</p>
    <div class="flex flex-wrap items-end gap-3">
        <label class="champ flex-1 min-w-[230px]"><span class="etiquette">Recevoir le bilan à</span>
            <select name="adresse" class="saisie">
                <option value="">Ne pas l’envoyer par mail</option>
                @foreach($adresses as $a)<option value="{{ $a }}" @selected($a === ($adresse ?? ($loop->first ? $a : null)))>{{ $a }}</option>@endforeach
            </select>
        </label>
        <button class="btn btn-noir"><x-core::icone nom="check" /> Confirmer</button>
    </div>
    <p class="text-sm mt-3 mb-0">
        @if($adresse)<span class="badge b-ok">Confirmé</span> Envoi à {{ $adresse }}.@else<span class="badge b-contour">Pas confirmé</span> Aucun envoi pour l’instant.@endif
        @unless($envoiPret) {{ \Modules\Core\Support\Configuration::PAS_TERMINEE }} : le serveur d’envoi des mails reste à régler dans la console.@endunless
    </p>
</form>
