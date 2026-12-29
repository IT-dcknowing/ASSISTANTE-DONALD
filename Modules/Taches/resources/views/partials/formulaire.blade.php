@php($tache ??= null)
<div class="grid sm:grid-cols-2 gap-4">
    <div class="sm:col-span-2"><x-core::champ nom="titre" libelle="Titre court" :valeur="$tache?->titre" requis placeholder="Ex. Remise des notes de Lilia" /></div>
    <x-core::champ nom="pole" libelle="Pôle" :options="\Modules\Core\Enums\Pole::options()" :valeur="$tache?->pole?->value ?? request('pole', 'cabinet')" requis />
    <x-core::champ nom="priorite" libelle="Priorité" :options="\Modules\Taches\Enums\Priorite::options()" :valeur="$tache?->priorite?->value ?? 3" requis />
    <x-core::champ nom="echeance_at" libelle="Échéance" type="datetime-local" :valeur="($tache?->echeance_at ?? $echeance ?? null)?->format('Y-m-d\TH:i')" />
    <x-core::champ nom="interlocuteur" libelle="Interlocuteur" :valeur="$tache?->interlocuteur" placeholder="Client, pasteur, école…" />
    @if($tache)
        <x-core::champ nom="statut" libelle="Statut" :options="\Modules\Taches\Enums\StatutTache::options()" :valeur="$tache->statut->value" requis />
    @endif
    <div class="sm:col-span-2"><x-core::champ nom="description" libelle="Détail" type="textarea" :valeur="$tache?->description" rows="5" placeholder="Ce qu’il faut faire, pourquoi, avec qui, ce qui dit que c’est fini" /></div>
</div>
