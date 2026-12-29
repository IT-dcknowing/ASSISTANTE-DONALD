<x-core::layouts.app titre="Contacts">
    @php($aiguillage = app(\Modules\Contacts\Services\Aiguillage::class))
    <div x-data="{ ajout: {{ $errors->any() ? 'true' : 'false' }} }">
        <x-core::titre surtitre="Contacts" titre="Vos interlocuteurs" sous="Donalde choisit le canal selon vos habitudes avec chaque personne et prépare le message ; vous appuyez sur Envoyer.">
            <x-slot:actions><button type="button" class="btn btn-or" @click="ajout = !ajout"><x-core::icone nom="plus" /> Contact</button></x-slot:actions>
        </x-core::titre>

        <form x-cloak x-show="ajout" x-transition method="POST" action="{{ route('contacts.store') }}" class="carte p-6 mb-6 grid sm:grid-cols-3 gap-4">
            @csrf
            <x-core::champ nom="nom" libelle="Nom" requis />
            <x-core::champ nom="civilite" libelle="Civilité / titre" placeholder="Pasteur, Maître, Madame…" />
            <x-core::champ nom="relation" libelle="Relation" :options="\Modules\Contacts\Models\Contact::RELATIONS" requis />
            <x-core::champ nom="telephone" libelle="Téléphone" type="tel" />
            <x-core::champ nom="whatsapp" libelle="WhatsApp" type="tel" />
            <x-core::champ nom="email" libelle="E-mail" type="email" />
            <x-core::champ nom="canal_prefere" libelle="Canal préféré" :options="\Modules\Contacts\Models\Contact::CANAUX" requis />
            <div class="sm:col-span-2"><x-core::champ nom="notes" libelle="Notes" /></div>
            <div class="sm:col-span-3 flex justify-end gap-2"><button type="button" class="btn btn-blanc" @click="ajout = false">Annuler</button><button class="btn btn-noir"><x-core::icone nom="check" /> Ajouter</button></div>
        </form>

        <form class="flex flex-wrap gap-2 mb-6">
            <input name="q" value="{{ $recherche }}" class="saisie max-w-xs" placeholder="Rechercher…">
            <select name="relation" class="saisie max-w-[200px]" data-soumission-auto><option value="">Toutes les relations</option>@foreach(\Modules\Contacts\Models\Contact::RELATIONS as $cle => $libelle)<option value="{{ $cle }}" @selected($relation === $cle)>{{ $libelle }}</option>@endforeach</select>
            <button class="btn btn-blanc">Filtrer</button>
        </form>

        <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4">
            @forelse($contacts as $contact)
                <article class="carte p-5 flex flex-col gap-3">
                    <div class="flex items-center gap-3">
                        <span class="avatar">{{ $contact->initiales() }}</span>
                        <div class="min-w-0"><p class="font-bold truncate">{{ $contact->civilite ? $contact->civilite.' ' : '' }}{{ $contact->nom }}</p><p class="aide">{{ \Modules\Contacts\Models\Contact::RELATIONS[$contact->relation] ?? $contact->relation }} · préfère {{ \Modules\Contacts\Models\Contact::CANAUX[$contact->canal_prefere] }}</p></div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @foreach(['whatsapp' => 'message', 'appel' => 'telephone', 'mail' => 'mail'] as $canal => $icone)
                            @if($lien = $aiguillage->lien($contact, $canal))
                                <a href="{{ $lien['url'] }}" target="_blank" rel="noopener" class="btn btn-sm {{ $contact->canal_prefere === $canal ? 'btn-noir' : 'btn-blanc' }}"><x-core::icone :nom="$icone" taille="15" /> {{ \Modules\Contacts\Models\Contact::CANAUX[$canal] }}</a>
                            @endif
                        @endforeach
                    </div>
                </article>
            @empty
                <div class="carte sm:col-span-2 xl:col-span-3"><x-core::vide icone="contacts" texte="Aucun contact. Synchronisez Google Contacts (V2) ou ajoutez-les ici." /></div>
            @endforelse
        </div>
        <div class="mt-4">{{ $contacts->links() }}</div>
    </div>
</x-core::layouts.app>
