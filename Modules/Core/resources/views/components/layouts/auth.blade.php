@props(['titre'])
<x-core::layouts.base :titre="$titre">
<div class="min-h-screen grid lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">

    {{-- Vitrine : qui est Donalde --}}
    <section class="vitrine-connexion hidden lg:flex flex-col gap-10 px-12 xl:px-16 py-12 relative overflow-hidden">
        <div class="relative flex items-center justify-between gap-6">
            <img src="{{ asset('images/logo-dc-knowing.png') }}" alt="DC-KNOWING — The bespoke partner" class="h-16 xl:h-20 w-auto">
            <span class="badge b-noir"><x-core::icone nom="bouclier" taille="14" class="text-or" /> Espace privé</span>
        </div>

        <div class="relative my-auto pb-12">
            <p class="micro text-or-brun">Assistante générale IA</p>
            <h1 class="script text-[96px] xl:text-[120px] leading-none mt-4 -mb-2">Donalde</h1>
            <p class="text-xl xl:text-2xl font-display font-bold mt-4 max-w-xl leading-snug">Votre assistante générale, qui vous accompagne partout : elle organise vos journées, suit vos dossiers et vous rappelle l’essentiel, au bon moment.</p>
            <ul class="mt-6 flex flex-wrap gap-2">
                @foreach(['Clients & missions', 'Échéances fiscales', 'Trésorerie', 'Agenda', 'Relances WhatsApp', 'Voix'] as $atout)
                    <li class="badge bg-white border border-or text-black">{{ $atout }}</li>
                @endforeach
            </ul>
        </div>

    </section>

    {{-- Formulaire --}}
    <section class="grille flex flex-col justify-center px-5 py-10 sm:px-10 xl:px-16">
        <div class="w-full max-w-[440px] mx-auto">
            <div class="lg:hidden flex flex-col items-center text-center mb-8">
                <img src="{{ asset('images/logo-dc-knowing.png') }}" alt="DC-KNOWING" class="h-14 w-auto">
                <p class="script text-7xl leading-none mt-5 -mb-1">Donalde</p>
                <p class="wm text-xs tracking-wide mt-2">Assistante générale IA</p>
            </div>
            <div class="carte p-7 sm:p-8 shadow-xl">
                {{ $slot }}
            </div>
            <p class="aide mt-5 flex items-center justify-center gap-2 text-center"><x-core::icone nom="bouclier" taille="14" /> Connexion chiffrée · double authentification · chaque accès est journalisé</p>
        </div>
    </section>
</div>
</x-core::layouts.base>
