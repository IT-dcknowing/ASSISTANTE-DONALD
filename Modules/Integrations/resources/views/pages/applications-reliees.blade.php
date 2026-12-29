@php
    $ouverte = request('section');
    $ouverte = is_string($ouverte) && (isset($sections[$ouverte]) || $ouverte === 'taxflow') ? $ouverte : 'taskflow';
    $relies = collect($sections)->filter(fn ($s) => $s['liaison']['etat'] === 'relie')->count();
@endphp
<x-core::layouts.app titre="Applications reliées">
    <x-core::titre surtitre="Super administration" titre="Applications reliées" sous="Pour chaque application du cabinet : ce qui a été fait, avec quoi, et ce que Donalde peut y faire. {{ $relies }} sur {{ count($sections) }} {{ $relies > 1 ? 'répondent' : 'répond' }} en ce moment." />

    <div class="flex flex-col gap-6" x-data="{ section: @js($ouverte) }">
        <nav class="carte p-3 flex flex-wrap gap-2" aria-label="Applications">
            @foreach($sections as $cle => $s)
                <button type="button" class="seg" :class="section === '{{ $cle }}' && 'actif'" @click="section = '{{ $cle }}'">{{ $s['titre'] }}</button>
            @endforeach
            <button type="button" class="seg" :class="section === 'taxflow' && 'actif'" @click="section = 'taxflow'">Tax Flow</button>
        </nav>

        @foreach($sections as $cle => $s)
            @php
                $liaison = $s['liaison'];
                $controle = $liaison['controle'];
                $faite = $liaison['etat'] !== 'a_faire';
            @endphp
            <div class="flex flex-col gap-4 max-w-3xl" x-show="section === '{{ $cle }}'" @if($cle !== $ouverte) x-cloak @endif>
                <section class="carte p-6 flex flex-col gap-4">
                    <div class="flex items-start gap-3">
                        <span class="avatar-carre"><x-core::icone nom="applications" /></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-lg">{{ $s['titre'] }}</h2>
                                @include('integrations::partials.badge-liaison', ['etat' => $liaison['etat']])
                            </div>
                            <p class="aide">{{ $s['role'] }}.</p>
                        </div>
                    </div>

                    @if($liaison['etat'] === 'a_faire')
                        <p class="text-sm m-0">Le code est prêt dans Donalde. Il reste une commande à lancer, dans le terminal du serveur, depuis le dossier de Donalde :</p>
                        <pre class="text-xs rounded-xl border border-trait p-3 overflow-x-auto m-0">{{ $cle === 'taskflow' ? 'php artisan donalde:taskflow NUMERO --adresse=https://adresse-de-taskflow' : "php artisan donalde:relier {$s['commande']}" }}</pre>
                        <p class="aide m-0">Elle trouve le dossier, montre le nom du compte et demande votre accord avant d’écrire quoi que ce soit.</p>
                    @elseif($liaison['etat'] === 'a_controler')
                        <p class="text-sm m-0">Les réglages sont posés. Vérifiez la liaison, ou attendez une minute.</p>
                    @elseif($liaison['etat'] === 'en_panne')
                        <p class="text-sm m-0">{{ ucfirst((string) $controle['message']) }}.</p>
                    @else
                        <dl class="flex flex-col gap-2 text-sm m-0">
                            <div><dt class="aide inline">Compte relié : </dt><dd class="inline font-semibold m-0">{{ $controle['nom'] ?? 'sans nom' }}</dd></div>
                            @if($cle === 'taskflow')
                                <div><dt class="aide inline">Il voit : </dt><dd class="inline m-0">{{ $controle['actifs'] }} employés actifs, {{ $controle['ouvertes'] }} tâches ouvertes</dd></div>
                            @else
                                <div><dt class="aide inline">Il voit : </dt><dd class="inline m-0">{{ $controle['toutes'] ? 'toutes les entreprises ('.$controle['entreprises'].')' : $controle['entreprises'].' '.($controle['entreprises'] > 1 ? 'entreprises' : 'entreprise') }}</dd></div>
                                <div><dt class="aide inline">Entreprise prise par défaut : </dt><dd class="inline m-0">{{ $controle['entreprise'] ?? 'aucune, Donalde demande laquelle' }}</dd></div>
                            @endif
                        </dl>
                    @endif

                    @if($faite)
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="aide">{{ $controle ? 'Vérifié '.\Illuminate\Support\Carbon::parse($controle['le'])->diffForHumans() : '' }}</span>
                            <div class="flex flex-wrap gap-2">
                                @if($liaison['adresse'])
                                    <a href="{{ $liaison['adresse'] }}" target="_blank" rel="noopener noreferrer" class="btn btn-blanc btn-sm">Ouvrir {{ $s['titre'] }}</a>
                                @endif
                                <form method="POST" action="{{ route('admin.applications.verifier', $cle) }}">@csrf<button class="btn btn-noir btn-sm">Vérifier</button></form>
                            </div>
                        </div>
                    @endif
                </section>

                <section class="carte p-6 flex flex-col gap-3">
                    <h3 class="text-base m-0">Ce qui a été fait</h3>
                    <ul class="text-sm flex flex-col gap-2 pl-5 list-disc m-0">
                        @if($s['parAdresse'])
                            <li>Donalde passe par l’adresse et le jeton enregistrés dans Connexions.</li>
                        @else
                            <li>{{ $s['titre'] }} et Donalde sont sur le même serveur. Donalde ouvre {{ $s['titre'] }} depuis son dossier et se sert de son code. Aucun fichier de {{ $s['titre'] }} n’a été changé.</li>
                            <li>Dossier : {{ $s['dossier'] ?? 'pas encore choisi, la commande le trouve' }}</li>
                            <li>Les réglages {{ $faite ? 'sont' : 'seront' }} dans le fichier .env de Donalde, aux lignes {{ $s['env'] }}_… Aucun mot de passe n’est enregistré.</li>
                        @endif
                        <li>Une liste fermée d’actions : tout ce qui n’y est pas est refusé, même si le compte relié est administrateur.</li>
                    </ul>
                    <h3 class="text-base m-0 mt-2">Ressources utilisées</h3>
                    <ul class="text-sm flex flex-col gap-2 pl-5 list-disc m-0">
                        @foreach($s['ressources'] as $ressource)<li>{{ $ressource }}</li>@endforeach
                    </ul>
                </section>

                <section class="carte p-6 flex flex-col gap-3">
                    <h3 class="text-base m-0">Ce que Donalde peut y faire</h3>
                    @foreach(['lire' => 'Lire', 'ecrire' => 'Faire, sur ordre du propriétaire', 'supprimer' => 'Supprimer, après confirmation'] as $droit => $libelle)
                        @if($s['resume'][$droit] !== [])
                            <div>
                                <p class="text-sm font-semibold m-0">{{ $libelle }}@if(! in_array($droit, $s['droits'], true)) <span class="badge b-contour">Retiré</span>@endif</p>
                                <ul class="text-sm flex flex-col gap-1 pl-5 list-disc m-0 mt-1">
                                    @foreach($s['resume'][$droit] as $ligne)<li>{{ $ligne }}</li>@endforeach
                                </ul>
                            </div>
                        @endif
                    @endforeach
                    <div>
                        <p class="text-sm font-semibold m-0">Jamais</p>
                        <ul class="text-sm flex flex-col gap-1 pl-5 list-disc m-0 mt-1">
                            @foreach($s['jamais'] as $ligne)<li>{{ $ligne }}</li>@endforeach
                        </ul>
                    </div>
                    @if($s['routes'] !== [])
                        <details>
                            <summary class="aide cursor-pointer">Les {{ count($s['routes']) }} demandes acceptées, une par une</summary>
                            <ul class="text-xs flex flex-col gap-2 m-0 mt-3 list-none">
                                @foreach($s['routes'] as [$methode, $chemin, , , $explication])
                                    <li><code class="font-mono break-all">{{ $methode }} {{ $chemin }}</code><span class="block muted">{{ $explication }}</span></li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </section>

                <section class="carte p-6 flex flex-col gap-3">
                    <h3 class="text-base m-0">Dernières actions de Donalde</h3>
                    @forelse($s['actions'] as $action)
                        <p class="text-sm m-0">{{ $action['quoi'] }} <span class="aide">· {{ $action['quand'] }}</span></p>
                    @empty
                        <p class="aide m-0">Aucun changement fait dans {{ $s['titre'] }}. Les lectures ne sont pas listées.</p>
                    @endforelse
                    <details>
                        <summary class="aide cursor-pointer">Changer de compte, retirer un droit ou délier</summary>
                        <ul class="text-sm flex flex-col gap-2 pl-5 list-disc m-0 mt-3">
                            <li>Changer de compte : <code class="font-mono break-all">php artisan {{ $cle === 'taskflow' ? 'donalde:taskflow NUMERO' : "donalde:relier {$s['commande']} --changer" }}</code></li>
                            <li>Retirer un droit : enlevez son mot de {{ $s['env'] }}_DROITS dans le fichier .env de Donalde, puis <code class="font-mono break-all">php artisan optimize:clear</code></li>
                            <li>Délier : videz {{ $s['env'] }}_DOSSIER, puis la même commande. Rien à défaire dans {{ $s['titre'] }}.</li>
                        </ul>
                    </details>
                </section>
            </div>
        @endforeach

        <section class="carte p-6 flex flex-col gap-4 max-w-3xl" x-show="section === 'taxflow'" @if($ouverte !== 'taxflow') x-cloak @endif>
            <div class="flex items-start gap-3">
                <span class="avatar-carre"><x-core::icone nom="applications" /></span>
                <div class="min-w-0 flex-1 flex flex-wrap items-center gap-2">
                    <h2 class="text-lg">Tax Flow</h2>
                    @include('integrations::partials.badge-liaison', ['etat' => 'a_faire'])
                </div>
            </div>
            <p class="text-sm m-0">Rien n’a été fait : son dossier et son code n’ont pas encore été situés. Cette commande montre toutes les applications visibles sur le serveur, avec leur dossier :</p>
            <pre class="text-xs rounded-xl border border-trait p-3 overflow-x-auto m-0">php artisan donalde:relier</pre>
            <p class="aide m-0">Une fois le dossier connu, son code doit être lu avant de décider ce que Donalde peut y faire.</p>
        </section>
    </div>
</x-core::layouts.app>
