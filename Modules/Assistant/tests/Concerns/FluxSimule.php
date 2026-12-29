<?php

namespace Modules\Assistant\Tests\Concerns;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Rend une réponse simulée comme l'API la rendrait : au fil de l'eau quand la
 * demande le veut, d'un bloc sinon.
 */
final class FluxSimule
{
    public static function pour(RequestInterface $demande, ResponseInterface $reponse): ResponseInterface
    {
        $corps = json_decode((string) $demande->getBody(), true);
        $message = json_decode((string) $reponse->getBody(), true);
        $reponse->getBody()->rewind();
        if (! ($corps['stream'] ?? false) || $reponse->getStatusCode() !== 200 || ! str_contains($reponse->getHeaderLine('Content-Type'), 'json')) {
            return $reponse;
        }

        return new Response(200, ['Content-Type' => 'text/event-stream'], self::flux($message));
    }

    /**
     * @param  array<string, mixed>  $message
     */
    public static function flux(array $message): string
    {
        $evenements = [
            ['type' => 'message_start', 'message' => ['content' => [], 'stop_reason' => null, 'container' => null] + $message],
            ['type' => 'ping'],
        ];
        foreach ($message['content'] as $rang => $bloc) {
            $deltas = match ($bloc['type']) {
                'text' => array_map(fn (string $t): array => ['type' => 'text_delta', 'text' => $t], mb_str_split($bloc['text'], 9)),
                'thinking' => [
                    ...array_map(fn (string $t): array => ['type' => 'thinking_delta', 'thinking' => $t], ['', ...mb_str_split($bloc['thinking'], 7)]),
                    ['type' => 'signature_delta', 'signature' => $bloc['signature']],
                ],
                'tool_use', 'server_tool_use' => array_map(fn (string $t): array => ['type' => 'input_json_delta', 'partial_json' => $t], $bloc['input'] === [] ? [''] : str_split((string) json_encode($bloc['input']), 5)),
                default => [],
            };
            $debut = match ($bloc['type']) {
                'text' => ['text' => ''] + $bloc,
                'thinking' => ['thinking' => '', 'signature' => ''] + $bloc,
                'tool_use', 'server_tool_use' => ['input' => (object) []] + $bloc,
                default => $bloc,
            };
            $evenements = [
                ...$evenements,
                ['type' => 'content_block_start', 'index' => $rang, 'content_block' => $debut],
                ...array_map(fn (array $delta): array => ['type' => 'content_block_delta', 'index' => $rang, 'delta' => $delta], $deltas),
                ['type' => 'content_block_stop', 'index' => $rang],
            ];
        }
        $evenements[] = ['type' => 'message_delta', 'delta' => ['stop_reason' => $message['stop_reason'], 'stop_sequence' => null, 'container' => $message['container'] ?? null], 'usage' => $message['usage']];
        $evenements[] = ['type' => 'message_stop'];

        return implode('', array_map(fn (array $e): string => "event: {$e['type']}\ndata: ".json_encode($e, JSON_UNESCAPED_UNICODE)."\n\n", $evenements));
    }
}
