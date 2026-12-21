<?php

namespace Modules\Core\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Modules\Agenda\Models\Evenement;
use Modules\Core\Enums\Role;
use Modules\Core\Notifications\RappelAutonomeNotification;
use Modules\Taches\Models\Tache;

/**
 * Vérifie de façon autonome les rendez-vous imminents (dans les 30 min)
 * et les tâches en retard / non faites, puis notifie le propriétaire sans doublon.
 */
class VerifierRappelsAutonomes extends Command
{
    protected $signature = 'donald:notifications:verifier';

    protected $description = 'Émet les notifications autonomes de Donald (agenda imminent, tâches en retard ou oubliées)';

    public function handle(): int
    {
        $proprietaire = User::query()->where('role', Role::Proprietaire)->where('actif', true)->first();
        if (! $proprietaire) {
            return self::SUCCESS;
        }

        $compteur = 0;
        $maintenant = now();

        // 1. Rendez-vous dans les 30 prochaines minutes.
        $imminents = Evenement::query()
            ->whereBetween('debut_at', [$maintenant, $maintenant->copy()->addMinutes(30)])
            ->get();

        foreach ($imminents as $ev) {
            $cle = 'notif_ev_'.$ev->id.'_'.$ev->debut_at->format('YmdHi');
            if (! Cache::add($cle, true, now()->addHours(12))) {
                continue;
            }
            $proprietaire->notify(new RappelAutonomeNotification(
                'Rendez-vous imminent : '.$ev->titre,
                'Prévu à '.$ev->debut_at->format('H\hi').($ev->lieu ? ' · '.$ev->lieu : ''),
                'agenda',
                route('agenda.index'),
            ));
            $compteur++;
        }

        // 2. Tâches en retard ou dues aujourd'hui non terminées (1 rappel max par tâche et par jour).
        $taches = Tache::query()
            ->whereNull('terminee_at')
            ->whereNotNull('echeance_at')
            ->where('echeance_at', '<=', today()->endOfDay())
            ->limit(15)
            ->get();

        foreach ($taches as $tache) {
            $cle = 'notif_tache_'.$tache->id.'_'.today()->format('Ymd');
            if (! Cache::add($cle, true, now()->addDay())) {
                continue;
            }
            $enRetard = $tache->echeance_at->lt(today()->startOfDay());
            $proprietaire->notify(new RappelAutonomeNotification(
                ($enRetard ? 'Tâche en retard : ' : 'À faire aujourd’hui : ').$tache->titre,
                'Échéance : '.$tache->echeance_at->format('d/m/Y').' · Pôle : '.$tache->pole->libelle(),
                'tache',
                route('taches.index'),
            ));
            $compteur++;
        }

        $this->info("{$compteur} notification(s) autonome(s) émise(s).");

        return self::SUCCESS;
    }
}
