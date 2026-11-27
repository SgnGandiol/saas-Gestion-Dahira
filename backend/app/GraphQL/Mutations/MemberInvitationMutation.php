<?php

namespace App\GraphQL\Mutations;

use App\Models\Dahira;
use App\Models\Member;
use App\Models\MemberInvitation;
use App\Models\User;
use App\Services\TwilioService;
use GraphQL\Error\Error;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

final class MemberInvitationMutation
{
    public function __construct(private readonly TwilioService $twilio) {}

    /**
     * Lien d'inscription général de la dahira (partageable / QR code).
     * Réutilise un lien existant encore valide plutôt que d'en créer un nouveau à chaque appel.
     */
    public function generateLink(null $root, array $args): array
    {
        $dahira = Dahira::findOrFail($args['dahira_id']);

        $invitation = MemberInvitation::where('dahira_id', $dahira->id)
            ->whereNull('member_id')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();

        if (! $invitation) {
            $invitation = MemberInvitation::create([
                'dahira_id'  => $dahira->id,
                'member_id'  => null,
                'created_by' => Auth::id(),
                'token'      => Str::random(40),
            ]);
        }

        return $this->payload($invitation);
    }

    /**
     * Invitation individuelle pour activer le compte d'un membre déjà créé manuellement.
     */
    public function sendInvitation(null $root, array $args): array
    {
        $member = Member::findOrFail($args['member_id']);

        if ($member->user_id) {
            throw new Error('Ce membre a déjà un compte actif.');
        }

        $invitation = MemberInvitation::where('member_id', $member->id)
            ->whereNull('used_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();

        if (! $invitation) {
            $invitation = MemberInvitation::create([
                'dahira_id'  => $member->dahira_id,
                'member_id'  => $member->id,
                'created_by' => Auth::id(),
                'token'      => Str::random(40),
                'expires_at' => now()->addDays(7),
            ]);
        }

        if ($member->account_status === 'pending') {
            $member->update(['account_status' => 'invited']);
        }

        $payload = $this->payload($invitation);

        if (! $member->phone) {
            $payload['sent'] = false;
            $payload['send_error'] = 'Membre sans numéro de téléphone — partagez le lien manuellement.';
            return $payload;
        }

        $dahira  = $member->dahira;
        $channel = $args['channel'] ?? 'whatsapp';
        $message = "Bonjour {$member->first_name},\n\n{$dahira->name} vous invite à activer votre compte sur SGD :\n{$payload['url']}\n\nCe lien vous permet de créer votre mot de passe et de suivre vos tours et cotisations.";

        $result = $channel === 'sms'
            ? $this->twilio->sendSms($member->phone, $message)
            : $this->twilio->sendWhatsApp($member->phone, $message);

        $payload['sent'] = $result['ok'];
        $payload['send_error'] = $result['error'];

        return $payload;
    }

    /**
     * Inscription publique via un lien d'invitation (général ou individuel).
     * Crée/active le compte et connecte automatiquement le nouveau membre.
     */
    public function register(null $root, array $args): array
    {
        $ip  = request()?->ip() ?? 'unknown';
        $key = 'register-invite:' . $ip;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw new Error('Trop de tentatives. Merci de réessayer dans une minute.');
        }
        RateLimiter::hit($key, 60);

        $invitation = MemberInvitation::withoutGlobalScopes()->where('token', $args['token'])->first();

        if (! $invitation) {
            throw new Error("Lien d'invitation invalide.");
        }

        $check = $invitation->checkValidity();
        if (! $check['valid']) {
            throw new Error(match ($check['reason']) {
                'expired'   => 'Ce lien a expiré.',
                'used'      => 'Ce lien a déjà été utilisé.',
                'exhausted' => "Ce lien n'est plus disponible.",
                default     => "Lien d'invitation invalide.",
            });
        }

        $input = $args['input'];

        if (User::where('email', $input['email'])->exists()) {
            throw ValidationException::withMessages(['email' => ['Cet email est déjà utilisé.']]);
        }

        return DB::transaction(function () use ($invitation, $input) {
            if ($invitation->member_id) {
                $member = Member::withoutGlobalScopes()->findOrFail($invitation->member_id);
                $member->fill([
                    'first_name' => $input['first_name'],
                    'last_name'  => $input['last_name'],
                    'phone'      => $input['phone'] ?? $member->phone,
                    'gender'     => $input['gender'] ?? $member->gender,
                    'profession' => $input['profession'] ?? $member->profession,
                ]);
            } else {
                $member = new Member([
                    'dahira_id'  => $invitation->dahira_id,
                    'first_name' => $input['first_name'],
                    'last_name'  => $input['last_name'],
                    'phone'      => $input['phone'] ?? null,
                    'gender'     => $input['gender'] ?? null,
                    'profession' => $input['profession'] ?? null,
                    'joined_at'  => now(),
                    'is_active'  => true,
                ]);
            }

            $member->email = $input['email'];

            $user = User::create([
                'name'      => trim($input['first_name'] . ' ' . $input['last_name']),
                'email'     => $input['email'],
                'password'  => Hash::make($input['password']),
                'dahira_id' => $invitation->dahira_id,
            ]);

            $role = Role::firstOrCreate(['name' => 'membre', 'guard_name' => 'web']);
            $user->assignRole($role);

            $member->user_id = $user->id;
            $member->account_status = 'active';
            $member->save();

            $invitation->increment('uses_count');
            if (! $invitation->isGeneral()) {
                $invitation->update(['used_at' => now()]);
            }

            $token = $user->createToken('sgd-token')->plainTextToken;

            return ['token' => $token, 'user' => $user];
        });
    }

    private function payload(MemberInvitation $invitation): array
    {
        $frontendUrl = rtrim(config('app.frontend_url', 'http://localhost:3000'), '/');

        return [
            'token'      => $invitation->token,
            'url'        => $frontendUrl . '/join/' . $invitation->token,
            'dahira_id'  => $invitation->dahira_id,
            'member_id'  => $invitation->member_id,
            'expires_at' => $invitation->expires_at,
            'sent'       => null,
            'send_error' => null,
        ];
    }
}
