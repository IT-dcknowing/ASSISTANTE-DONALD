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

    /** Valeur de cette marque pour une page web qui a ses propres programmes. */
    public const AVEC_PROGRAMMES = 'programmes';

    /** Page venue d'un message suspect : ni programmes, ni liens, ni formulaires. */
    public const SANS_LIENS = 'sans-liens';

    /**
     * Bibliothèques et polices publiques des pages web : personne n'y lit ce qu'une page
     * leur demanderait. Aucune autre adresse n'est joignable depuis une page isolée.
     */
    private const BIBLIOTHEQUES = 'https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://unpkg.com https://cdn.tailwindcss.com https://code.jquery.com https://cdn.plot.ly';

    private const POLICES = 'https://fonts.googleapis.com https://fonts.gstatic.com';

    /**
     * Origine à part (ni session, ni stockage), aucun appel réseau, aucun
     * formulaire ; encadrable seulement par l'application elle-même.
     */
    private const POLITIQUE_ISOLEE = "default-src 'none'; style-src 'unsafe-inline' ".self::BIBLIOTHEQUES.' '.self::POLICES.'; font-src data: '.self::BIBLIOTHEQUES.' '.self::POLICES."; img-src data: blob:; media-src data: blob:; form-action 'none'; base-uri 'none'; frame-ancestors 'self'";

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::cspNonce() ?? Vite::useCspNonce();

        $response = $next($request);

        $en = $response->headers;
        $en->remove('X-Powered-By');
        $en->set('X-Content-Type-Options', 'nosniff');
        $isolee = $request->attributes->get(self::PAGE_ISOLEE, false);
        $en->set('X-Frame-Options', $isolee ? 'SAMEORIGIN' : 'DENY');
        $en->set('Referrer-Policy', $isolee ? 'no-referrer' : 'strict-origin-when-cross-origin');
        $en->set('Cross-Origin-Opener-Policy', 'same-origin');
        $en->set('Permissions-Policy', 'camera=(), geolocation=(), payment=(), usb=(), microphone=(self)');
        $en->set('Content-Security-Policy', $isolee === self::SANS_LIENS ? 'sandbox; '.self::POLITIQUE_ISOLEE : ($isolee ? $this->politiqueIsolee($isolee === self::AVEC_PROGRAMMES && $request->headers->get('Sec-Fetch-Dest', 'iframe') === 'iframe') : $this->politique($nonce, $request)));

        if ($isolee) {
            $en->set('X-DNS-Prefetch-Control', 'off');
        }

        if ($request->isSecure()) {
            $en->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if ($request->user() !== null && ! $en->has('Content-Disposition') && str_contains((string) $en->get('Content-Type'), 'text/html')) {
            $en->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    /**
     * Une page reçue peut imiter un écran de connexion. Avec ses programmes, elle
     * n'ouvre donc aucune fenêtre, et le cadre qui la montre (« default-src 'self' »
     * de l'application) lui interdit d'aller à une autre adresse : ce qui y serait
     * tapé ne peut pas sortir. Ouverte hors de ce cadre, elle perd ses programmes.
     */
    private function politiqueIsolee(bool $programmes): string
    {
        return $programmes
            ? "sandbox allow-scripts; script-src 'unsafe-inline' 'unsafe-eval' data: blob: ".self::BIBLIOTHEQUES."; connect-src 'none'; worker-src 'none'; webrtc 'block'; ".self::POLITIQUE_ISOLEE
            : 'sandbox allow-popups allow-popups-to-escape-sandbox; '.self::POLITIQUE_ISOLEE;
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
