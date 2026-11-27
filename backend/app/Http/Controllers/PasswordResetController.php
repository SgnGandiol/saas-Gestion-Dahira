<?php

namespace App\Http\Controllers;

use App\Mail\PasswordResetMail;
use App\Models\User;
use App\Services\TwilioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    public function __construct(private TwilioService $twilio) {}

    // POST /api/forgot-password
    public function sendLink(Request $request): JsonResponse
    {
        $request->validate([
            'email'   => 'required|email',
            'channel' => 'required|in:email,whatsapp',
        ]);

        $user = User::where('email', $request->email)->first();

        // Always return 200 to avoid user enumeration
        if (! $user) {
            return response()->json(['message' => 'Si un compte existe pour cet email, un lien a été envoyé.']);
        }

        $token = Str::random(64);

        DB::table('password_reset_tokens')->upsert(
            ['email' => $user->email, 'token' => Hash::make($token), 'created_at' => now()],
            ['email'],
            ['token', 'created_at']
        );

        $resetUrl = rtrim(config('app.frontend_url', 'http://localhost:3000'), '/')
            . '/reset-password?token=' . urlencode($token)
            . '&email=' . urlencode($user->email);

        if ($request->channel === 'whatsapp') {
            $phone = $user->member?->phone;

            if (! $phone) {
                return response()->json([
                    'message' => "Cet utilisateur n'a pas de numéro de téléphone enregistré.",
                ], 422);
            }

            $message = "Bonjour {$user->name},\n\nVoici votre lien de réinitialisation de mot de passe SGD :\n{$resetUrl}\n\nCe lien expire dans 1 heure. Si vous n'êtes pas à l'origine de cette demande, ignorez ce message.";

            $result = $this->twilio->sendWhatsApp($phone, $message);

            if (! $result['ok']) {
                return response()->json(['message' => 'Erreur lors de l\'envoi WhatsApp. Vérifiez la configuration Twilio.'], 500);
            }
        } else {
            Mail::to($user->email)->send(new PasswordResetMail($user->name, $resetUrl));
        }

        return response()->json(['message' => 'Si un compte existe pour cet email, un lien a été envoyé.']);
    }

    // POST /api/reset-password
    public function reset(Request $request): JsonResponse
    {
        $request->validate([
            'email'    => 'required|email',
            'token'    => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $record = DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->first();

        if (! $record || ! Hash::check($request->token, $record->token)) {
            return response()->json(['message' => 'Lien invalide ou expiré.'], 422);
        }

        // Token expires after 60 minutes
        if (now()->diffInMinutes($record->created_at) > 60) {
            DB::table('password_reset_tokens')->where('email', $request->email)->delete();
            return response()->json(['message' => 'Ce lien a expiré. Veuillez en demander un nouveau.'], 422);
        }

        $user = User::where('email', $request->email)->first();

        if (! $user) {
            return response()->json(['message' => 'Utilisateur introuvable.'], 422);
        }

        $user->update(['password' => Hash::make($request->password)]);
        $user->tokens()->delete(); // Invalidate all sessions

        DB::table('password_reset_tokens')->where('email', $request->email)->delete();

        return response()->json(['message' => 'Mot de passe réinitialisé avec succès.']);
    }
}
