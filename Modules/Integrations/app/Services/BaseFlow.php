<?php

namespace Modules\Integrations\Services;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;
use Pdo\Mysql;
use PDOException;

/**
 * Lecture directe de la base d'une application Flow, réglée dans config
 * « integrations.bases ». Lecture seule à trois niveaux : les droits du compte
 * MySQL, la session ouverte en lecture seule, et le refus ici de toute requête
 * qui n'est pas un SELECT.
 */
class BaseFlow
{
    public function estConfiguree(string $application): bool
    {
        return $this->compte($application) > 0 && filled(config("integrations.bases.{$application}.connexion.database"));
    }

    /** Numéro du compte de l'application dont la société est lue. */
    public function compte(string $application): int
    {
        return (int) config("integrations.bases.{$application}.compte");
    }

    /**
     * @template T
     *
     * @param  Closure(Connection): T  $lecture
     * @return T
     */
    public function lire(string $application, Closure $lecture): mixed
    {
        try {
            return $lecture($this->connexion($application));
        } catch (PDOException $exception) {
            throw new LectureFlowImpossible($this->raison($exception), previous: $exception);
        }
    }

    /**
     * Droits du compte MySQL autres que la lecture. La liste doit être vide.
     *
     * @return list<string>
     */
    public function droitsEnTrop(string $application): array
    {
        return array_values(array_filter($this->droits($application), fn (string $droit): bool => ! in_array($droit, ['SELECT', 'USAGE'], true)));
    }

    /** Vrai si le compte MySQL peut lire toute la base, et pas seulement les colonnes utiles. */
    public function litToutLaBase(string $application): bool
    {
        return in_array('SELECT', $this->droits($application, ['user_privileges', 'schema_privileges']), true);
    }

    /**
     * @param  list<string>  $portees
     * @return list<string>
     */
    private function droits(string $application, array $portees = ['user_privileges', 'schema_privileges', 'table_privileges', 'column_privileges']): array
    {
        return $this->lire($application, function (Connection $base) use ($portees): array {
            if ($base->getDriverName() !== 'mysql') {
                return [];
            }
            $droits = [];
            foreach ($portees as $portee) {
                // Un compte ordinaire n'y voit que ses propres droits.
                $lignes = $base->table("information_schema.{$portee}")->selectRaw('distinct privilege_type as droit')->pluck('droit');
                array_push($droits, ...$lignes->map(fn (mixed $d): string => strtoupper((string) $d))->all());
            }

            return array_values(array_unique($droits));
        });
    }

    private function connexion(string $application): Connection
    {
        $nom = "flow_{$application}";
        if (array_key_exists($nom, DB::getConnections())) {
            return DB::connection($nom);
        }

        $reglages = (array) config("integrations.bases.{$application}.connexion");
        $certificat = $reglages['certificat'] ?? null;
        unset($reglages['certificat']);
        if ($reglages['driver'] === 'mysql') {
            $reglages += ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true];
            $reglages['options'] = array_filter([
                Mysql::ATTR_INIT_COMMAND => 'SET SESSION TRANSACTION READ ONLY',
                Mysql::ATTR_SSL_CA => $certificat,
                Mysql::ATTR_SSL_VERIFY_SERVER_CERT => filled($certificat),
            ]) + [PDO::ATTR_TIMEOUT => 10];
        }

        // Dans la configuration, pour que Laravel puisse rouvrir une connexion coupée.
        config(["database.connections.{$nom}" => $reglages]);
        /** @var Connection $connexion */
        $connexion = DB::connection($nom);
        $connexion->beforeExecuting(function (string $requete): void {
            if (preg_match('/^\s*select\b/i', $requete) !== 1) {
                throw new LectureFlowImpossible('cette liaison est en lecture seule');
            }
        });

        return $connexion;
    }

    private function raison(PDOException $exception): string
    {
        $code = (int) ($exception->errorInfo[1] ?? 0) ?: (int) $exception->getCode();

        return match (true) {
            in_array($code, [1045, 1698], true) => 'la base refuse ce nom d’utilisateur ou ce mot de passe',
            $code === 1044 => 'cet utilisateur n’a pas accès à cette base : vérifiez son nom et le droit SELECT',
            in_array($code, [1130, 1129], true) => 'la base n’accepte pas les connexions venant de ce serveur',
            in_array($code, [2002, 2003, 2005, 2006, 2013], true) => 'la base est injoignable à cette adresse',
            $code === 1049 => 'aucune base ne porte ce nom',
            in_array($code, [1142, 1143, 1370], true) => 'il manque un droit de lecture sur une table ou une colonne',
            in_array($code, [1054, 1146], true) => 'une table ou une colonne attendue n’existe pas dans cette base',
            default => "la base a répondu par une erreur ({$code})",
        };
    }
}
