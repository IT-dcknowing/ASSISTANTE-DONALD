<?php

namespace Modules\Agenda\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Comptes Google Agenda reliés : le principal, et un second facultatif.
 */
class ComptesGoogle
{
    public const API = 'https://www.googleapis.com/calendar/v3';

    /**
     * @param  array{client_id: ?string, client_secret: ?string, refresh_token: ?string, refresh_token_2?: ?string}  $config
     */
    public function __construct(private array $config) {}

    /**
     * @return list<int>
     */
    public function relies(): array
    {
        if (blank($this->config['client_id']) || blank($this->config['client_secret'])) {
            return [];
        }

        return array_values(array_filter([1, 2], fn (int $compte): bool => filled($this->rafraichissement($compte))));
    }

    public function jeton(int $compte): string
    {
        $rafraichissement = $this->rafraichissement($compte);

        return Cache::remember($this->cle($compte), now()->addMinutes(50), function () use ($rafraichissement, $compte): string {
            $reponse = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
                'client_id' => $this->config['client_id'],
                'client_secret' => $this->config['client_secret'],
                'refresh_token' => $rafraichissement,
                'grant_type' => 'refresh_token',
            ]);
            // Autorisation expirée ou retirée : la page Connexions le dit et propose de reconnecter.
            app(PlacesAgenda::class)->noterRefus($compte, $reponse->json('error') === 'invalid_grant');
            $jeton = $reponse->throw()->json('access_token');

            if (! is_string($jeton)) {
                throw new RuntimeException('Google n\'a pas renvoyé de jeton d\'accès.');
            }

            return $jeton;
        });
    }

    public function oublier(int $compte): void
    {
        Cache::forget($this->cle($compte));
    }

    /**
     * La clé suit le jeton : un compte reconnecté n'utilise pas l'accès du précédent.
     */
    private function cle(int $compte): string
    {
        return 'agenda.google.jeton.'.sha1((string) $this->rafraichissement($compte));
    }

    private function rafraichissement(int $compte): ?string
    {
        return $compte === 2 ? ($this->config['refresh_token_2'] ?? null) : $this->config['refresh_token'];
    }
}
