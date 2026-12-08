<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Standard browser-hardening response headers for every web response.
 *
 * - Enforced: no framing (clickjacking), no MIME sniffing, strict referrer, locked-down device permissions, HSTS on HTTPS.
 * - Content-Security-Policy is sent in REPORT-ONLY mode first. The UI relies on inline scripts and Alpine, so an
 *   enforced policy could break screens; watch the browser console for violations, then tighten and enforce.
 * - A header a controller already set (for example the private attachment download's sandbox CSP) is never replaced.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            // Enforced part of the CSP: nobody may embed the application in a frame.
            'Content-Security-Policy' => "frame-ancestors 'none'",
            // Full policy, observe-only for now.
            'Content-Security-Policy-Report-Only' => implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'unsafe-inline' 'unsafe-eval'",
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: blob:",
                "font-src 'self' data:",
                "connect-src 'self'",
                "worker-src 'self'",
                "manifest-src 'self'",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'none'",
            ]),
        ];

        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        // Do not advertise the PHP version.
        $response->headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
