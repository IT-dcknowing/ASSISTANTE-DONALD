@if($courriel->signal)<span class="badge b-alerte">{{ $courriel->signal->libelle() }}</span>@endif
@if($courriel->suspect)<span class="badge b-alerte">Suspect</span>@endif
@if($courriel->suivi !== \Modules\Courriels\Enums\SuiviCourriel::Aucun)
    <span class="badge {{ $courriel->suivi->badge() }}">{{ $courriel->suivi === \Modules\Courriels\Enums\SuiviCourriel::ATraiter && $courriel->attendu && $courriel->attendu !== \Modules\Courriels\Enums\AttenduCourriel::Rien ? $courriel->attendu->libelle() : $courriel->suivi->libelle() }}@if($courriel->suivi === \Modules\Courriels\Enums\SuiviCourriel::ATraiter && $courriel->echeance_le), avant le {{ $courriel->echeance_le->format('d/m') }}@endif</span>
@endif
@if($courriel->categorie && ! ($sansCategorie ?? false))<span class="badge">{{ $courriel->categorie->libelle() }}</span>@endif
