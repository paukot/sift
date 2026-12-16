<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser-side defence in depth (docs/09, section 2). Sift renders untrusted
 * text from job boards: React escapes it, and the content policy means that a
 * mistake there still cannot run a script or load anything from elsewhere.
 */
class AddSecurityHeaders
{
    /**
     * Inline styles stay allowed: React style attributes and the chart library
     * use them. Scripts must be files of this application.
     */
    private const CONTENT_POLICY = "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; "
        ."object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        header_remove('X-Powered-By');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        if ($this->canEnforceContentPolicy($request, $response)) {
            $response->headers->set('Content-Security-Policy', self::CONTENT_POLICY);
        }

        return $response;
    }

    /**
     * Not in local development, where Laravel Boost and the Vite dev server
     * inject scripts of their own, nor on the Horizon dashboard or a debug
     * error page, which are built from inline scripts.
     */
    private function canEnforceContentPolicy(Request $request, Response $response): bool
    {
        $horizon = trim(config()->string('horizon.path', 'horizon'), '/');

        return ! app()->isLocal()
            && ! $request->is($horizon, $horizon.'/*')
            && ! (config()->boolean('app.debug') && $response->getStatusCode() >= 500);
    }
}
