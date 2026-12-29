<?php

namespace Modules\Courriels\Tests\Feature;

use Illuminate\Support\Carbon;
use Modules\Courriels\Exceptions\AccesRefuse;
use Modules\Courriels\Exceptions\ServeurInjoignable;
use Modules\Courriels\Services\ClientImap;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ClientImapTest extends TestCase
{
    /** @var resource */
    private $serveur;

    /**
     * Client branché sur un serveur dont les réponses sont écrites d'avance.
     *
     * @param  array<string, mixed>  $config
     */
    private function client(string $reponses, array $config): ClientImap
    {
        [$cote, $this->serveur] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        fwrite($this->serveur, "* OK prêt\r\n".$reponses);
        stream_set_blocking($this->serveur, false);

        return new class($config + ['serveur' => 'mail.cabinet.test', 'port' => 993, 'identifiant' => 'a@cabinet.test', 'mot_de_passe' => null, 'dossier' => 'INBOX', 'delai' => 5], $cote) extends ClientImap
        {
            /**
             * @param  array<string, mixed>  $config
             * @param  resource  $cote
             */
            public function __construct(array $config, private $cote)
            {
                parent::__construct($config);
            }

            protected function connecter(string $serveur, int $port, int $delai)
            {
                return $this->cote;
            }
        };
    }

    public function test_la_verification_ouvre_la_boite_sans_rien_modifier(): void
    {
        $this->client("D1 OK\r\n* 3 EXISTS\r\nD2 OK\r\nD3 OK\r\n", ['mot_de_passe' => 'pa"ss'])->verifier();

        $this->assertSame("D1 LOGIN \"a@cabinet.test\" \"pa\\\"ss\"\r\nD2 EXAMINE \"INBOX\"\r\nD3 LOGOUT\r\n", stream_get_contents($this->serveur));
    }

    public function test_la_reprise_cherche_par_date_et_ne_telecharge_que_les_messages_choisis(): void
    {
        $brut = "Subject: Bonjour\r\n\r\nTexte";
        $taille = strlen($brut);
        $client = $this->client("D1 OK\r\nD2 OK\r\n* SEARCH 4 7 9\r\nD3 OK\r\n* 1 FETCH (UID 7 BODY[] {".$taille."}\r\n{$brut})\r\nD4 OK\r\nD5 OK\r\n", ['mot_de_passe' => 'x']);

        $vus = [];
        $messages = $client->reprendre(Carbon::parse('2026-12-01'), function (array $uids) use (&$vus): array {
            $vus = $uids;

            return [7];
        }, 30);

        $this->assertSame([4, 7, 9], $vus);
        $this->assertSame([['uid' => 7, 'brut' => $brut]], $messages);
        $envoye = (string) stream_get_contents($this->serveur);
        $this->assertStringContainsString('SINCE 01-Dec-2026', $envoye);
        // Lecture seule : la vraie boîte ne change pas.
        $this->assertStringContainsString('EXAMINE', $envoye);
        $this->assertStringNotContainsString('STORE', $envoye);
    }

    public function test_un_jeton_refuse_est_compris_tout_de_suite(): void
    {
        $client = $this->client("+ eyJzdGF0dXMiOiI0MDAifQ==\r\nD1 NO [AUTHENTICATIONFAILED] Invalid credentials\r\nD2 OK\r\n", ['jeton' => fn (): string => 'acces']);

        try {
            $client->verifier();
            $this->fail('Le refus aurait dû remonter.');
        } catch (AccesRefuse) {
            $envoye = (string) stream_get_contents($this->serveur);
            $this->assertStringContainsString('D1 AUTHENTICATE XOAUTH2 '.base64_encode("user=a@cabinet.test\x01auth=Bearer acces\x01\x01")."\r\n\r\n", $envoye);
        }
    }

    /**
     * @param  class-string<RuntimeException>  $attendue
     */
    #[DataProvider('refus')]
    public function test_chaque_refus_a_sa_cause(string $reponses, string $attendue, string $texte): void
    {
        try {
            $this->client($reponses, ['mot_de_passe' => 'x'])->verifier();
            $this->fail('Une erreur était attendue.');
        } catch (RuntimeException $exception) {
            $this->assertSame($attendue, $exception::class);
            $this->assertStringContainsString($texte, $exception->getMessage());
        }
    }

    /**
     * @return array<string, array{string, class-string<RuntimeException>, string}>
     */
    public static function refus(): array
    {
        return [
            'mot de passe faux' => ["D1 NO [AUTHENTICATIONFAILED] Authentication failed.\r\nD2 OK\r\n", AccesRefuse::class, 'mot de passe refusé'],
            'mot de passe d’application attendu' => ["D1 NO [ALERT] Application-specific password required\r\nD2 OK\r\n", AccesRefuse::class, 'mot de passe d’application'],
            'serveur occupé' => ["D1 NO [UNAVAILABLE] Temporary authentication failure.\r\nD2 OK\r\n", RuntimeException::class, 'momentanément occupé'],
            'IMAP coupé chez Outlook' => ["D1 OK\r\nD2 BAD User is authenticated but not connected.\r\nD3 OK\r\n", RuntimeException::class, 'autorisez IMAP'],
        ];
    }

    public function test_un_serveur_introuvable_ou_ferme_ne_passe_pas_pour_un_mauvais_mot_de_passe(): void
    {
        $prise = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($prise, false), ':'), 1);
        fclose($prise);

        $this->expectException(ServeurInjoignable::class);
        $this->expectExceptionMessage('refuse la connexion');
        (new ClientImap(['serveur' => '127.0.0.1', 'port' => $port, 'identifiant' => 'a', 'mot_de_passe' => 'x', 'dossier' => null, 'delai' => 5]))->verifier();
    }
}
