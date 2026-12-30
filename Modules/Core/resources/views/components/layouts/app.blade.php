@props(['titre' => null, 'pleinEcran' => false])
@php
    $utilisateur = auth()->user();
    $console = $utilisateur?->role === \Modules\Core\Enums\Role::SuperAdmin;
    $accueil = $console && Route::has('admin.index') ? route('admin.index') : route('taches.index');
    $nonLues = $console ? 0 : ($utilisateur?->unreadNotifications()->count() ?? 0);
    $actif = fn (array $e): bool => str_ends_with($e['route'], '.index') && $e['route'] !== 'admin.index'
        ? request()->routeIs(str($e['route'])->beforeLast('.').'.*')
        : request()->routeIs($e['route'], $e['route'].'.*');
@endphp
<x-core::layouts.base :titre="$titre">
<div class="min-h-screen lg:pl-[272px] {{ $pleinEcran ? '' : 'pb-24 md:pb-0' }}" x-data="{ menu: false }">

    {{-- Barre latérale (ordinateur) --}}
    <aside class="barre-laterale hidden lg:flex fixed inset-y-0 left-0 z-40 w-[272px] flex-col" aria-label="Navigation principale">
        <a href="{{ $accueil }}" class="px-6 pt-5 pb-4 text-black no-underline" aria-label="Accueil Donalde">
            <x-core::marque compacte />
        </a>
        <nav class="flex-1 overflow-y-auto px-3 pb-3 flex flex-col gap-3" data-zone="laterale">
            @foreach($navigationGroupes as $groupe)
                <div>
                    <p class="micro text-gris px-3 mb-1">{{ $groupe['libelle'] }}</p>
                    <ul class="flex flex-col gap-0.5">
                        @foreach($groupe['elements'] as $element)
                            <li>
                                <a href="{{ route($element['route']) }}" class="lien-lateral {{ $actif($element) ? 'actif' : '' }}" @if($actif($element)) aria-current="page" @endif>
                                    <x-core::icone :nom="$element['icone']" /> <span class="truncate">{{ $element['libelle'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </nav>
        <div class="border-t border-trait p-3 flex items-center gap-3">
            <a href="{{ route('core.profil') }}" class="flex items-center gap-3 min-w-0 flex-1 no-underline text-black hover:opacity-80">
                @if($utilisateur?->avatar_chemin)
                    <img src="{{ route('core.profil.photo', 'utilisateur') }}?v={{ $utilisateur->updated_at?->timestamp }}" alt="Profil" class="w-9 h-9 rounded-full object-cover border border-black flex-none">
                @else
                    <img src="{{ asset('images/icone-192.png') }}" alt="Profil" class="w-9 h-9 rounded-full object-cover border border-black flex-none">
                @endif
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold truncate m-0">{{ $utilisateur?->name }}</p>
                    <p class="text-xs muted truncate m-0">{{ $utilisateur?->libelleRole() }}</p>
                </div>
            </a>
            <form method="POST" action="{{ route('core.deconnexion') }}" data-navigation="complete">
                @csrf
                <button class="btn btn-texte btn-icone btn-sm" aria-label="Se déconnecter" title="Se déconnecter"><x-core::icone nom="sortir" /></button>
            </form>
        </div>
    </aside>

    {{-- Barre du haut --}}
    <header class="sticky top-0 z-30 verre border-b border-trait" style="padding-top: env(safe-area-inset-top)">
        <div class="max-w-[1200px] mx-auto px-4 md:px-6 min-h-[64px] flex items-center gap-3">
            <button type="button" class="btn btn-texte btn-icone flex-none -ml-2 lg:hidden" @click="menu = true" aria-label="Ouvrir le menu"><x-core::icone nom="menu" /></button>
            <a href="{{ $accueil }}" class="text-black no-underline flex-none lg:hidden" aria-label="Accueil Donalde">
                <x-core::marque compacte />
            </a>
            <p class="hidden sm:block font-display font-extrabold text-base md:text-lg m-0 truncate" data-zone="titre">{{ $titre }}</p>
            <div class="flex items-center gap-1 ml-auto flex-none" data-zone="actions-haut">
                @if($console)
                    <span class="badge b-noir hidden sm:inline-flex"><x-core::icone nom="serveur" taille="14" class="text-or" /> Console de la plateforme</span>
                @else
                <a href="{{ route('core.notifications') }}" class="btn btn-texte btn-icone relative" aria-label="Notifications">
                    <x-core::icone nom="cloche" />
                    @if($nonLues)<span class="compteur absolute -top-0.5 -right-0.5">{{ $nonLues }}</span>@endif
                </a>
                @endif
                @if(! $console && Route::has('assistant.index'))
                    <a href="{{ route('assistant.index') }}" class="btn btn-or btn-sm hidden md:inline-flex whitespace-nowrap"><x-core::icone nom="micro" /> Parler à Donalde</a>
                @endif
                <a href="{{ route('core.profil') }}" class="w-9 h-9 rounded-full border border-black bg-or grid place-items-center overflow-hidden flex-none no-underline text-black font-extrabold text-sm" aria-label="Mon profil" title="Profil">
                    @if($utilisateur?->avatar_chemin)
                        <img src="{{ route('core.profil.photo', 'utilisateur') }}?v={{ $utilisateur->updated_at?->timestamp }}" alt="Profil" class="w-full h-full object-cover">
                    @else
                        <img src="{{ asset('images/icone-192.png') }}" alt="Profil" class="w-full h-full object-cover">
                    @endif
                </a>
            </div>
        </div>
    </header>

    <main id="contenu" data-zone="main" tabindex="-1" class="{{ $pleinEcran ? 'plein-ecran w-full outline-none' : 'w-full max-w-[1200px] mx-auto px-4 md:px-6 py-6 md:py-10 outline-none' }}">
        {{ $slot }}
    </main>

    <footer class="hidden md:block border-t border-trait py-6 text-center text-xs muted">
        @if($console)
            Donalde · Console de la plateforme — clés, configuration et surveillance.
        @else
            Donalde · Assistante générale IA du cabinet DC-KNOWING — elle propose, vous validez.
        @endif
    </footer>

    {{-- Barre d'onglets mobile --}}
    <nav data-zone="onglets" class="onglets-mobiles md:hidden fixed bottom-0 inset-x-0 z-40 verre border-t border-trait grid grid-cols-5 items-end px-2" style="padding-bottom: max(8px, env(safe-area-inset-bottom))" aria-label="Navigation mobile">
        @foreach(array_slice($navigationMobile, 0, 2) as $element)
            <a href="{{ route($element['route']) }}" class="{{ $actif($element) ? 'actif' : '' }}"><x-core::icone :nom="$element['icone']" taille="22" />{{ $element['libelle'] }}</a>
        @endforeach
        @if(! $console && Route::has('assistant.index'))
            <a href="{{ route('assistant.index') }}" class="-mt-6" aria-label="Parler à Donalde">
                <span class="micro-btn shadow-lg"><x-core::icone nom="micro" taille="26" /></span>
                <span class="mt-1 text-black">Donalde</span>
            </a>
        @endif
        @foreach(array_slice($navigationMobile, 2, 1) as $element)
            <a href="{{ route($element['route']) }}" class="{{ $actif($element) ? 'actif' : '' }}"><x-core::icone :nom="$element['icone']" taille="22" />{{ $element['libelle'] }}</a>
        @endforeach
        <button type="button" class="flex flex-col items-center gap-0.5 text-[10px] font-bold text-gris py-1.5" @click="menu = true"><x-core::icone nom="menu" taille="22" />Plus</button>
    </nav>

    {{-- Menu complet (mobile / tablette) --}}
    <div x-cloak x-show="menu" x-transition.opacity class="fixed inset-0 z-50 bg-black/55 backdrop-blur-sm lg:hidden" @click.self="menu = false" @keydown.escape.window="menu = false">
        <div class="absolute left-0 top-0 bottom-0 w-[min(320px,88%)] bg-white p-4 flex flex-col overflow-y-auto" x-transition>
            <div class="flex items-center justify-between mb-4 px-2">
                <x-core::marque compacte />
                <button type="button" class="btn btn-texte btn-icone" @click="menu = false" aria-label="Fermer"><x-core::icone nom="fermer" /></button>
            </div>
            <nav class="flex flex-col gap-4" data-zone="menu-mobile">
                @foreach($navigationGroupes as $groupe)
                    <div>
                        <p class="micro text-gris px-3 mb-1">{{ $groupe['libelle'] }}</p>
                        @foreach($groupe['elements'] as $element)
                            <a href="{{ route($element['route']) }}" class="lien-lateral !min-h-[46px] {{ $actif($element) ? 'actif' : '' }}"><x-core::icone :nom="$element['icone']" /> {{ $element['libelle'] }}</a>
                        @endforeach
                    </div>
                @endforeach
            </nav>
            <form method="POST" action="{{ route('core.deconnexion') }}" class="mt-auto pt-6" data-navigation="complete">
                @csrf
                <button class="btn btn-blanc w-full"><x-core::icone nom="sortir" /> Se déconnecter</button>
            </form>
        </div>
    </div>

    {{-- Éléments globaux des modules (ex. pastille « Réunion en cours ») : ils restent en place quand on change de page. --}}
    @can('suivre')<div hidden data-alertes-auto="{{ route('core.alertes.android') }}"></div>@endcan
    @unless($console)
        @foreach(app(\Modules\Core\Support\Panneaux::class)->rendre('global') as $panneau)
            @include($panneau['vue'], $panneau['donnees'])
        @endforeach
    @endunless
</div>

@if(! str_contains(request()->userAgent() ?? '', 'DonaldAndroid'))
    <x-core::bienvenue-splash :utilisateur="$utilisateur" />
@elseif(session('afficher_bienvenue'))
    <script nonce="{{ Vite::cspNonce() }}">window.DonaldMobile?.rejouerBienvenue?.();</script>
@endif
</x-core::layouts.base>
