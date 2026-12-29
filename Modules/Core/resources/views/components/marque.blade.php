@props(['grand' => false, 'compacte' => false])
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-3']) }}>
    @unless($compacte)
        <img src="{{ asset('images/logo-dc-knowing.png') }}" alt="DC-KNOWING" class="{{ $grand ? 'h-10' : 'h-7' }} w-auto hidden sm:block">
        <span class="w-px {{ $grand ? 'h-12' : 'h-9' }} bg-trait hidden sm:block" aria-hidden="true"></span>
    @endunless
    <span class="inline-flex flex-col items-start leading-none">
        <span class="script {{ $grand ? 'text-5xl -mb-3' : 'text-3xl -mb-2' }} relative z-10">Donalde</span>
        <span class="wm {{ $grand ? 'text-sm' : 'text-[11px]' }} tracking-wide">Assistante générale</span>
    </span>
</span>
