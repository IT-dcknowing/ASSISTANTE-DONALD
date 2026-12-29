<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité HTTP : CSP avec nonce, anti-clickjacking, HSTS,
 * pages personnelles jamais mises en cache par le navigateur ou un proxy.
 */
class EnTetesSecurite
{
    /** Marque une réponse qui montre une page web fabriquée ou reçue : elle est coupée de l'application. */
    public const PAGE_ISOLEE = 'page_isolee';

    /**
     * Origine à part (ni session, ni stockage), aucun programme, aucun appel réseau,
     * aucun formulaire ; encadrable seulement par l'application elle-même.
     */
    private const POLITIQUE_ISOLEE = "sandbox allow-popups allow-popups-to-escape-sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:; font-src data:; media-src data:; form-action 'none'; base-uri 'none'; frame-ancestors 'self'";

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::cspNonce() ?? Vite::useCspNonce();

        $response = $next($request);

        $en = $response->headers;
        $en->remove('X-Powered-By');
        $en->set('X-Content-Type-Options', 'nosniff');
        $isolee = $request->attributes->getBoolean(self::PAGE_ISOLEE);
        $en->set('X-Frame-Options', $isolee ? 'SAMEORIGIN' : 'DENY');
        $en->set('Referrer-Policy', $isolee ? 'no-referrer' : 'strict-origin-when-cross-origin');
        $en->set('Cross-Origin-Opener-Policy', 'same-origin');
        $en->set('Permissions-Policy', 'camera=(), geolocation=(), payment=(), usb=(), microphone=(self)');
        $en->set('Content-Security-Policy', $isolee ? self::POLITIQUE_ISOLEE : $this->politique($nonce, $request));

        if ($request->isSecure()) {
            $en->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if ($request->user() !== null && ! $en->has('Content-Disposition') && str_contains((string) $en->get('Content-Type'), 'text/html')) {
            $en->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    /**
     * 'unsafe-eval' reste nécessaire tant qu'Alpine n'est pas passé en build CSP
     * (voir docs/SECURITE.md, chantier « Alpine CSP »).
     */
    private function politique(string $nonce, Request $request): string
    {
        $developpement = Vite::isRunningHot() ? ' '.$this->serveurVite() : '';

        $directives = [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}' 'unsafe-eval'{$developpement}",
            "style-src 'self' 'unsafe-inline'{$developpement}",
            "img-src 'self' data: blob:",
            "font-src 'self' data:{$developpement}",
            "connect-src 'self'".($developpement ? $developpement.' '.str_replace('http', 'ws', $this->serveurVite()) : ''),
            "media-src 'self' blob:",
            "worker-src 'self'",
            "manifest-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ];

        if ($request->isSecure()) {
            $directives[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $directives);
    }

    private function serveurVite(): string
    {
        return trim((string) @file_get_contents(Vite::hotFile()));
    }
}
