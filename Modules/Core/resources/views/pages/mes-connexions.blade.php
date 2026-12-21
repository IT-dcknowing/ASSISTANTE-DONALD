<x-core::layouts.app titre="Connexions">
    <x-core::titre surtitre="Mes accès Google" titre="Connecter vos comptes en 1 clic" sous="Cliquez simplement sur le bouton correspondant pour relier un compte Google (Drive, Gmail ou Agenda). Les boîtes DC-KNOWING sont déjà gérées par l’équipe technique." />

    <div class="grid md:grid-cols-3 gap-6 items-start">
        {{-- 1. Google Drive --}}
        <div class="carte p-6 flex flex-col gap-4">
            <div class="flex items-start gap-3">
                <span class="avatar-carre"><x-core::icone nom="dossier" /></span>
                <div>
                    <h2 class="text-lg m-0">Google Drive</h2>
                    <p class="aide m-0">Permet à Donald de consulter et classer vos documents.</p>
                </div>
            </div>

            <a href="{{ route('google.oauth.rediriger', ['cible' => 'drive', 'retour' => 'admin']) }}" class="btn btn-or w-full">
                <x-core::icone nom="plus" /> Connecter un Google Drive
            </a>

            <div class="border-t border-trait pt-3 flex flex-col gap-2">
                @forelse($drives as $drive)
                    <div class="flex items-center justify-between gap-2 text-sm">
                        <span class="truncate">{{ $drive->email ?: $drive->libelle }}</span>
                        <span class="badge b-ok">Connecté</span>
                    </div>
                @empty
                    <p class="aide m-0">Aucun Drive connecté.</p>
                @endforelse
            </div>
        </div>

        {{-- 2. Gmail --}}
        <div class="carte p-6 flex flex-col gap-4">
            <div class="flex items-start gap-3">
                <span class="avatar-carre"><x-core::icone nom="courriel" /></span>
                <div>
                    <h2 class="text-lg m-0">Mail Google (Gmail)</h2>
                    <p class="aide m-0">Permet à Donald de lire et résumer vos boîtes Gmail.</p>
                </div>
            </div>

            <a href="{{ route('google.oauth.rediriger', ['cible' => 'mail', 'retour' => 'admin']) }}" class="btn btn-or w-full">
                <x-core::icone nom="plus" /> Connecter un compte Gmail
            </a>

            <div class="border-t border-trait pt-3 flex flex-col gap-2">
                @forelse($boitesGoogle as $boite)
                    <div class="flex items-center justify-between gap-2 text-sm">
                        <span class="truncate">{{ $boite->identifiant }}</span>
                        <span class="badge b-ok">Connecté</span>
                    </div>
                @empty
                    <p class="aide m-0">Aucun compte Gmail connecté.</p>
                @endforelse
            </div>
        </div>

        {{-- 3. Google Agenda --}}
        <div class="carte p-6 flex flex-col gap-4">
            <div class="flex items-start gap-3">
                <span class="avatar-carre"><x-core::icone nom="agenda" /></span>
                <div>
                    <h2 class="text-lg m-0">Google Agenda</h2>
                    <p class="aide m-0">Synchronise vos rendez-vous avec votre calendrier Google.</p>
                </div>
            </div>

            <a href="{{ route('google.oauth.rediriger', ['cible' => 'agenda', 'retour' => 'admin']) }}" class="btn btn-or w-full">
                <x-core::icone nom="plus" /> Connecter un Google Agenda
            </a>

            <div class="border-t border-trait pt-3 flex flex-col gap-2 text-sm">
                <div class="flex items-center justify-between">
                    <span>Agenda principal</span>
                    <span class="badge {{ $agendaConnecte ? 'b-ok' : 'b-neutre' }}">{{ $agendaConnecte ? 'Connecté' : 'Non connecté' }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span>Agenda secondaire</span>
                    <span class="badge {{ $agendaSecondaire ? 'b-ok' : 'b-neutre' }}">{{ $agendaSecondaire ? 'Connecté' : 'Optionnel' }}</span>
                </div>
            </div>
        </div>
    </div>

    {{-- Rappel lecture seule des boîtes DC-KNOWING --}}
    <div class="carte p-5 mt-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h3 class="text-base m-0">Boîtes professionnelles DC-KNOWING</h3>
            <p class="aide m-0">Configurées directement par l’administrateur technique (rien à saisir ici).</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @forelse($boitesDck as $boite)
                <span class="badge b-ok">{{ $boite->identifiant }} · Active</span>
            @empty
                <span class="badge b-neutre">Aucune boîte DCK active</span>
            @endforelse
        </div>
    </div>
</x-core::layouts.app>
