@php($evenement ??= null)
<div class="sm:col-span-2"><x-core::champ nom="titre" libelle="Titre court" :valeur="$evenement?->titre" requis placeholder="Ex. RDV banque NSIA" /></div>
<x-core::champ nom="pole" libelle="Pôle" :options="\Modules\Core\Enums\Pole::options()" :valeur="$evenement?->pole?->value ?? request('pole', 'cabinet')" requis />
<x-core::champ nom="lieu" libelle="Lieu" :valeur="$evenement?->lieu" />
<x-core::champ nom="debut_at" libelle="Début" type="datetime-local" :valeur="($evenement?->debut_at ?? $debutPropose ?? null)?->format('Y-m-d\TH:i')" requis />
<x-core::champ nom="fin_at" libelle="Fin" type="datetime-local" :valeur="$evenement?->fin_at?->format('Y-m-d\TH:i')" />
<div class="sm:col-span-2"><x-core::champ nom="description" libelle="Détail" type="textarea" :valeur="$evenement?->description" rows="4" placeholder="Objet, participants, ce qu’il faut préparer" /></div>
<label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="creneau_protege" value="1" class="accent-black w-4 h-4" @checked($evenement?->creneau_protege)> Créneau protégé (lecture biblique, sport, cours…) : Donalde le défend contre les rendez-vous</label>
