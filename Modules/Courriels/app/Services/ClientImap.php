<?php

namespace Modules\Courriels\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Modules\Courriels\Contracts\BoiteAvecEnvoyes;
use Modules\Courriels\Contracts\BoiteMail;
use RuntimeException;

/**
 * Client IMAP minimal, en TLS implicite (port 993), sans extension PHP :
 * LOGIN, SELECT, UID SEARCH, UID FETCH BODY.PEEK[] (le message reste non lu),
 * LOGOUT. Aucune commande d'écriture (STORE, COPY, EXPUNGE…) n'est émise.
 */
class ClientImap implements BoiteAvecEnvoyes, BoiteMail
{
    private const OCTETS_PAR_PASSAGE = 30_000_000;

    /** @var resource|null */
    private $flux = null;

    private int $compteur = 0;

    /**
     * @param  array{serveur: ?string, port: int|string|null, identifiant: ?string, mot_de_passe: ?string, dossier: ?string, delai: int}  $config
     */
    public function __construct(private array $config, private int $tailleMax = 15_000_000) {}

    public function estConfiguree(): bool
    {
        return filled($this->config['serveur'])
            && filled($this->config['identifiant'])
            && (filled($this->config['mot_de_passe'] ?? null) || filled($this->config['oauth_refresh_token'] ?? null));
    }

    public function dossier(): string
    {
        return (string) ($this->config['dossier'] ?: 'INBOX');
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
                $reponse = $this->commande("UID FETCH {$uid} (BODY.PEEK[HEADER.FIELDS (DATE TO CC SUBJECT IN-REPLY-TO REFERENCES)])");
                if (isset($reponse['litteraux'][0])) {
                    $messages[] = ['uid' => $uid, 'entetes' => $reponse['litteraux'][0]];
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
        $refresh = (string) ($this->config['oauth_refresh_token'] ?? '');
        if ($refresh !== '') {
            $reponse = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
                'client_id' => config('agenda.google.client_id'),
                'client_secret' => config('agenda.google.client_secret'),
                'refresh_token' => $refresh,
                'grant_type' => 'refresh_token',
            ]);

            $jeton = (string) ($reponse->json('access_token') ?? '');
            if ($reponse->failed() || $jeton === '') {
                throw new RuntimeException('Impossible d’actualiser le jeton OAuth Google Mail.');
            }

            $xoauth2 = base64_encode("user={$this->config['identifiant']}\x01auth=Bearer {$jeton}\x01\x01");
            $this->commande("AUTHENTICATE XOAUTH2 {$xoauth2}");

            return;
        }

        $this->commande('LOGIN '.$this->chaine((string) $this->config['identifiant']).' '.$this->chaine((string) $this->config['mot_de_passe']));
    }

    private function ouvrir(): void
    {
        $contexte = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
        $adresse = 'ssl://'.$this->config['serveur'].':'.((int) ($this->config['port'] ?: 993));
        $delai = max(5, (int) $this->config['delai']);

        $flux = @stream_socket_client($adresse, $code, $message, $delai, STREAM_CLIENT_CONNECT, $contexte);
        if ($flux === false) {
            throw new RuntimeException("Connexion IMAP impossible ({$code}) : {$message}");
        }

        stream_set_timeout($flux, $delai);
        $this->flux = $flux;

        $accueil = $this->lireLigne();
        if (! str_starts_with($accueil, '* OK') && ! str_starts_with($accueil, '* PREAUTH')) {
            throw new RuntimeException('Serveur IMAP inattendu.');
        }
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

            if (str_starts_with($ligne, $etiquette.' ')) {
                $statut = strtoupper(substr($ligne, strlen($etiquette) + 1, 2));
                if ($statut !== 'OK') {
                    $verbe = strtok($commande, ' ');
                    throw new RuntimeException("Le serveur IMAP a refusé la commande {$verbe}.");
                }

                return ['lignes' => $lignes, 'litteraux' => $litteraux];
            }

            $lignes[] = $ligne;
        }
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
