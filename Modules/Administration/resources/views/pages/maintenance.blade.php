<x-core::layouts.app titre="Maintenance">
    <x-core::titre surtitre="Super administration" titre="Maintenance & remise à zéro" sous="Videz toutes les données de test avant la mise en production. Les comptes utilisateurs, vos clés API (Connexions & Coffre) et le journal d’audit restent intacts." />

    <div class="grid lg:grid-cols-2 gap-6 items-start">
        <div class="carte p-6 flex flex-col gap-4">
            <div class="flex items-center justify-between">
                <h2 class="text-lg m-0">Vider les données de l’application</h2>
                <span class="badge b-attention">{{ $totalLignes }} enregistrement(s)</span>
            </div>

            <div class="rounded-xl border border-trait bg-fond p-4 text-sm flex flex-col gap-1.5">
                <p class="font-bold m-0">Éléments conservés :</p>
                <ul class="list-disc pl-5 m-0 text-xs muted">
                    <li>Tous les utilisateurs (`users`) et leur double authentification</li>
                    <li>Toutes les clés API et réglages (`Connexions` & `Coffre de clés`)</li>
                    <li>Le journal d’audit infalsifiable (`journal_audit`)</li>
                </ul>
            </div>

            <form method="POST" action="{{ route('admin.maintenance.vider') }}" class="flex flex-col gap-4" data-confirmer="Confirmer la suppression de toutes les données métier (tâches, agenda, finances, discussions, réunions, courriels…) ? Les utilisateurs seront conservés.">
                @csrf
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="conserver_memoire" value="1" class="accent-black" checked>
                    Conserver les données injectées dans <strong>Mémoire IA</strong>
                </label>

                <x-core::champ nom="confirmation" libelle="Saisissez VIDER en majuscules pour confirmer" placeholder="VIDER" requis />

                <button class="btn btn-noir"><x-core::icone nom="poubelle" taille="16" /> Vider l’application maintenant</button>
            </form>
        </div>

        <div class="carte p-6 flex flex-col gap-3">
            <h2 class="text-lg m-0">Tables concernées ({{ $tables->count() }})</h2>
            <p class="aide m-0">Toutes ces tables seront vidées (sauf Mémoire IA si la case est cochée).</p>
            <div class="max-h-96 overflow-y-auto border-t border-trait pt-2">
                <table class="tableau">
                    <thead>
                        <tr><th>Table</th><th class="text-right">Lignes</th></tr>
                    </thead>
                    <tbody>
                        @foreach($tables as $table)
                            <tr>
                                <td class="font-mono text-xs">{{ $table['nom'] }}</td>
                                <td class="text-right text-xs font-bold">{{ $table['lignes'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-core::layouts.app>
