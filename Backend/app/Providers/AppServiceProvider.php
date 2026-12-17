<?php

namespace App\Providers;

use App\Http\Middleware\PublicEntrance;
use App\Models\EmailLog;
use App\Support\DataVersion;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        // Visitors of the public website (through the tunnel): no error details,
        // photo links on the public address.
        PublicEntrance::configure();

        // Signed-in pages load several lists at once and poll every few seconds.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(300)->by($request->user()?->id ?: $request->ip()));
        // On top of the 5 attempts per username in AuthController.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));
        // Public housing applications.
        RateLimiter::for('applications', fn (Request $request) => Limit::perMinutes(10, 5)->by($request->ip()));

        // Any change to a record moves the data version that open pages poll.
        Event::listen(['eloquent.saved: *', 'eloquent.deleted: *'], function (string $event, array $payload) {
            if (! ($payload[0] ?? null) instanceof EmailLog) {
                DataVersion::touch();
            }
        });
    }
}
