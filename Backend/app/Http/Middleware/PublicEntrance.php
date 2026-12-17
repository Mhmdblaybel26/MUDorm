<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public website (PUBLIC_SITE_URL, on Vercel) passes /api and /storage to this
 * computer through a Cloudflare tunnel (tools\go-public.ps1 in the website folder).
 * The tunnel enters Apache by its own door, 127.0.0.1:8081
 * (C:\wamp64\alias\mudorm-public.conf), which serves only Laravel's public/ folder
 * and marks every request with MUDORM_PUBLIC=1.
 *
 * For those requests only:
 *  - error details are never shown, even while APP_DEBUG=true for work on this PC;
 *  - photo links point at the public website, which forwards /storage here;
 *  - the visitor's own address (X-Forwarded-For, set by Vercel) is used, so the
 *    sign-in and application limits count each visitor instead of the tunnel.
 */
class PublicEntrance
{
    /** True when the request came in through the tunnel's door. */
    public static function active(): bool
    {
        return ! empty($_SERVER['MUDORM_PUBLIC']) || ! empty($_SERVER['REDIRECT_MUDORM_PUBLIC']);
    }

    /** Settings for public visitors, applied while the app boots (AppServiceProvider). */
    public static function configure(): void
    {
        if (! self::active()) {
            return;
        }
        config(['app.debug' => false]);
        if ($site = config('dorm.public_url')) {
            config(['filesystems.disks.public.url' => $site.'/storage']);
        }
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (self::active()) {
            // Runs after Laravel's TrustProxies, which would otherwise reset this.
            Request::setTrustedProxies(['0.0.0.0/0', '::/0'], Request::HEADER_X_FORWARDED_FOR);
        }

        return $next($request);
    }
}
