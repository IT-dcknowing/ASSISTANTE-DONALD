<?php

namespace Modules\Assistant\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\ChunkedBodyStream;
use GuzzleHttp\Psr7\StreamDecoratorTrait;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Lecture d'une réponse de l'API au fur et à mesure qu'elle s'écrit. L'API
 * donne signe de vie en permanence : un long silence est une connexion perdue,
 * signalée au lieu d'être attendue sans fin.
 */
class TransportContinu implements ClientInterface
{
    private const SILENCE_MAX = 120;

    public function __construct(private Client $client = new Client) {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $reponse = $this->client->send($request, [
            'stream' => true,
            'http_errors' => false,
            'allow_redirects' => false,
            'connect_timeout' => 30,
            'read_timeout' => self::SILENCE_MAX,
        ]);

        return $reponse->withBody(new class($reponse->getBody()) implements StreamInterface
        {
            use StreamDecoratorTrait;

            private StreamInterface $stream;

            public function read(int $length): string
            {
                $lu = $this->stream->read($length);
                if ($lu === '' && ($this->stream->getMetadata('timed_out') ?? false)) {
                    throw new RuntimeException('Aucun signe de l’API depuis trop longtemps.');
                }

                return $lu;
            }

            /**
             * Guzzle rend déjà les morceaux dès leur arrivée : inutile que le SDK relise octet par octet.
             */
            public function getMetadata(?string $key = null): mixed
            {
                return $key === 'wrapper_type' && is_a($this->stream, ChunkedBodyStream::class) ? null : $this->stream->getMetadata($key);
            }
        });
    }
}
