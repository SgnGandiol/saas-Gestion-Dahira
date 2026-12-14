<?php

namespace App\Providers;

use App\Auth\MemberDeviceAuthenticator;
use App\Services\TenantManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TenantManager::class);
    }

    public function boot(): void
    {
        Schema::defaultStringLength(191);

        // Le super administrateur a toutes les permissions
        Gate::before(fn ($user) => method_exists($user, 'hasRole') && $user->hasRole('super_admin') ? true : null);

        // Guard `member` (config/auth.php) : membre authentifié par son appareil
        Auth::viaRequest('member-device', fn (Request $request) => app(MemberDeviceAuthenticator::class)($request));

        RateLimiter::for('graphql', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Connexion membre (lien / code à 6 chiffres) : freine le balayage des codes
        RateLimiter::for('member-login', function (Request $request) {
            return [
                Limit::perMinute(5)->by('ml-min:' . $request->ip()),
                Limit::perHour(30)->by('ml-hour:' . $request->ip()),
            ];
        });
    }
}
