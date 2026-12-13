<?php

namespace App\Services;

use App\Auth\MemberDeviceAuthenticator;
use App\Models\Member;
use App\Models\MemberDevice;
use App\Models\MemberLoginLink;
use App\Models\Scopes\TenantScope;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Connexion des membres sans mot de passe.
 *
 * issue()        : l'admin génère un lien (+ code à 6 chiffres) pour un membre ;
 *                  les liens encore valides de ce membre sont invalidés.
 * redeemToken()  : ouverture du lien /l/{token} puis clic « Se connecter ».
 * redeemCode()   : saisie du code dans la PWA (cas iOS).
 * Les deux consomment le lien et rattachent le membre à l'appareil courant
 * (cookie sgd_device créé s'il n'existe pas : un appareil = plusieurs profils).
 */
class MemberLoginService
{
    public const LINK_TTL_DAYS = 7;

    /** Code de transfert navigateur → application installée (iPhone). */
    public const TRANSFER_TTL_MINUTES = 15;

    /**
     * @return array{link: MemberLoginLink, token: string, code: string, url: string}
     */
    public function issue(Member $member, ?User $creator = null, ?int $ttlMinutes = null): array
    {
        $expiresAt = $ttlMinutes ? now()->addMinutes($ttlMinutes) : now()->addDays(self::LINK_TTL_DAYS);

        return DB::transaction(function () use ($member, $creator, $expiresAt) {
            // Un seul lien actif par membre : régénérer invalide l'ancien
            MemberLoginLink::withoutGlobalScope(TenantScope::class)
                ->where('member_id', $member->id)
                ->usable()
                ->update(['expires_at' => now()]);

            $token = bin2hex(random_bytes(24));
            $code  = $this->uniqueCode();

            $link = MemberLoginLink::withoutGlobalScope(TenantScope::class)->create([
                'dahira_id'  => $member->dahira_id,
                'member_id'  => $member->id,
                'token_hash' => self::hash($token),
                'code_hash'  => self::hash($code),
                'expires_at' => $expiresAt,
                'created_by' => $creator?->id,
            ]);

            return [
                'link'  => $link,
                'token' => $token,
                'code'  => $code,
                'url'   => rtrim((string) config('app.frontend_url', config('app.url')), '/') . '/l/' . $token,
            ];
        });
    }

    public function redeemToken(string $token, Request $request): MemberDevice
    {
        return $this->redeem('token_hash', $token, $request, 'token');
    }

    public function redeemCode(string $code, Request $request): MemberDevice
    {
        $code = preg_replace('/\D/', '', $code) ?? '';

        return $this->redeem('code_hash', $code, $request, 'code');
    }

    /** Retire un profil de l'appareil courant (le membre devra se reconnecter avec un nouveau lien). */
    public function removeProfile(int $memberId, Request $request): void
    {
        $secret = $request->cookie(MemberDeviceAuthenticator::COOKIE);
        if (! MemberDeviceAuthenticator::isWellFormed($secret)) {
            return;
        }

        MemberDevice::withoutGlobalScopes()
            ->active()
            ->where('device_hash', MemberDeviceAuthenticator::hash($secret))
            ->where('member_id', $memberId)
            ->update(['revoked_at' => now()]);
    }

    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    private function redeem(string $column, string $secret, Request $request, string $field): MemberDevice
    {
        $invalid = fn () => ValidationException::withMessages([
            $field => ['Ce lien ou ce code est invalide, déjà utilisé ou expiré. Demandez-en un nouveau.'],
        ]);

        if ($secret === '') {
            throw $invalid();
        }

        return DB::transaction(function () use ($column, $secret, $request, $invalid) {
            $link = MemberLoginLink::withoutGlobalScope(TenantScope::class)
                ->usable()
                ->where($column, self::hash($secret))
                ->lockForUpdate()
                ->first();

            $member = $link
                ? Member::withoutGlobalScope(TenantScope::class)->with('dahira')->find($link->member_id)
                : null;

            if (! $link || ! $member || ! $member->is_active || ! $member->dahira?->is_active) {
                throw $invalid();
            }

            $deviceSecret = $request->cookie(MemberDeviceAuthenticator::COOKIE);
            if (! MemberDeviceAuthenticator::isWellFormed($deviceSecret)) {
                $deviceSecret = MemberDeviceAuthenticator::newSecret();
            }

            $device = MemberDevice::withoutGlobalScopes()->updateOrCreate(
                [
                    'device_hash' => MemberDeviceAuthenticator::hash($deviceSecret),
                    'member_id'   => $member->id,
                ],
                [
                    'dahira_id'    => $member->dahira_id,
                    'user_agent'   => Str::limit((string) $request->userAgent(), 250, ''),
                    'last_used_at' => now(),
                    'revoked_at'   => null,
                ]
            );

            $link->forceFill(['used_at' => now(), 'used_device_id' => $device->id])->save();

            if ($member->account_status !== 'active') {
                $member->forceFill(['account_status' => 'active'])->saveQuietly();
            }

            Cookie::queue(MemberDeviceAuthenticator::makeCookie($deviceSecret));

            return $device->setRelation('member', $member);
        });
    }

    /** Code à 6 chiffres, unique parmi les liens encore utilisables (tous dahiras). */
    private function uniqueCode(): string
    {
        for ($i = 0; $i < 10; $i++) {
            $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

            $taken = MemberLoginLink::withoutGlobalScope(TenantScope::class)
                ->usable()
                ->where('code_hash', self::hash($code))
                ->exists();

            if (! $taken) {
                return $code;
            }
        }

        throw new \RuntimeException('Impossible de générer un code de connexion unique.');
    }
}
