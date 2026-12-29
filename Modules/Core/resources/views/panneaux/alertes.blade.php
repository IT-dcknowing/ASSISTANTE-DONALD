@if($aActiver)
    <section class="carte p-5 flex flex-wrap items-center gap-4 apparait">
        <x-core::icone nom="cloche" class="text-or-brun flex-none" taille="24" />
        <div class="flex-1 min-w-[220px]">
            <h2 class="text-lg">Être prévenu sans ouvrir Donalde</h2>
            <p class="text-sm muted m-0">Vos rendez-vous, relances et urgences peuvent s’afficher sur ce téléphone ou cet ordinateur, même application fermée.</p>
        </div>
        <a href="{{ route('core.alertes') }}" class="btn btn-or btn-sm">Activer les alertes</a>
    </section>
@endif
