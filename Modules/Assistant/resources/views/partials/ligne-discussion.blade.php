{{-- Une discussion dans la liste de gauche. Attend $c, $ouverte et $groupes. --}}
@php($titre = $c->titre ?? 'Discussion')
<li class="discussion-ligne {{ $ouverte === $c->id ? 'actif' : '' }}" x-data="{ menu: false, ranger: false, renommer: false, deplacer(pas) { const elements = [...this.$refs.menu.querySelectorAll('[role=menuitem]')].filter((e) => e.offsetParent); elements[(elements.indexOf(document.activeElement) + pas + elements.length) % elements.length]?.focus(); } }" @keydown.escape.stop="menu = false; renommer = false">
    <template x-if="!renommer">
        <a href="{{ route('assistant.index', ['conversation' => $c->id]) }}" data-discussion="{{ $c->id }}" class="flex-1 min-w-0 flex items-center gap-2 py-2 pl-3 no-underline text-black" @if($ouverte === $c->id) aria-current="page" @endif>
            <x-core::icone :nom="$c->canal === 'whatsapp' ? 'message' : ($c->canal === 'rituel' ? 'soleil' : 'donalde')" taille="15" />
            <span class="truncate">{{ $titre }}</span>
        </a>
    </template>
    @can('gerer-conversations')
        <form x-cloak x-show="renommer" method="POST" action="{{ route('assistant.conversations.renommer', $c) }}" class="flex-1 flex items-center gap-1 p-1">
            @csrf @method('PATCH')
            <input type="hidden" name="ouverte" value="{{ $ouverte }}">
            <label class="sr-only" for="titre-{{ $c->id }}">Nouveau titre</label>
            <input id="titre-{{ $c->id }}" name="titre" value="{{ $c->titre }}" maxlength="120" required class="saisie !min-h-[36px] !px-2 text-sm" x-effect="renommer && $nextTick(() => { $el.focus(); $el.select(); })">
            <button class="btn btn-noir btn-sm btn-icone" aria-label="Enregistrer le titre"><x-core::icone nom="check" taille="15" /></button>
            <button type="button" class="btn btn-texte btn-sm btn-icone" @click="renommer = false" aria-label="Annuler"><x-core::icone nom="fermer" taille="15" /></button>
        </form>
        <div class="relative flex-none" x-show="!renommer" @click.outside="menu = false">
            <button type="button" class="discussion-points" x-ref="bouton" aria-haspopup="menu" :aria-expanded="menu" aria-label="Actions sur « {{ $titre }} »"
                    @click="menu = !menu; ranger = false; menu && $nextTick(() => $refs.menu.querySelector('button').focus())">
                <x-core::icone nom="points" taille="16" />
            </button>
            <div x-cloak x-show="menu" x-transition.opacity x-ref="menu" role="menu" class="menu-deroulant"
                 @keydown.escape.stop="menu = false; $refs.bouton.focus()"
                 @keydown.arrow-down.prevent="deplacer(1)" @keydown.arrow-up.prevent="deplacer(-1)">
                <div x-show="!ranger">
                    <button type="button" role="menuitem" class="menu-element" @click="menu = false; renommer = true"><x-core::icone nom="crayon" taille="15" /> Renommer</button>
                    <button type="button" role="menuitem" class="menu-element" @click="ranger = true; $nextTick(() => deplacer(1))"><x-core::icone nom="dossier" taille="15" /> Ranger dans un groupe</button>
                    <form method="POST" action="{{ route('assistant.conversations.supprimer.post', $c) }}">
                        @csrf
                        <input type="hidden" name="ouverte" value="{{ $ouverte }}">
                        <button role="menuitem" class="menu-element text-alerte"><x-core::icone nom="poubelle" taille="15" /> Supprimer</button>
                    </form>
                </div>
                <div x-show="ranger">
                    @foreach($groupes->where('id', '!=', $c->groupe_id) as $g)
                        <button type="button" role="menuitem" class="menu-element" @click="menu = false; rangerDans({{ $c->id }}, {{ $g->id }})"><x-core::icone nom="dossier" taille="15" /> <span class="truncate">{{ $g->nom }}</span></button>
                    @endforeach
                    <button type="button" role="menuitem" class="menu-element" @click="menu = false; nouveauGroupe({{ $c->id }})"><x-core::icone nom="plus" taille="15" /> Nouveau groupe</button>
                    @if($groupes->contains('id', $c->groupe_id))
                        <button type="button" role="menuitem" class="menu-element" @click="menu = false; rangerDans({{ $c->id }}, null)"><x-core::icone nom="fermer" taille="15" /> Sortir du groupe</button>
                    @endif
                </div>
            </div>
        </div>
    @endcan
</li>
