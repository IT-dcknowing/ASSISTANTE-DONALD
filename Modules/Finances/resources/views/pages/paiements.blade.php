<x-core::layouts.app titre="Paiements récurrents">
    <x-core::titre surtitre="Finances" titre="Paiements récurrents" sous="Loyer, scolarité, factures, engagements d'Église : Donalde vous prévient avant chaque échéance." />
    @include('finances::partials.onglets')
    <div class="grid lg:grid-cols-[1fr_380px] gap-6 items-start">
        <section class="carte">
            @forelse($paiements as $paiement)
                @php($jours = $paiement->joursRestants())
                <div class="ligne {{ $paiement->actif ? '' : 'opacity-50' }}">
                    <span class="feu {{ $jours < 0 ? 'feu-rouge' : ($paiement->estARappeler() ? 'feu-orange' : 'feu-vert') }}"></span>
                    <div class="flex-1 min-w-0">
                        <p class="font-semibold">{{ $paiement->libelle }}</p>
                        <p class="text-xs muted flex flex-wrap gap-2 items-center mt-1"><x-core::pole :pole="$paiement->pole" /> {{ ucfirst($paiement->frequence) }} · {{ $paiement->prochaine_echeance->translatedFormat('j F Y') }} · {{ $jours < 0 ? 'en retard de '.abs($jours).' j' : ($jours === 0 ? "aujourd'hui" : 'dans '.$jours.' j') }}</p>
                    </div>
                    <span class="chiffre">@fcfa($paiement->montant)</span>
                    @if($paiement->actif)
                        <form method="POST" action="{{ route('finances.paiements.payer', $paiement) }}">@csrf<button class="btn btn-noir btn-sm"><x-core::icone nom="check" taille="15" /> Payé</button></form>
                    @endif
                    <form method="POST" action="{{ route('finances.paiements.basculer', $paiement) }}">@csrf<button class="btn btn-texte btn-sm">{{ $paiement->actif ? 'Suspendre' : 'Réactiver' }}</button></form>
                </div>
            @empty
                <x-core::vide icone="horloge" texte="Aucun paiement récurrent. Ajoutez le loyer pour commencer." />
            @endforelse
        </section>
        <form method="POST" action="{{ route('finances.paiements.store') }}" class="carte p-6 flex flex-col gap-4">
            @csrf
            <h2 class="text-lg">Nouveau paiement</h2>
            <x-core::champ nom="libelle" libelle="Libellé" requis placeholder="Loyer de la maison" />
            <x-core::champ nom="pole" libelle="Pôle" :options="\Modules\Core\Enums\Pole::options()" valeur="famille" requis />
            <x-core::champ nom="montant" libelle="Montant (FCFA)" type="number" min="1" requis />
            <x-core::champ nom="frequence" libelle="Fréquence" :options="['mensuelle' => 'Mensuelle', 'trimestrielle' => 'Trimestrielle', 'annuelle' => 'Annuelle']" requis />
            <x-core::champ nom="prochaine_echeance" libelle="Prochaine échéance" type="date" requis />
            <x-core::champ nom="rappel_jours_avant" libelle="Rappel (jours avant)" type="number" valeur="3" min="0" max="30" requis />
            <x-core::champ nom="compte_id" libelle="Compte débité" :options="['' => '—'] + $comptes->pluck('libelle', 'id')->all()" />
            <x-core::champ nom="poste" libelle="Poste budgétaire" />
            <button class="btn btn-noir"><x-core::icone nom="plus" /> Ajouter</button>
        </form>
    </div>
</x-core::layouts.app>
