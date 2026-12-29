<x-core::layouts.app titre="Équipe">
    <x-core::titre surtitre="Suivi du cabinet" titre="Équipe" :sous="'Semaine du '.$lundi->translatedFormat('j F').' au '.$lundi->copy()->endOfWeek()->translatedFormat('j F Y').' : tâches de TASKFLOW et pointages, par collaborateur.'">
        @if($configure && $enCours)
            <x-slot:actions>
                <form method="POST" action="{{ route('integrations.equipe.relever') }}">@csrf<button class="btn btn-blanc btn-sm"><x-core::icone nom="report" taille="15" /> Actualiser</button></form>
            </x-slot:actions>
        @endif
    </x-core::titre>

    @if($semaines->isNotEmpty())
        <div class="flex flex-wrap gap-2 mb-6">
            @foreach($semaines as $semaine)
                <a href="{{ route('integrations.equipe', ['semaine' => \Illuminate\Support\Carbon::parse($semaine)->toDateString()]) }}" class="seg {{ $lundi->isSameDay($semaine) ? 'actif' : '' }}">{{ \Illuminate\Support\Carbon::parse($semaine)->translatedFormat('j M') }}</a>
            @endforeach
        </div>
    @endif

    @if($configure && $panne)
        <div class="carte p-5 mb-6 flex gap-3 items-start">
            <x-core::icone nom="alerte" />
            <p class="text-sm">TASKFLOW ne répond plus depuis le {{ \Illuminate\Support\Carbon::parse($panne['depuis'])->translatedFormat('j F à H\hi') }} : {{ $panne['raison'] }}. Les chiffres affichés sont ceux de la dernière relève réussie.</p>
        </div>
    @endif

    @if(! $configure && ! $rapport)
        <div class="carte"><x-core::vide icone="utilisateurs" texte="TASKFLOW n’est pas encore connecté. Le super administrateur renseigne son adresse et son jeton dans Connexions." /></div>
    @elseif(! $rapport)
        <div class="carte"><x-core::vide icone="utilisateurs" texte="Aucun relevé pour cette semaine. La relève passe toutes les heures entre 7h et 21h." /></div>
    @else
        @php($d = $rapport->donnees)
        @php($t = $d['totaux'])
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
            <article class="carte p-5"><p class="micro muted">Terminées</p><p class="chiffre text-3xl mt-2">{{ $t['terminees'] }}</p><p class="aide mt-1">{{ $t['terminees_en_retard'] }} après l’échéance</p></article>
            <article class="carte p-5"><p class="micro muted">En retard</p><p class="chiffre text-3xl mt-2 {{ $t['en_retard'] ? 'text-alerte' : '' }}">{{ $t['en_retard'] }}</p><p class="aide mt-1">sur {{ $t['ouvertes'] }} ouverte(s)</p></article>
            <article class="carte p-5"><p class="micro muted">À valider</p><p class="chiffre text-3xl mt-2">{{ $t['a_valider'] }}</p><p class="aide mt-1">{{ $t['sans_echeance'] }} sans échéance</p></article>
            <article class="carte p-5"><p class="micro muted">Arrivées en retard</p>
                @if($d['pointages']['etat'] === 'ok')
                    <p class="chiffre text-3xl mt-2">{{ $t['retards_pointage'] }}</p><p class="aide mt-1">{{ $t['absences'] }} absence(s) non justifiée(s)</p>
                @else
                    <p class="aide mt-3">{{ $d['pointages']['etat'] === 'en_panne' ? 'Pointages injoignables à la dernière relève.' : 'Pointages pas encore connectés.' }}</p>
                @endif
            </article>
        </div>

        <p class="aide mb-4">Relevé le {{ $rapport->releve_le->translatedFormat('l j F à H\hi') }}.{{ $d['complet'] ? '' : ' La liste des tâches était trop longue : elle est incomplète.' }}</p>

        <div class="grid gap-6">
            @foreach($d['employes'] as $employe)
                <section class="carte" id="employe-{{ $employe['id'] }}">
                    <header class="p-5 border-b border-trait flex flex-wrap items-center justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="text-lg">{{ $employe['nom'] }}</h2>
                            <p class="aide">{{ $employe['service'] ?? 'Service non renseigné' }}{{ $employe['actif'] ? '' : ' · compte inactif' }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="badge">{{ count($employe['terminees']) }} terminée(s)</span>
                            <span class="badge">{{ count($employe['en_cours']) }} en cours</span>
                            @if($employe['a_valider'])<span class="badge">{{ count($employe['a_valider']) }} à valider</span>@endif
                            @if($employe['en_retard'])<span class="badge b-alerte">{{ count($employe['en_retard']) }} en retard</span>@endif
                        </div>
                    </header>

                    @if($employe['presence'])
                        @php($p = $employe['presence'])
                        <div class="p-5 border-b border-trait text-sm">
                            <p><b>Présence :</b> {{ $p['jours_presents'] }} jour(s), {{ $p['retards'] }} retard(s){{ $p['minutes_retard'] ? ' ('.$p['minutes_retard'].' min)' : '' }}, {{ $p['absences'] }} absence(s) non justifiée(s), {{ $p['absences_justifiees'] }} justifiée(s).</p>
                            @if($p['jours'])
                                <p class="aide mt-1">{{ collect($p['jours'])->map(fn (array $j): string => \Illuminate\Support\Carbon::parse($j['date'])->translatedFormat('D').' '.($j['arrivee'] ?? $j['statut']).($j['minutes_retard'] ? " (+{$j['minutes_retard']} min)" : ''))->join(' · ') }}</p>
                            @endif
                        </div>
                    @elseif($d['pointages']['etat'] === 'ok')
                        <p class="aide p-5 border-b border-trait">Aucun pointage rattaché à cette personne.</p>
                    @endif

                    @foreach(['en_retard' => 'En retard', 'a_valider' => 'À valider', 'terminees' => 'Terminées', 'en_cours' => 'En cours'] as $cle => $libelle)
                        @if($employe[$cle])
                            <details class="border-b border-trait" @if($cle === 'en_retard') open @endif>
                                <summary class="p-5 cursor-pointer font-semibold">{{ $libelle }} ({{ count($employe[$cle]) }})</summary>
                                @foreach($employe[$cle] as $tache)
                                    <div class="ligne text-sm">
                                        <span class="flex-1 min-w-0"><span class="block font-semibold">{{ $tache['titre'] }}</span><span class="aide block">{{ $tache['client'] ? $tache['client'].' · ' : '' }}{{ $tache['echeance'] ? 'échéance '.\Illuminate\Support\Carbon::parse($tache['echeance'])->format('d/m/Y') : 'sans échéance' }}{{ $tache['terminee_le'] ? ' · terminée le '.\Illuminate\Support\Carbon::parse($tache['terminee_le'])->format('d/m/Y') : '' }}</span></span>
                                        @if($tache['jours_retard'])<span class="badge b-alerte">{{ $tache['jours_retard'] }} j de retard</span>@endif
                                    </div>
                                @endforeach
                            </details>
                        @endif
                    @endforeach

                    @if(! $employe['terminees'] && ! $employe['en_cours'] && ! $employe['en_retard'] && ! $employe['a_valider'])
                        <p class="aide p-5">Aucune tâche dans TASKFLOW cette semaine.</p>
                    @endif

                    @if($configure && $enCours && $employe['actif'] && ! ($employe['soi'] ?? false) && $employe['en_retard'])
                        <div class="p-5">
                            <details class="mb-3"><summary class="aide cursor-pointer">{{ $suivi->peutRelancer() ? 'Voir le message de relance' : 'Voir un message de relance à copier' }}</summary><p class="text-sm whitespace-pre-line mt-2 p-3 rounded-xl bg-or-pale">{{ $suivi->texteRelance($employe) }}</p></details>
                            @if($suivi->peutRelancer())
                                <form method="POST" action="{{ route('integrations.equipe.relancer', $employe['id']) }}" data-confirmer="Envoyer ce message à {{ $employe['nom'] }} dans TASKFLOW ?">@csrf<button class="btn btn-or btn-sm"><x-core::icone nom="envoyer" taille="15" /> Relancer dans TASKFLOW</button></form>
                            @endif
                        </div>
                    @endif
                </section>
            @endforeach

            @if($d['sans_responsable'])
                <section class="carte">
                    <header class="p-5 border-b border-trait"><h2 class="text-lg">Tâches sans responsable</h2></header>
                    @foreach($d['sans_responsable'] as $tache)
                        <div class="ligne text-sm"><span class="flex-1 min-w-0"><span class="block font-semibold">{{ $tache['titre'] }}</span><span class="aide block">{{ $tache['echeance'] ? 'échéance '.\Illuminate\Support\Carbon::parse($tache['echeance'])->format('d/m/Y') : 'sans échéance' }}</span></span></div>
                    @endforeach
                </section>
            @endif

            @if($d['pointages']['non_rapproches'])
                <p class="aide">Pointages non rattachés à un compte TASKFLOW : {{ implode(', ', $d['pointages']['non_rapproches']) }}. Utilisez la même adresse e-mail dans les deux applications.</p>
            @endif
        </div>
    @endif
</x-core::layouts.app>
