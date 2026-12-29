<?php

namespace Modules\Courriels\Console;

use Illuminate\Console\Command;
use Modules\Core\Models\AuditLog;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Support\Fournisseur;

/**
 * Met une adresse de côté tant que son serveur n'est pas connu, puis la rend au
 * propriétaire quand il l'est.
 */
class AttenteBoite extends Command
{
    protected $signature = 'donalde:boites:attente
        {adresse : Adresse à mettre en attente de configuration}
        {--lever= : Fin de l’attente : nom du serveur entrant, ou « google » / « microsoft » si l’adresse est chez eux}
        {--port=993 : Port du serveur entrant}';

    protected $description = 'Met une boîte mail en attente de son serveur (ni bouton, ni lecture, ni alerte), ou donne ce serveur';

    public function handle(): int
    {
        $adresse = mb_strtolower(trim((string) $this->argument('adresse')));
        if (filter_var($adresse, FILTER_VALIDATE_EMAIL) === false) {
            $this->error("{$adresse} : ce n’est pas une adresse e-mail.");

            return self::FAILURE;
        }

        $boite = BoiteMailConfig::query()->get()->first(fn (BoiteMailConfig $b): bool => Fournisseur::memeAdresse($b->identifiant, $adresse));
        $serveur = trim((string) $this->option('lever'));

        return $serveur === '' ? $this->mettre($adresse, $boite) : $this->lever($adresse, $boite, $serveur);
    }

    private function mettre(string $adresse, ?BoiteMailConfig $boite): int
    {
        if ($boite?->etat()->value === 'connectee') {
            $this->error("{$adresse} : elle est connectée et elle marche. Je n’y touche pas.");

            return self::FAILURE;
        }

        $boite ??= BoiteMailConfig::query()->create([
            'fournisseur' => Fournisseur::MOT_DE_PASSE, 'libelle' => $adresse, 'serveur' => Fournisseur::serveur(Fournisseur::MOT_DE_PASSE, $adresse),
            'port' => 993, 'identifiant' => $adresse, 'dossier' => 'INBOX', 'actif' => false,
        ]);
        $boite->mettreEnAttente();
        AuditLog::noter('courriels.boite_en_attente', $boite, ['identifiant' => $boite->identifiant]);
        $this->info("{$adresse} : configuration pas terminée. Je ne la lis pas, et le propriétaire n’a pas de bouton pour elle tant que le serveur n’est pas donné.");
        if (Fournisseur::memeAdresse((string) config('courriels.imap.identifiant'), $adresse)) {
            $this->warn('Cette adresse est aussi la boîte principale (COURRIELS_IMAP_ du fichier .env, ou Connexions › Mail dans la console) : retirez-la de là aussi, sinon elle reste lue.');
        }

        return self::SUCCESS;
    }

    private function lever(string $adresse, ?BoiteMailConfig $boite, string $serveur): int
    {
        $port = (int) $this->option('port');
        if ($boite === null || ! $boite->en_attente) {
            $this->error("{$adresse} : elle n’attend pas de serveur.");

            return self::FAILURE;
        }
        if (preg_match(BoiteMailConfig::NOM_DE_SERVEUR, $serveur) !== 1 || $port < 1 || $port > 65535) {
            $this->error('Le serveur est un nom comme mail.exemple.com, sans https ni barre oblique, et le port un nombre comme 993.');

            return self::FAILURE;
        }

        $boite->leverAttente($serveur, $port);
        AuditLog::noter('courriels.boite_attente_levee', $boite, ['identifiant' => $boite->identifiant]);
        $this->info("{$adresse} : serveur {$boite->serveur}:{$boite->port}. ".$boite->etatEnClair());

        return self::SUCCESS;
    }
}
