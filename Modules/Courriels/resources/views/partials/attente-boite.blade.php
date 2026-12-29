{{-- Mettre une adresse en attente de configuration, ou lever l'attente quand son serveur est connu (super administrateur). --}}
@if($boite->en_attente)
    <form method="POST" action="{{ route('courriels.boites.lever', $boite) }}" class="w-full flex flex-wrap items-end gap-2">
        @csrf
        <div class="flex-1 min-w-[180px]">
            <label class="micro block mb-1" for="lever-{{ $boite->id }}">Serveur entrant, quand il est connu</label>
            <input id="lever-{{ $boite->id }}" name="serveur" required maxlength="150" class="saisie" placeholder="Nom du serveur, google ou microsoft">
        </div>
        <div class="w-[90px]">
            <label class="micro block mb-1" for="lever-port-{{ $boite->id }}">Port</label>
            <input id="lever-port-{{ $boite->id }}" name="port" type="number" value="993" min="1" max="65535" required class="saisie">
        </div>
        <button class="btn btn-noir btn-sm">Enregistrer le serveur</button>
    </form>
@elseif($boite->etat()->value !== 'connectee')
    <form method="POST" action="{{ route('courriels.boites.attente', $boite) }}" data-confirmer="Mettre {{ $boite->identifiant }} en attente de son serveur ? Je ne la lirai plus, et son mot de passe sera oublié s’il a déjà été saisi.">@csrf<button class="btn btn-blanc btn-sm">Mettre en attente</button></form>
@endif
