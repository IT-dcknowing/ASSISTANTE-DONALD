{{-- Groupes puis discussions récentes ; relu sans recharger la page (resources/js/groupes.js). --}}
@foreach($groupes as $groupe)
    <section class="groupe" data-groupe="{{ $groupe->id }}" :class="cible === {{ $groupe->id }} && 'groupe-cible'" x-data="{ menu: false, renommer: false }" @keydown.escape.stop="menu = false; renommer = false">
        <div class="groupe-tete">
            <button type="button" x-show="!renommer" class="groupe-nom" @click="basculerGroupe({{ $groupe->id }})" :aria-expanded="!fermes.includes({{ $groupe->id }})">
                <x-core::icone nom="dossier" taille="15" /><span class="truncate">{{ $groupe->nom }}</span>
                <span class="groupe-nombre">{{ $groupe->conversations->count() }}</span>
                <span class="groupe-chevron" :class="fermes.includes({{ $groupe->id }}) && 'ferme'"><x-core::icone nom="chevron" taille="14" /></span>
            </button>
            <form x-cloak x-show="renommer" method="POST" action="{{ route('assistant.groupes.renommer', $groupe->id) }}" data-liste class="flex-1 flex items-center gap-1">
                @csrf @method('PATCH')
                <label class="sr-only" for="groupe-{{ $groupe->id }}">Nouveau nom du groupe</label>
                <input id="groupe-{{ $groupe->id }}" name="nom" value="{{ $groupe->nom }}" maxlength="60" required class="saisie !min-h-[36px] !px-2 text-sm" x-effect="renommer && $nextTick(() => { $el.focus(); $el.select(); })">
                <button class="btn btn-noir btn-sm btn-icone" aria-label="Enregistrer le nom"><x-core::icone nom="check" taille="15" /></button>
            </form>
            <div class="relative flex-none" x-show="!renommer" @click.outside="menu = false">
                <button type="button" class="discussion-points" aria-haspopup="menu" :aria-expanded="menu" aria-label="Actions sur le groupe « {{ $groupe->nom }} »" @click="menu = !menu"><x-core::icone nom="points" taille="16" /></button>
                <div x-cloak x-show="menu" role="menu" class="menu-deroulant">
                    <button type="button" role="menuitem" class="menu-element" @click="menu = false; renommer = true"><x-core::icone nom="crayon" taille="15" /> Renommer</button>
                    <form method="POST" action="{{ route('assistant.groupes.supprimer', $groupe->id) }}" data-liste data-confirmer="Supprimer le groupe « {{ $groupe->nom }} » ? Ses discussions sont gardées.">
                        @csrf @method('DELETE')
                        <button role="menuitem" class="menu-element text-alerte"><x-core::icone nom="poubelle" taille="15" /> Supprimer le groupe</button>
                    </form>
                </div>
            </div>
        </div>
        <ul x-show="!fermes.includes({{ $groupe->id }})" class="flex flex-col gap-0.5 pl-2">
            @forelse($groupe->conversations as $c)
                @include('assistant::partials.ligne-discussion')
            @empty
                <li class="aide px-3 pb-2">Glissez une discussion ici, ou passez par son menu.</li>
            @endforelse
        </ul>
    </section>
@endforeach

<section data-groupe="" :class="cible === '' && 'groupe-cible'" class="groupe">
    <p class="micro px-3 mt-2 mb-1">Récentes</p>
    <ul class="flex flex-col gap-0.5">
        @forelse($recentes as $c)
            @include('assistant::partials.ligne-discussion')
        @empty
            <li class="aide px-3">Aucune discussion récente.</li>
        @endforelse
    </ul>
</section>
