<?php

namespace App\GraphQL\Member;

use App\Auth\MemberDeviceAuthenticator;
use App\Models\MemberDevice;
use App\Services\MemberLoginService;
use Illuminate\Support\Facades\Auth;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * Connexion des membres par appareil (pas de @guard : ces champs reposent
 * uniquement sur le cookie HttpOnly sgd_device).
 */
class MemberAuthResolver
{
    public function __construct(
        private readonly MemberLoginService $login,
        private readonly MemberDeviceAuthenticator $auth,
    ) {}

    /** Profils rattachés à l'appareil courant (écran « Qui êtes-vous ? »). */
    public function deviceProfiles(null $root, array $args, GraphQLContext $context): array
    {
        return $this->profiles($context);
    }

    public function consumeLoginLink(null $root, array $args, GraphQLContext $context): array
    {
        $device = $this->login->redeemToken($args['token'], $context->request());

        return $this->payload($device, $context);
    }

    public function redeemLoginCode(null $root, array $args, GraphQLContext $context): array
    {
        $device = $this->login->redeemCode($args['code'], $context->request());

        return $this->payload($device, $context);
    }

    /** Bureau → espace membre : ouvre sur cet appareil la fiche rattachée au compte connecté. */
    public function switchFromStaff(null $root, array $args, GraphQLContext $context): array
    {
        $user = Auth::guard('sanctum')->user();
        $device = $this->login->switchFromStaff($user, $context->request());

        return $this->payload($device, $context);
    }

    public function removeDeviceProfile(null $root, array $args, GraphQLContext $context): array
    {
        $this->login->removeProfile((int) $args['member_id'], $context->request());

        return $this->profiles($context);
    }

    private function payload(MemberDevice $device, GraphQLContext $context): array
    {
        $device->loadMissing('member.dahira');

        // Le cookie vient d'être (re)posé : la requête courante peut ne pas encore le porter
        $profiles = collect($this->profiles($context));
        if (! $profiles->contains('member_id', $device->member_id)) {
            $profiles->push(self::profile($device));
        }

        return [
            'profile'  => self::profile($device),
            'profiles' => $profiles->values()->all(),
        ];
    }

    private function profiles(GraphQLContext $context): array
    {
        return $this->auth->profilesOf($context->request())
            ->map(fn (MemberDevice $d) => self::profile($d))
            ->all();
    }

    public static function profile(MemberDevice $device): array
    {
        $m = $device->member;

        return [
            'member_id'    => $m->id,
            'first_name'   => $m->first_name,
            'last_name'    => $m->last_name,
            'full_name'    => trim("{$m->first_name} {$m->last_name}"),
            'gender'       => $m->gender,
            'photo_url'    => $m->photo_url,
            'dahira_name'  => $m->dahira?->name,
            'last_used_at' => $device->last_used_at,
        ];
    }
}
