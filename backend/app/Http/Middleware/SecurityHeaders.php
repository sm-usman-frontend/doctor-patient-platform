<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Har jawab par bunyadi security headers.
 *
 * CSP pehle report-only rakhi gayi hai taake launch par asal domain,
 * tasveer/video storage aur fonts dekh kar policy sakht ki ja sakay aur
 * site achanak toote nahi. Jab report saaf hon to .env mein
 * CSP_REPORT_ONLY=false kar dein.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set(
            'Permissions-Policy',
            'camera=(), microphone=(), geolocation=(), payment=(), usb=()'
        );
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');

        $csp = implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "frame-ancestors 'none'",
            "object-src 'none'",
            "form-action 'self'",
            "script-src 'self'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob: https:",
            "media-src 'self' blob: https:",
            "font-src 'self' data: https:",
            "connect-src 'self' https: ws: wss:",
        ]);
        $header = config('app.csp_report_only', true)
            ? 'Content-Security-Policy-Report-Only'
            : 'Content-Security-Policy';
        $response->headers->set($header, $csp);

        // HSTS sirf production HTTPS par. HTTP/local par lagana browser ko
        // ghalat tareeqay se band kar sakta hai.
        if (app()->environment('production') && $request->secure()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains'
            );
        }

        return $response;
    }
}
