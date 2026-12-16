<x-core::layouts.app titre="Mail">
    <x-core::titre surtitre="Boîte mail" titre="Vos courriels" sous="Donald lit vos boîtes mail toutes les 10 minutes, sans rien envoyer, déplacer ni supprimer, et résume chaque message. Synthèse par expéditeur sur demande.">
        <x-slot:actions>
            <a href="{{ route('courriels.boites.index') }}" class="btn btn-blanc btn-sm"><x-core::icone nom="mail" taille="15" /> Boîtes mail</a>
            @if($configuree)
                <form method="POST" action="{{ route('courriels.relever') }}">@csrf<button class="btn btn-or btn-sm"><x-core::icone nom="report" taille="15" /> Relever maintenant</button></form>
            @endif
        </x-slot:actions>
    </x-core::titre>

    @unless($configuree)
        <div class="carte p-5 mb-6 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-start gap-3">
                <span class="badge b-attention">À brancher</span>
                <p class="text-sm m-0">Aucune boîte mail n’est encore reliée. Ajoutez vos boîtes (Mail DCK ou Mail Google) directement ici.</p>
            </div>
            <a href="{{ route('courriels.boites.index') }}" class="btn btn-or btn-sm">Configurer mes boîtes (DCK / Google)</a>
        </div>
    @endunless

    @if($configuree && ! $moteur)
        <p class="aide mb-4">Le cerveau Claude n’est pas branché : les courriels sont rangés, mais pas encore résumés.</p>
    @endif

    <div class="flex flex-wrap items-center gap-2 mb-6">
        @foreach(['jour' => 'Aujourd’hui', 'semaine' => '7 jours', 'mois' => '30 jours'] as $cle => $libelle)
            <a href="{{ route('courriels.index', ['periode' => $cle]) }}" class="seg {{ $periode === $cle ? 'actif' : '' }}">{{ $libelle }}</a>
        @endforeach
        <span class="aide ml-auto">{{ $total }} courriel(s) · {{ $expediteurs->count() }} expéditeur(s)@if($derniere) · dernier relevé {{ \Illuminate\Support\Carbon::parse($derniere)->diffForHumans() }}@endif</span>
    </div>

    <div class="grid gap-4">
        @forelse($expediteurs as $email => $messages)
            @php($premier = $messages->first())
            <section class="carte">
                <header class="p-5 border-b border-trait flex flex-wrap items-center gap-3">
                    <span class="grid place-items-center w-10 h-10 rounded-xl bg-or border border-black font-bold">{{ mb_strtoupper(mb_substr($premier->expediteur(), 0, 1)) }}</span>
                    <div class="flex-1 min-w-0">
                        <h2 class="text-lg truncate">{{ $premier->expediteur() }}</h2>
                        <p class="aide truncate">{{ $email }} · {{ $messages->count() }} message(s) · dernier {{ $premier->recu_le?->format('d/m H\hi') }}</p>
                    </div>
                    <form method="POST" action="{{ route('courriels.synthese') }}">
                        @csrf
                        <input type="hidden" name="expediteur" value="{{ $email }}">
                        <input type="hidden" name="periode" value="{{ $periode }}">
                        <button class="btn btn-blanc btn-sm"><x-core::icone nom="donalde" taille="15" /> Synthétiser</button>
                    </form>
                </header>

                @if(session('synthese.expediteur') === $email)
                    <div class="p-5 border-b border-trait bg-or-pale">
                        <p class="micro mb-2">Synthèse de Donald</p>
                        <p class="text-sm whitespace-pre-line">{{ session('synthese.texte') }}</p>
                    </div>
                @endif

                @foreach($messages as $courriel)
                    <article class="ligne items-start">
                        <span class="aide w-16 flex-none pt-0.5">{{ $courriel->recu_le?->format('d/m H\hi') }}</span>
                        <div class="flex-1 min-w-0">
                            <b class="block truncate">{{ $courriel->sujet ?: '(sans objet)' }}</b>
                            <p class="text-sm mt-1 {{ $courriel->resume ? '' : 'muted' }}">{{ $courriel->apercu() }}</p>
                        </div>
                        @if($courriel->resume)<span class="badge b-or hidden sm:inline-flex">Résumé</span>@endif
                    </article>
                @endforeach
            </section>
        @empty
            <div class="carte"><x-core::vide icone="mail" texte="Aucun courriel sur cette période." /></div>
        @endforelse
    </div>
</x-core::layouts.app>
