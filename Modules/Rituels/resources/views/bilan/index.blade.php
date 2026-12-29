@php
    use Illuminate\Support\Carbon;
    use Modules\Rituels\Services\BilanDesActions;
    use Modules\Rituels\Services\BilanDuMois;

    $c = $bilan === null ? null : $bilan->contenu + BilanDesActions::VIDE;
    $retards = collect($c['taches_ouvertes'] ?? [])->where('retard', true)->count();
    $finis = collect($c['projets'] ?? [])->where('fini', true)->count();
    $jour = fn (?string $d, string $format = 'j M'): string => $d === null ? '' : preg_replace('/\b1 (?=\p{L})/u', '1er ', Carbon::parse($d)->translatedFormat($format));
    $moisCle = $mois->format('Y-m');
    $enCours = $mois->isSameMonth(now());
    $aPrevoir = collect($c['planning'] ?? [])->filter(fn ($p) => $p['a_prevoir'] && $p['tache_id'] === null && ($p['courriel_id'] === null || $suivis->get($p['courriel_id'], false)));
@endphp
<x-core::layouts.app titre="Bilan du mois">
    <div class="flex flex-wrap items-end justify-between gap-3 mb-5">
        <div class="min-w-0">
            <p class="micro text-gris">Bilan du mois</p>
            <h1 class="text-3xl mt-1">{{ ucfirst($mois->translatedFormat('F Y')) }}</h1>
            @if($bilan)<p class="aide mt-1.5">{{ ucfirst($bilan->periodeEnClair()) }}, fait {{ $bilan->fait_le->isToday() ? "aujourd'hui" : 'le '.$bilan->fait_le->translatedFormat('j F') }} à {{ $bilan->fait_le->format('H\hi') }}@if($bilan->envoye_le), envoyé à {{ $bilan->envoye_a }}@endif</p>@endif
        </div>
        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
            <form method="GET" action="{{ route('bilans.index') }}" class="w-full sm:w-auto">
                <select name="mois" class="saisie !min-h-[36px]" aria-label="Choisir le mois" data-soumission-auto>
                    @foreach($choix as $cle => $libelle)<option value="{{ $cle }}" @selected($cle === $moisCle)>{{ $libelle }}</option>@endforeach
                </select>
            </form>
            @if($bilan)
                <a href="{{ route('bilans.pdf', $bilan) }}" class="btn btn-or btn-sm"><x-core::icone nom="telecharger" taille="15" /> PDF</a>
                @if($adresse)
                    <form method="POST" action="{{ route('bilans.envoyer', $bilan) }}" data-confirmer="Envoyer ce bilan à {{ $adresse }} ?">@csrf<button class="btn btn-blanc btn-sm"><x-core::icone nom="mail" taille="15" /> Me l’envoyer</button></form>
                @else
                    <a href="{{ route('core.reglages') }}#bilan" class="btn btn-blanc btn-sm"><x-core::icone nom="mail" taille="15" /> Recevoir par mail</a>
                @endif
            @endif
        </div>
    </div>

    @if(! $bilan)
        <div class="carte p-6 md:p-8">
            <h2 class="text-xl m-0">Pas encore de bilan pour ce mois</h2>
            <p class="mt-2 max-w-[60ch]">
                @if($reprise['commencee'] && ! $reprise['terminee'])
                    Je relis encore vos anciens mails ({{ $reprise['lus'] }} sur {{ $reprise['total'] }}). Le bilan se fera tout seul à la fin du mois. Vous pouvez aussi l’avoir maintenant, il sera incomplet.
                @else
                    Il se fait tout seul à la fin de chaque mois : tâches, plans d’action, réunions et mails. Vous pouvez aussi l’avoir maintenant.
                @endif
            </p>
            <form method="POST" action="{{ route('bilans.faire') }}" class="mt-4">@csrf<input type="hidden" name="mois" value="{{ $moisCle }}"><button class="btn btn-or">Faire le bilan {{ $enCours ? 'maintenant' : 'de ce mois' }}</button></form>
        </div>
    @else
        <dl class="carte grid grid-cols-2 md:grid-cols-5 mb-5 overflow-hidden">
            @foreach([
                ['Tâches faites', count($c['taches_faites']), $c['taches_creees'].' ajoutée'.($c['taches_creees'] > 1 ? 's' : '').' ce mois-ci', 'col-span-2 md:col-span-1 bg-or'],
                ['Restent à faire', count($c['taches_ouvertes']), $retards ? $retards.' en retard' : 'aucune en retard', ''],
                ['Projets suivis', count($c['projets']), $finis ? $finis.' terminé'.($finis > 1 ? 's' : '') : 'en cours', ''],
                ['Mails reçus', $c['recus'], $c['automatiques'].' automatique'.($c['automatiques'] > 1 ? 's' : ''), ''],
                ['Mails à traiter', count($c['non_traites']), ($n = collect($c['non_traites'])->where('urgent', true)->count()) ? $n.' urgent'.($n > 1 ? 's' : '') : 'aucun urgent', ''],
            ] as [$libelle, $nombre, $precision, $classe])
                <div class="p-4 md:p-5 border-trait {{ $loop->first ? 'max-md:border-b' : 'md:border-l' }} {{ in_array($loop->index, [2, 4], true) ? 'max-md:border-l' : '' }} {{ in_array($loop->index, [1, 2], true) ? 'max-md:border-b' : '' }} {{ $classe }}">
                    <dt class="text-[13px] font-semibold">{{ $libelle }}</dt>
                    <dd class="m-0"><span class="chiffre block text-3xl mt-1">{{ $nombre }}</span><span class="block text-xs mt-1 {{ $loop->first ? '' : 'text-gris' }}">{{ $precision }}</span></dd>
                </div>
            @endforeach
        </dl>

        <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_minmax(320px,400px)] gap-5 items-start">
            <div class="grid grid-cols-1 gap-5 min-w-0">
                <section class="carte p-5 md:p-6">
                    <h2 class="text-xl m-0">L’essentiel</h2>
                    <p class="mt-3 whitespace-pre-line leading-relaxed max-w-[70ch]">{{ $c['synthese'] ?? BilanDuMois::phrase($c) }}</p>
                    @if($bilan->seRedige())
                        <p class="aide mt-3">J’écris la synthèse. <a href="{{ route('bilans.index', ['mois' => $moisCle]) }}" class="font-bold text-black">Actualiser dans une minute</a></p>
                    @elseif($c['synthese'] === null)
                        <p class="aide mt-3">La synthèse écrite n’a pas pu se faire. Les nombres et les listes sont complets.</p>
                    @endif
                    @if($reserve = BilanDuMois::reserve($c))<p class="text-sm mt-3 p-3 rounded-xl bg-or-pale">{{ $reserve }}</p>@endif
                    <form method="POST" action="{{ route('bilans.faire') }}" class="mt-4">@csrf<input type="hidden" name="mois" value="{{ $moisCle }}"><button class="btn btn-blanc btn-sm"><x-core::icone nom="report" taille="15" /> Mettre à jour ce bilan</button></form>
                </section>

                @foreach([
                    ['Ce qui a été fait', $c['taches_faites'], 'Aucune tâche notée comme faite ce mois-ci.', true],
                    ['Ce qui reste à faire', $c['taches_ouvertes'], 'Aucune tâche ne reste ouverte.', true],
                ] as [$titre, $taches, $vide, $ouvert])
                    <details class="carte group" @if($ouvert) open @endif>
                        <summary class="flex items-center gap-3 p-5 md:px-6 cursor-pointer list-none"><h2 class="text-xl m-0">{{ $titre }}</h2><span class="aide">{{ count($taches) }}</span><span class="ml-auto transition-transform group-open:rotate-180"><x-core::icone nom="chevron" /></span></summary>
                        <ul class="border-t border-trait list-none p-0 m-0 text-sm">
                            @forelse($taches as $t)
                                <li class="px-5 md:px-6 py-3 border-b border-trait last:border-b-0 flex items-baseline gap-3">
                                    <span class="flex-1 min-w-0"><b class="block [overflow-wrap:anywhere]">{{ $t['titre'] }}</b><span class="aide">{{ $t['pole'] }}</span></span>
                                    @if($t['retard'] ?? false)<span class="badge b-alerte flex-none">En retard, {{ $jour($t['le']) }}</span>@else<span class="aide flex-none">{{ $t['le'] === null ? 'Sans date' : $jour($t['le']) }}</span>@endif
                                </li>
                            @empty
                                <li class="aide px-5 md:px-6 py-4">{{ $vide }}</li>
                            @endforelse
                            @if($loop->last && $c['taches_reportees'])<li class="aide px-5 md:px-6 py-3 border-t border-trait">{{ $c['taches_reportees'] }} tâche{{ $c['taches_reportees'] > 1 ? 's remises' : ' remise' }} à plus tard pendant le mois.</li>@endif
                        </ul>
                    </details>
                @endforeach

                @if($c['projets'] !== [] || $c['objectifs'] !== [])
                    <section class="carte p-5 md:p-6">
                        <h2 class="text-xl m-0">Plans d’action</h2>
                        <div class="mt-2 divide-y divide-trait">
                            @foreach($c['projets'] as $p)
                                <div class="py-3.5 last:pb-0">
                                    <div class="flex flex-wrap items-center gap-2"><h3 class="text-base font-bold m-0">{{ $p['titre'] }}</h3><span class="badge {{ $p['fini'] ? 'b-ok' : 'b-neutre' }}">{{ $p['etat'] }}</span><span class="aide">{{ $p['pole'] }}</span></div>
                                    @if($p['suite'])<p class="text-sm mt-1 mb-0">Prochaine action : {{ $p['suite'] }}@if($p['suite_le']), <span @class(['font-bold text-alerte' => $p['retard']])>{{ $p['retard'] ? 'prévue le '.$jour($p['suite_le'], 'j F').', dépassée' : 'le '.$jour($p['suite_le'], 'j F') }}</span>@endif</p>@elseif(! $p['fini'] && $p['etat'] === 'Actif')<p class="aide mt-1 mb-0">Prochaine action pas encore fixée.</p>@endif
                                </div>
                            @endforeach
                            @foreach($c['objectifs'] as $o)
                                <div class="py-3.5 last:pb-0"><div class="flex flex-wrap items-center gap-2"><h3 class="text-base font-bold m-0">{{ $o['titre'] }}</h3><span class="badge {{ $o['fini'] ? 'b-ok' : 'b-neutre' }}">Objectif {{ mb_strtolower($o['etat']) }}</span><span class="aide">{{ $o['pole'] }}@if($o['avant']), pour le {{ $jour($o['avant'], 'j F Y') }}@endif</span></div></div>
                            @endforeach
                        </div>
                    </section>
                @endif

                @if($c['sujets'] !== [])
                    <section class="carte p-5 md:p-6">
                        <h2 class="text-xl m-0">Les sujets du mois</h2>
                        <div class="mt-2 divide-y divide-trait">
                            @foreach($c['sujets'] as $s)
                                <div class="py-3.5 last:pb-0"><h3 class="text-base font-bold m-0">{{ $s['titre'] }}</h3><p class="text-sm mt-1 mb-0">{{ $s['dit'] }}</p>@if($s['etat'])<p class="text-sm mt-1 mb-0 text-gris">{{ $s['etat'] }}</p>@endif</div>
                            @endforeach
                        </div>
                    </section>
                @endif

                @foreach([
                    ['Mails à traiter', $c['non_traites'], 'Tout a eu une réponse.', false],
                    ['Mails urgents', $c['urgents'], 'Aucun mail urgent ce mois-ci.', false],
                    ['Mails traités', $c['traites'], 'Aucun mail réglé ce mois-ci.', false],
                ] as [$titre, $mails, $vide, $ouvert])
                    <details class="carte group" @if($ouvert) open @endif>
                        <summary class="flex items-center gap-3 p-5 md:px-6 cursor-pointer list-none"><h2 class="text-xl m-0">{{ $titre }}</h2><span class="aide">{{ count($mails) }}</span><span class="ml-auto transition-transform group-open:rotate-180"><x-core::icone nom="chevron" /></span></summary>
                        <div class="border-t border-trait">
                            @forelse($mails as $m)
                                @php($encore = $suivis->get($m['id'], $m['suivi'] === 'a_traiter'))
                                <div class="px-5 md:px-6 py-3.5 border-b border-trait last:border-b-0">
                                    <div class="flex items-baseline gap-3"><span class="text-[13px] font-semibold text-gris truncate">{{ $m['expediteur'] }}</span><span class="aide ml-auto flex-none">{{ $jour($m['recu_le']) }}</span></div>
                                    @if($suivis->has($m['id']))<a href="{{ route('courriels.show', $m['id']) }}" class="block font-bold text-black no-underline hover:underline mt-0.5">{{ $m['action'] ?: $m['sujet'] }}</a>@else<b class="block mt-0.5">{{ $m['action'] ?: $m['sujet'] }}</b>@endif
                                    <p class="text-sm mt-0.5 mb-0 [overflow-wrap:anywhere]">{{ $m['dit'] }}</p>
                                    <div class="flex flex-wrap gap-1.5 mt-2 empty:hidden">
                                        @if($m['suivi'] === 'a_traiter' && ! $encore)<span class="badge b-ok">Réglé depuis</span>
                                        @elseif(! $encore)<span class="badge b-ok">{{ $m['suivi'] === 'repondu' ? 'Répondu' : 'Réglé' }}</span>
                                        @else
                                            @if($m['urgent'])<span class="badge b-alerte">Urgent</span>@endif
                                            @if($m['echeance'])<span class="badge {{ $m['echeance'] < today()->toDateString() ? 'b-alerte' : 'b-attention' }}">{{ $m['echeance'] < today()->toDateString() ? 'Échéance passée le ' : 'Avant le ' }}{{ $jour($m['echeance'], 'j F') }}</span>@endif
                                        @endif
                                    </div>
                                </div>
                            @empty
                                <p class="aide px-5 md:px-6 py-4 m-0">{{ $vide }}</p>
                            @endforelse
                        </div>
                    </details>
                @endforeach
            </div>

            <div class="grid grid-cols-1 gap-5 min-w-0">
                <section class="carte scroll-mt-24" id="planning">
                    <div class="p-5 border-b border-trait">
                        <h2 class="text-xl m-0">Planning proposé</h2>
                        <p class="aide mt-1.5 mb-0">Rien n’entre dans vos tâches sans votre accord.</p>
                        @if($aPrevoir->isNotEmpty())
                            <form method="POST" action="{{ route('bilans.planning', $bilan) }}" class="mt-3">@csrf<button class="btn btn-noir btn-sm w-full"><x-core::icone nom="plus" taille="15" /> Tout ajouter à mes tâches ({{ $aPrevoir->count() }})</button></form>
                        @endif
                    </div>
                    @forelse(collect($c['planning'])->groupBy('jour') as $date => $points)
                        <div class="px-5 py-3.5 border-b border-trait last:border-b-0">
                            <h3 class="text-sm font-bold m-0">{{ ucfirst($jour($date, 'l j F')) }}</h3>
                            <ul class="mt-1.5 grid gap-2.5 list-none p-0 m-0">
                                @foreach($points as $p)
                                    @php($propose = $aPrevoir->contains('cle', $p['cle']))
                                    <li class="flex items-start gap-3">
                                        <span class="flex-1 min-w-0"><span class="block text-sm [overflow-wrap:anywhere]">@if($p['heure'])<b class="chiffre">{{ $p['heure'] }}</b> @endif{{ $p['titre'] }}</span><span class="aide block">{{ $p['pourquoi'] }}</span></span>
                                        @if($propose)
                                            <form method="POST" action="{{ route('bilans.planning', $bilan) }}" class="flex-none">@csrf<input type="hidden" name="cle" value="{{ $p['cle'] }}"><button class="btn btn-blanc btn-sm" aria-label="Ajouter « {{ $p['titre'] }} » à mes tâches">Ajouter</button></form>
                                        @else
                                            <span class="aide flex-none pt-0.5">{{ ! $p['a_prevoir'] ? 'Prévu' : ($p['tache_id'] !== null ? 'Ajouté' : 'Réglé') }}</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @empty
                        <p class="aide p-5 m-0">Rien à prévoir pour l’instant.</p>
                    @endforelse
                </section>

                @if($c['reunions'] !== [])
                    <section class="carte p-5">
                        <h2 class="text-xl m-0">Réunions et rendez-vous</h2>
                        <ul class="mt-3 grid gap-2.5 list-none p-0 m-0 text-sm">
                            @foreach(array_slice($c['reunions'], 0, 30) as $r)
                                <li><span class="flex items-baseline gap-2"><b class="flex-1 min-w-0">{{ $r['titre'] }}</b><span class="aide flex-none">{{ $jour($r['le']) }}</span></span>@foreach(array_slice($r['decisions'], 0, 3) as $d)<span class="block mt-0.5">Décidé : {{ $d }}</span>@endforeach</li>
                            @endforeach
                        </ul>
                        @if(count($c['reunions']) > 30)<p class="aide mt-3 mb-0">Et {{ count($c['reunions']) - 30 }} de plus, dans l’agenda.</p>@endif
                    </section>
                @endif

                @foreach([
                    ['Échéances clients traitées', array_map(fn ($m) => ['titre' => $m['client'], 'sous' => $m['titre'], 'droite' => $jour($m['le'])], $c['missions'])],
                    ['Travaux rendus par Donalde', array_map(fn ($t) => ['titre' => $t['titre'], 'sous' => null, 'droite' => $jour($t['le'])], $c['travaux'])],
                    ['Habitudes', array_map(fn ($h) => ['titre' => $h['titre'], 'sous' => null, 'droite' => $h['tenus'].' jour'.($h['tenus'] > 1 ? 's' : '').' sur '.$h['prevus']], $c['habitudes'])],
                ] as [$titre, $lignes])
                    @if($lignes !== [])
                        <section class="carte p-5">
                            <h2 class="text-xl m-0">{{ $titre }}</h2>
                            <ul class="mt-3 grid gap-2 list-none p-0 m-0 text-sm">
                                @foreach($lignes as $l)
                                    <li class="flex items-baseline gap-3"><span class="flex-1 min-w-0"><b class="block">{{ $l['titre'] }}</b>@if($l['sous'])<span class="aide">{{ $l['sous'] }}</span>@endif</span><span class="aide flex-none">{{ $l['droite'] }}</span></li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                @endforeach

                @if($c['aussi'] !== [])
                    <section class="carte p-5"><h2 class="text-xl m-0">Aussi ce mois-ci</h2><p class="text-sm mt-2 mb-0">{{ ucfirst(implode(', ', $c['aussi'])) }}.</p></section>
                @endif

                @if($c['clients'] !== [])
                    <section class="carte p-5">
                        <h2 class="text-xl m-0">Clients qui ont écrit</h2>
                        <ul class="mt-3 grid gap-2 list-none p-0 m-0 text-sm">
                            @foreach($c['clients'] as $l)
                                <li class="flex items-baseline gap-3"><b class="flex-1 min-w-0">{{ $l['nom'] }}</b><span class="aide flex-none">{{ $l['messages'] }} message{{ $l['messages'] > 1 ? 's' : '' }}@if($l['ouverts']), {{ $l['ouverts'] }} à traiter @endif</span></li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>
        </div>
    @endif
</x-core::layouts.app>
