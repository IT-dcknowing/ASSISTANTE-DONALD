<?php

namespace Modules\Courriels\Services;

use Closure;
use Illuminate\Support\Carbon;
use Modules\Courriels\Contracts\BoiteAvecEnvoyes;
use Modules\Courriels\Contracts\BoiteAvecHistorique;
use Modules\Courriels\Contracts\BoiteMail;
use Modules\Courriels\Exceptions\AccesRefuse;
use Modules\Courriels\Exceptions\ServeurInjoignable;
use RuntimeException;

/**
 * Client IMAP minimal, en TLS implicite (port 993), sans extension PHP :
 * LOGIN ou XOAUTH2, EXAMINE, UID SEARCH, UID FETCH BODY.PEEK[] (le message reste
 * non lu), LOGOUT. Aucune commande d'écriture (STORE, COPY, EXPUNGE…) n'est émise.
 */
class ClientImap implements BoiteAvecEnvoyes, BoiteAvecHistorique, BoiteMail
{
    private const OCTETS_PAR_PASSAGE = 30_000_000;

    /** @var resource|null */
    private $flux = null;

    private int $compteur = 0;

    /**
     * @param  array{serveur: ?string, port: int|string|null, identifiant: ?string, mot_de_passe: ?string, jeton?: (Closure(): string)|null, dossier: ?string, delai: int}  $config
     */
    public function __construct(private array $config, private int $tailleMax = 15_000_000) {}

    public function estConfiguree(): bool
    {
        return filled($this->config['serveur'])
            && filled($this->config['identifiant'])
            && (filled($this->config['mot_de_passe'] ?? null) || ($this->config['jeton'] ?? null) !== null);
    }

    public function dossier(): string
    {
        return (string) ($this->config['dossier'] ?: 'INBOX');
    }

    /**
     * Vérifie que la boîte s'ouvre vraiment : connexion, identification et accès au dossier.
     */
    public function verifier(): void
    {
        if (! $this->estConfiguree()) {
            throw new RuntimeException('Boîte mail non configurée.');
        }

        $this->ouvrir();

        try {
            $this->authentifier();
            $this->commande('EXAMINE '.$this->chaine($this->dossier()));
        } finally {
            $this->fermer();
        }
    }

    /**
     * Liste tous les dossiers IMAP disponibles en ligne sur le serveur (INBOX, Sent, Trash…).
     *
     * @return list<string>
     */
    public function listerDossiers(): array
    {
        if (! $this->estConfiguree()) {
            throw new RuntimeException('Boîte mail non configurée.');
        }

        $this->ouvrir();

        try {
            $this->authentifier();
            $resultat = $this->commande('LIST "" "*"');
            $dossiers = [];

            foreach ($resultat['lignes'] as $ligne) {
                if (preg_match('/^\*\s+LIST\s+\([^)]*\)\s+(?:"[^"]*"|NIL)\s+(?:"([^"]+)"|(\S+))/i', $ligne, $m)) {
                    $nom = $m[1] !== '' ? $m[1] : ($m[2] ?? '');
                    if ($nom !== '') {
                        $dossiers[] = $nom;
                    }
                }
            }

            $dossiers = array_values(array_unique($dossiers));
            usort($dossiers, function (string $a, string $b): int {
                if (strcasecmp($a, 'INBOX') === 0) {
                    return -1;
                }
                if (strcasecmp($b, 'INBOX') === 0) {
                    return 1;
                }

                return strcasecmp($a, $b);
            });

            return $dossiers;
        } finally {
            $this->fermer();
        }
    }

    public function relever(?int $dernierUid, Carbon $depuis, int $maximum): array
    {
        if (! $this->estConfiguree()) {
            throw new RuntimeException('Boîte mail non configurée.');
        }

        $this->ouvrir();

        try {
            $this->authentifier();
            $this->commande('EXAMINE '.$this->chaine($this->dossier()));

            $critere = $dernierUid !== null ? 'UID '.($dernierUid + 1).':*' : 'SINCE '.$depuis->format('d-M-Y');
            $uids = $this->rechercher($critere);

            if ($dernierUid !== null) {
                $uids = array_values(array_filter($uids, fn (int $uid): bool => $uid > $dernierUid));
                $uids = array_slice($uids, 0, $maximum);
            } else {
                $uids = array_slice($uids, -$maximum);
            }

            $messages = [];
            $octets = 0;
            foreach ($uids as $uid) {
                $brut = $this->recuperer($uid);
                if ($brut !== null) {
                    $messages[] = ['uid' => $uid, 'brut' => $brut];
                    $octets += strlen($brut);
                }
                // Les suivants viendront au prochain passage : la mémoire reste bornée.
                if ($octets >= self::OCTETS_PAR_PASSAGE) {
                    break;
                }
            }

            return $messages;
        } finally {
            $this->fermer();
        }
    }

    public function releverEnvoyes(?int $dernierUid, Carbon $depuis, int $maximum): ?array
    {
        if (! $this->estConfiguree()) {
            throw new RuntimeException('Boîte mail non configurée.');
        }

        $this->ouvrir();

        try {
            $this->authentifier();
            $dossier = $this->dossierEnvoyes();
            if ($dossier === null) {
                return null;
            }

            $this->commande('EXAMINE '.$this->chaine($dossier));
            $uids = $this->rechercher($dernierUid !== null ? 'UID '.($dernierUid + 1).':*' : 'SINCE '.$depuis->format('d-M-Y'));
            $uids = $dernierUid !== null
                ? array_slice(array_values(array_filter($uids, fn (int $uid): bool => $uid > $dernierUid)), 0, $maximum)
                : array_slice($uids, -$maximum);

            $messages = [];
            foreach ($uids as $uid) {
                if (($entetes = $this->recupererEntetes($uid)) !== null) {
                    $messages[] = ['uid' => $uid, 'entetes' => $entetes];
                }
            }

            return $messages;
        } finally {
            $this->fermer();
        }
    }

    public function reprendre(Carbon $depuis, Closure $choisir, int $secondes, bool $envoyes = false): ?array
    {
        if (! $this->estConfiguree()) {
            throw new RuntimeException('Boîte mail non configurée.');
        }

        $fin = microtime(true) + $secondes;
        $this->ouvrir();

        try {
            $this->authentifier();
            $dossier = $envoyes ? $this->dossierEnvoyes() : $this->dossier();
            if ($dossier === null) {
                return null;
            }
            $this->commande('EXAMINE '.$this->chaine($dossier));

            $messages = [];
            $octets = 0;
            foreach ($choisir($this->rechercher('SINCE '.$depuis->format('d-M-Y'))) as $uid) {
                try {
                    $brut = $envoyes ? $this->recupererEntetes($uid) : $this->recuperer($uid);
                } catch (RuntimeException $exception) {
                    // Ce qui est déjà lu compte ; le message qui bloque sera retenté en premier.
                    return $messages !== [] ? $messages : throw $exception;
                }
                $messages[] = ['uid' => $uid, 'brut' => $brut];
                $octets += strlen((string) $brut);
                if ($octets >= self::OCTETS_PAR_PASSAGE || microtime(true) >= $fin) {
                    break;
                }
            }

            return $messages;
        } finally {
            $this->fermer();
        }
    }

    /**
     * Dossier des messages envoyés : attribut \Sent (RFC 6154) s'il est annoncé, sinon nom usuel.
     */
    private function dossierEnvoyes(): ?string
    {
        $parNom = null;
        foreach ($this->commande('LIST "" "*"')['lignes'] as $ligne) {
            if (! preg_match('/^\*\s+LIST\s+\(([^)]*)\)\s+(?:"[^"]*"|NIL)\s+(?:"((?:[^"\\\\]|\\\\.)+)"|(\S+))/i', $ligne, $m)) {
                continue;
            }
            $nom = ($m[2] ?? '') !== '' ? stripslashes($m[2]) : ($m[3] ?? '');
            if ($nom === '' || stripos($m[1], '\\Noselect') !== false) {
                continue;
            }
            if (preg_match('/\\\\Sent\b/i', $m[1])) {
                return $nom;
            }
            if ($parNom === null && preg_match('#(^|[./])(sent|sent items|sent messages|envoy(&AOk-|e)s|(&AMk-|e)l(&AOk-|e)ments envoy(&AOk-|e)s|messages envoy(&AOk-|e)s)$#i', $nom)) {
                $parNom = $nom;
            }
        }

        return $parNom;
    }

    private function authentifier(): void
    {
        $jeton = $this->config['jeton'] ?? null;
        if ($jeton instanceof Closure) {
            $this->commande('AUTHENTICATE XOAUTH2 '.base64_encode("user={$this->config['identifiant']}\x01auth=Bearer {$jeton()}\x01\x01"));

            return;
        }

        $this->commande('LOGIN '.$this->chaine((string) $this->config['identifiant']).' '.$this->chaine((string) $this->config['mot_de_passe']));
    }

    private function ouvrir(): void
    {
        $delai = max(5, (int) $this->config['delai']);
        $this->flux = $this->connecter((string) $this->config['serveur'], (int) ($this->config['port'] ?: 993), $delai);
        stream_set_timeout($this->flux, $delai);

        $accueil = $this->lireLigne();
        if (! str_starts_with($accueil, '* OK') && ! str_starts_with($accueil, '* PREAUTH')) {
            throw new ServeurInjoignable("{$this->config['serveur']} répond, mais ce n’est pas un serveur de messagerie IMAP.");
        }
    }

    /**
     * @return resource
     */
    protected function connecter(string $serveur, int $port, int $delai)
    {
        $contexte = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);

        // Le détail d'un certificat refusé n'est donné que dans les avertissements de PHP.
        $avertissements = '';
        set_error_handler(function (int $niveau, string $message) use (&$avertissements): bool {
            $avertissements .= $message.' ';

            return true;
        });
        try {
            $flux = stream_socket_client("ssl://{$serveur}:{$port}", $code, $message, $delai, STREAM_CLIENT_CONNECT, $contexte);
        } finally {
            restore_error_handler();
        }

        if ($flux === false) {
            $detail = mb_strtolower($avertissements.$message);
            throw new ServeurInjoignable(match (true) {
                str_contains($detail, 'did not match') => "{$serveur} répond, mais son certificat est au nom d’un autre serveur.",
                str_contains($detail, 'certificate') => "{$serveur} répond, mais son certificat de sécurité n’est pas valable.",
                str_contains($detail, 'getaddrinfo') || str_contains($detail, 'name or service') => "Le serveur {$serveur} n’existe pas.",
                str_contains($detail, 'timed out') => "{$serveur} ne répond pas sur le port {$port}.",
                str_contains($detail, 'refused') => "{$serveur} refuse la connexion sur le port {$port}.",
                default => "Connexion impossible à {$serveur} sur le port {$port}.",
            });
        }

        return $flux;
    }

    private function fermer(): void
    {
        if (! is_resource($this->flux)) {
            return;
        }

        try {
            $this->commande('LOGOUT');
        } catch (RuntimeException) {
            // La session se termine de toute façon.
        }

        fclose($this->flux);
        $this->flux = null;
    }

    /**
     * @return list<int>
     */
    private function rechercher(string $critere): array
    {
        $uids = [];
        foreach ($this->commande('UID SEARCH '.$critere)['lignes'] as $ligne) {
            if (preg_match('/^\* SEARCH(.*)$/i', $ligne, $m)) {
                foreach (preg_split('/\s+/', trim($m[1])) ?: [] as $uid) {
                    if (ctype_digit($uid)) {
                        $uids[] = (int) $uid;
                    }
                }
            }
        }
        sort($uids);

        return array_values(array_unique($uids));
    }

    private function recupererEntetes(int $uid): ?string
    {
        return $this->commande("UID FETCH {$uid} (BODY.PEEK[HEADER.FIELDS (DATE TO CC SUBJECT IN-REPLY-TO REFERENCES)])")['litteraux'][0] ?? null;
    }

    private function recuperer(int $uid): ?string
    {
        $reponse = $this->commande("UID FETCH {$uid} (BODY.PEEK[]<0.{$this->tailleMax}>)");

        return $reponse['litteraux'][0] ?? null;
    }

    /**
     * Envoie une commande et lit la réponse jusqu'à la ligne étiquetée.
     *
     * @return array{lignes: list<string>, litteraux: list<string>}
     */
    private function commande(string $commande): array
    {
        $etiquette = 'D'.(++$this->compteur);
        $this->ecrire("{$etiquette} {$commande}\r\n");

        $lignes = [];
        $litteraux = [];

        while (true) {
            $ligne = $this->lireLigne();

            while (preg_match('/\{(\d+)\}$/', $ligne, $m)) {
                $litteraux[] = $this->lireOctets((int) $m[1]);
                $ligne .= ' '.$this->lireLigne();
            }

            // Autorisation refusée : le serveur explique pourquoi et attend une ligne vide avant de conclure.
            if (str_starts_with($ligne, '+') && str_starts_with($commande, 'AUTHENTICATE ')) {
                $this->envoyer("\r\n");

                continue;
            }

            if (str_starts_with($ligne, $etiquette.' ')) {
                if (strtoupper(substr($ligne, strlen($etiquette) + 1, 2)) !== 'OK') {
                    throw $this->refus((string) strtok($commande, ' '), $ligne);
                }

                return ['lignes' => $lignes, 'litteraux' => $litteraux];
            }

            $lignes[] = $ligne;
        }
    }

    /**
     * Dit si le serveur refuse l'accès, ou s'il a seulement un problème passager.
     */
    private function refus(string $verbe, string $ligne): RuntimeException
    {
        if (stripos($ligne, 'authenticated but not connected') !== false) {
            return new RuntimeException('Le compte est accepté, mais la lecture par IMAP est coupée dans la boîte. Dans Outlook.com : Paramètres, Courrier, Transfert et IMAP, puis autorisez IMAP.');
        }

        $passager = preg_match('/\[(UNAVAILABLE|INUSE|LIMIT|SERVERBUG|CONTACTADMIN)\]|too many|temporar|try again/i', $ligne) === 1;
        if ($verbe === 'LOGIN' && stripos($ligne, 'application-specific password') !== false) {
            return new AccesRefuse('Google demande un mot de passe d’application, pas le mot de passe habituel du compte.');
        }
        if (in_array($verbe, ['LOGIN', 'AUTHENTICATE'], true) && ! $passager) {
            return new AccesRefuse($verbe === 'LOGIN' ? 'Adresse ou mot de passe refusé par le serveur.' : 'Le serveur a refusé l’autorisation de ce compte.');
        }

        return new RuntimeException($passager ? 'Le serveur de messagerie est momentanément occupé.' : "Le serveur IMAP a refusé la commande {$verbe}.");
    }

    /**
     * Chaîne IMAP : entre guillemets si possible, sinon littéral synchronisé.
     */
    private function chaine(string $valeur): string
    {
        if (preg_match('/^[\x20-\x7E]*$/', $valeur)) {
            return '"'.addcslashes($valeur, '"\\').'"';
        }

        return '{'.strlen($valeur)."}\r\n".$valeur;
    }

    private function ecrire(string $donnees): void
    {
        // Les littéraux synchronisés attendent l'invitation « + » du serveur avant leur contenu.
        $morceaux = preg_split('/(\{\d+\}\r\n)/', $donnees, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$donnees];
        $tampon = '';

        foreach ($morceaux as $morceau) {
            $tampon .= $morceau;
            if (preg_match('/^\{\d+\}\r\n$/', $morceau)) {
                $this->envoyer($tampon);
                $tampon = '';
                if (! str_starts_with($this->lireLigne(), '+')) {
                    throw new RuntimeException('Le serveur IMAP a refusé un littéral.');
                }
            }
        }

        $this->envoyer($tampon);
    }

    private function envoyer(string $donnees): void
    {
        if ($donnees !== '' && fwrite($this->flux, $donnees) === false) {
            throw new RuntimeException('Écriture IMAP impossible.');
        }
    }

    private function lireLigne(): string
    {
        $ligne = fgets($this->flux);
        if ($ligne === false) {
            $etat = stream_get_meta_data($this->flux);
            throw new RuntimeException($etat['timed_out'] ? 'Délai IMAP dépassé.' : 'Connexion IMAP interrompue.');
        }

        return rtrim($ligne, "\r\n");
    }

    private function lireOctets(int $taille): string
    {
        $donnees = '';
        while (strlen($donnees) < $taille) {
            $morceau = fread($this->flux, min(8192, $taille - strlen($donnees)));
            if ($morceau === false || $morceau === '') {
                throw new RuntimeException('Lecture IMAP interrompue.');
            }
            $donnees .= $morceau;
        }

        return $donnees;
    }
}
