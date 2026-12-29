<x-core::layouts.app titre="Fichiers remplis">
    <x-core::titre surtitre="Fichiers" titre="Fichiers remplis sur votre ordre"
                   :sous="'Ce que Donalde a écrit, et la copie d’avant, gardée '.\Modules\Integrations\Models\Remplissage::JOURS.' jours.'" />
    <div class="carte">
        @forelse($remplissages as $r)
            <a href="{{ route('integrations.remplissages.show', $r) }}" class="ligne no-underline text-black hover:bg-or-pale">
                <span class="aide w-24 flex-none">{{ $r->created_at->format('d/m/Y') }}<br>{{ $r->created_at->format('H\hi') }}</span>
                <div class="flex-1 min-w-0">
                    <b class="block truncate">{{ $r->nom }}</b>
                    <span class="aide truncate block">{{ count($r->modifs) }} case(s) écrite(s) · {{ count($r->vides) }} laissée(s) vide(s)</span>
                </div>
                <span class="badge {{ $r->statut === 'annule' ? 'b-contour' : 'b-ok' }}">{{ $r->statut === 'annule' ? 'Remis comme avant' : 'Rempli' }}</span>
            </a>
        @empty
            <x-core::vide icone="dossier" texte="Rien encore. Dites à Donalde « remplis-moi ce fichier », avec le fichier joint ou son lien Google." />
        @endforelse
    </div>
    <div class="mt-4">{{ $remplissages->links() }}</div>
</x-core::layouts.app>
