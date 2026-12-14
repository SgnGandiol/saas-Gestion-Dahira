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
 * issue()         : le bureau génère le lien permanent du membre (+ code de 8 caractères),
 *                   réutilisable sur tous ses appareils jusqu'à régénération ; lien et code
 *                   sont conservés chiffrés pour pouvoir être réaffichés.
 * issueTransfer() : le membre connecté obtient un code à 6 chiffres, 15 min, usage unique,
 *                   pour connecter un autre appareil.
 * redeemToken()   : ouverture du lien /l/{token} puis clic « Se connecter ».
 * redeemCode()    : saisie d'un code (lien permanent ou transfert).
 * Rattache le membre à l'appareil courant (cookie sgd_device créé s'il n'existe pas :
 * un appareil = plusieurs profils). Seuls les codes de transfert (et les anciens liens
 * de 7 jours) sont consommés.
 */
class MemberLoginService
{
    /** Code de transfert vers un autre appareil (depuis l'espace membre). */
    public const TRANSFER_TTL_MINUTES = 15;

    /** Code permanent : 8 caractères sans 0/O, 1/I/L (≈ 8,5 × 10¹¹ combinaisons). */
    public const CODE_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
    public const CODE_LENGTH = 8;

    /**
     * Lien permanent du membre ; remplace son lien précédent (les appareils déjà connectés le restent).
     *
     * @return array{link: MemberLoginLink, token: string, code: string, url: string}
     */
    public function issue(Member $member, ?User $creator = null): array
    {
        return DB::transaction(function () use ($member, $creator) {
            $this->expire($member, MemberLoginLink::KIND_LINK);

            $token = bin2hex(random_bytes(24));
            $code  = $this->uniqueCode(fn () => self::randomCode());

            $link = MemberLoginLink::withoutGlobalScope(TenantScope::class)->create([
                'dahira_id'       => $member->dahira_id,
                'member_id'       => $member->id,
                'kind'            => MemberLoginLink::KIND_LINK,
                'token_hash'      => self::hash($token),
                'code_hash'       => self::hash($code),
                'token_encrypted' => $token,
                'code_encrypted'  => $code,
                'expires_at'      => null,
                'created_by'      => $creator?->id,
            ]);

            return ['link' => $link, 'token' => $token, 'code' => $code, 'url' => self::url($token)];
        });
    }

    /**
     * Code à 6 chiffres, 15 min, usage unique, pour connecter un autre appareil.
     * Ne touche pas au lien permanent du membre.
     *
     * @return array{link: MemberLoginLink, code: string}
     */
    public function issueTransfer(Member $member): array
    {
        return DB::transaction(function () use ($member) {
            $this->expire($member, MemberLoginLink::KIND_TRANSFER);
            $code = $this->uniqueCode(fn () => str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT));

            $link = MemberLoginLink::withoutGlobalScope(TenantScope::class)->create([
                'dahira_id'  => $member->dahira_id,
                'member_id'  => $member->id,
                'kind'       => MemberLoginLink::KIND_TRANSFER,
                'token_hash' => self::hash(bin2hex(random_bytes(24))),     // pas de lien : code seulement
                'code_hash'  => self::hash($code),
                'expires_at' => now()->addMinutes(self::TRANSFER_TTL_MINUTES),
            ]);

            return ['link' => $link, 'code' => $code];
        });
    }

    /** Lien permanent utilisable du membre, s'il existe et peut être réaffiché. */
    public function currentLink(int $memberId): ?MemberLoginLink
    {
        return MemberLoginLink::withoutGlobalScope(TenantScope::class)
            ->where('member_id', $memberId)
            ->where('kind', MemberLoginLink::KIND_LINK)
            ->whereNull('expires_at')
            ->usable()
            ->latest('id')
            ->first();
    }

    public static function url(string $token): string
    {
        return rtrim((string) config('app.frontend_url', config('app.url')), '/') . '/l/' . $token;
    }

    /** Invalide les liens encore utilisables d'un membre, d'un type donné. */
    private function expire(Member $member, string $kind): void
    {
        MemberLoginLink::withoutGlobalScope(TenantScope::class)
            ->where('member_id', $member->id)
            ->where('kind', $kind)
            ->usable()
            ->update(['expires_at' => now()]);
    }

    private static function randomCode(): string
    {
        $code = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        return $code;
    }

    public function redeemToken(string $token, Request $request): MemberDevice
    {
        return $this->redeem('token_hash', $token, $request, 'token');
    }

    public function redeemCode(string $code, Request $request): MemberDevice
    {
        // Espaces, tirets, minuscules tolérés
        $code = preg_replace('/[^A-Z0-9]/', '', strtoupper($code)) ?? '';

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
            ->update(['revoked_at' => now(), 'revoked_reason' => 'member']);
    }

    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    private function redeem(string $column, string $secret, Request $request, string $field): MemberDevice
    {
        $invalid = fn () => ValidationException::withMessages([
            $field => ['Ce lien ou ce code est invalide ou n\'est plus valable. Demandez-en un nouveau au bureau.'],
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

            $device = $this->attachDevice($member, $request);

            if ($link->isPermanent()) {
                // Réutilisable : on compte seulement
                $link->forceFill(['uses_count' => $link->uses_count + 1, 'last_used_at' => now(), 'used_device_id' => $device->id])->save();
            } else {
                $link->forceFill(['used_at' => now(), 'used_device_id' => $device->id, 'uses_count' => 1, 'last_used_at' => now()])->save();
            }

            return $device;
        });
    }

    /**
     * Bascule du bureau vers l'espace membre : le compte connecté (mot de passe)
     * ouvre la fiche de membre qui lui est rattachée sur cet appareil.
     */
    public function switchFromStaff(User $user, Request $request): MemberDevice
    {
        $member = Member::withoutGlobalScope(TenantScope::class)->with('dahira')->where('user_id', $user->id)->first();

        if (! $member) {
            throw ValidationException::withMessages(['member' => ['Aucune fiche de membre n\'est rattachée à votre compte. Demandez-le à l\'administrateur.']]);
        }
        if (! $member->is_active || ! $member->dahira?->is_active) {
            throw ValidationException::withMessages(['member' => ['Votre fiche de membre est inactive.']]);
        }

        return DB::transaction(fn () => $this->attachDevice($member, $request));
    }

    /** Rattache le membre à l'appareil courant (cookie posé ou renouvelé). */
    private function attachDevice(Member $member, Request $request): MemberDevice
    {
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
                'dahira_id'      => $member->dahira_id,
                'user_agent'     => Str::limit((string) $request->userAgent(), 250, ''),
                'last_used_at'   => now(),
                'revoked_at'     => null,
                'revoked_reason' => null,
            ]
        );

        if ($member->account_status !== 'active') {
            $member->forceFill(['account_status' => 'active'])->saveQuietly();
        }

        Cookie::queue(MemberDeviceAuthenticator::makeCookie($deviceSecret));

        return $device->setRelation('member', $member);
    }

    /** Code unique parmi les liens encore utilisables (tous dahiras). */
    private function uniqueCode(callable $make): string
    {
        for ($i = 0; $i < 10; $i++) {
            $code = $make();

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
