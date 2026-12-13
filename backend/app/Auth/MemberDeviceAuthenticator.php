<?php

namespace App\Auth;

use App\Models\Dahira;
use App\Models\Member;
use App\Models\MemberDevice;
use App\Models\Scopes\TenantScope;
use App\Services\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

/**
 * Authentification des membres par appareil (guard `member`).
 *
 * La requête doit porter :
 *  - le cookie HttpOnly `sgd_device` : secret aléatoire de l'appareil ;
 *  - l'en-tête `X-Member-Profile` : id du membre actif (sélecteur de profils).
 *
 * Le membre est authentifié si une ligne member_devices active relie
 * l'empreinte du secret à ce membre, et si le membre et son dahira sont actifs.
 * Ce guard est distinct de `sanctum` : un membre authentifié ici n'accède
 * à aucun champ GraphQL protégé par @guard(with: ["sanctum"]).
 */
class MemberDeviceAuthenticator
{
    public const COOKIE = 'sgd_device';
    public const PROFILE_HEADER = 'X-Member-Profile';

    /** Durée de vie du cookie, prolongée à chaque usage (plafond Chrome : 400 j). */
    public const COOKIE_DAYS = 400;

    /** Fréquence maximale d'écriture de last_used_at. */
    private const TOUCH_EVERY_MINUTES = 60;

    public function __construct(private readonly TenantManager $tenant) {}

    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    /** Secret d'appareil au format attendu (64 caractères hexadécimaux). */
    public static function isWellFormed(?string $secret): bool
    {
        return is_string($secret) && preg_match('/^[a-f0-9]{64}$/', $secret) === 1;
    }

    public static function newSecret(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * Cookie d'appareil : HttpOnly (illisible en JS, donc hors du plafond de 7 jours
     * qu'iOS/Safari applique aux cookies écrits par script), SameSite=Lax.
     */
    public static function makeCookie(string $secret): SymfonyCookie
    {
        $secure = app()->isProduction() || request()->isSecure();

        return Cookie::make(self::COOKIE, $secret, self::COOKIE_DAYS * 24 * 60, '/', null, $secure, true, false, 'lax');
    }

    public function __invoke(Request $request): ?Member
    {
        $device = $this->resolveDevice($request);
        if (! $device) {
            return null;
        }

        $member = $device->member;
        $dahira = $member?->dahira;

        if (! $member || ! $member->is_active || ! $this->dahiraIsActive($dahira)) {
            return null;
        }

        $this->tenant->set($dahira);
        $this->touch($device, $request);

        return $member;
    }

    /** Toutes les lignes actives de l'appareil courant (sélecteur de profils). */
    public function profilesOf(Request $request)
    {
        $secret = $request->cookie(self::COOKIE);
        if (! self::isWellFormed($secret)) {
            return collect();
        }

        return MemberDevice::withoutGlobalScopes()
            ->active()
            ->where('device_hash', self::hash($secret))
            ->with(['member' => fn ($q) => $q->withoutGlobalScope(TenantScope::class)->with('dahira')])
            ->get()
            ->filter(fn (MemberDevice $d) => $d->member?->is_active)
            ->values();
    }

    private function resolveDevice(Request $request): ?MemberDevice
    {
        $secret    = $request->cookie(self::COOKIE);
        $profileId = $request->header(self::PROFILE_HEADER);

        if (! self::isWellFormed($secret) || ! ctype_digit((string) $profileId)) {
            return null;
        }

        return MemberDevice::withoutGlobalScopes()
            ->active()
            ->where('device_hash', self::hash($secret))
            ->where('member_id', (int) $profileId)
            ->with(['member' => fn ($q) => $q->withoutGlobalScope(TenantScope::class)->with('dahira')])
            ->first();
    }

    private function dahiraIsActive(?Dahira $dahira): bool
    {
        return $dahira !== null && $dahira->is_active && ! $dahira->trashed();
    }

    private function touch(MemberDevice $device, Request $request): void
    {
        if ($device->last_used_at?->gt(now()->subMinutes(self::TOUCH_EVERY_MINUTES))) {
            return;
        }

        $device->forceFill(['last_used_at' => now()])->saveQuietly();

        // Session glissante : le cookie repart pour COOKIE_DAYS à chaque usage (au plus 1×/heure)
        Cookie::queue(self::makeCookie($request->cookie(self::COOKIE)));
    }
}
