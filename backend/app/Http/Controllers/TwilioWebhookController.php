<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TwilioWebhookController extends Controller
{
    // POST /api/webhooks/twilio/status — appelé par Twilio (StatusCallback)
    public function status(Request $request): JsonResponse
    {
        $sid    = $request->input('MessageSid');
        $status = $request->input('MessageStatus');

        if (! $sid || ! $status) {
            return response()->json(['message' => 'Paramètres manquants'], 422);
        }

        $notification = Notification::withoutGlobalScopes()
            ->where('provider_message_sid', $sid)
            ->first();

        if (! $notification) {
            return response()->json(['message' => 'Notification inconnue']);
        }

        $mapped = match ($status) {
            'delivered'                    => 'delivered',
            'failed', 'undelivered'        => 'failed',
            'sent', 'queued', 'accepted'   => 'sent',
            default                        => null,
        };

        if ($mapped) {
            $notification->update(array_filter([
                'status'       => $mapped,
                'delivered_at' => $mapped === 'delivered' ? now() : null,
                'error'        => $mapped === 'failed' ? ($request->input('ErrorMessage') ?? 'Échec de livraison') : null,
            ], fn ($v) => $v !== null));
        }

        return response()->json(['message' => 'ok']);
    }
}
