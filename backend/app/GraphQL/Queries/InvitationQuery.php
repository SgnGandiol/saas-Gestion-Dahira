<?php

namespace App\GraphQL\Queries;

use App\Models\MemberInvitation;

final class InvitationQuery
{
    public function info(null $root, array $args): array
    {
        $invitation = MemberInvitation::withoutGlobalScopes()
            ->with(['dahira', 'member'])
            ->where('token', $args['token'])
            ->first();

        if (! $invitation) {
            return ['valid' => false, 'reason' => 'not_found'];
        }

        $check = $invitation->checkValidity();

        if (! $check['valid']) {
            return ['valid' => false, 'reason' => $check['reason']];
        }

        return [
            'valid'               => true,
            'reason'              => null,
            'dahira_name'         => $invitation->dahira->name,
            'dahira_logo'         => $invitation->dahira->logo,
            'member_id'           => $invitation->member_id,
            'prefill_first_name'  => $invitation->member?->first_name,
            'prefill_last_name'   => $invitation->member?->last_name,
            'prefill_phone'       => $invitation->member?->phone,
        ];
    }
}
