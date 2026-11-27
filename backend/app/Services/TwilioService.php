<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TwilioService
{
    private string $sid;
    private string $authToken;
    private string $whatsappFrom;
    private string $smsFrom;

    public function __construct()
    {
        $this->sid          = config('services.twilio.sid', '');
        $this->authToken    = config('services.twilio.token', '');
        $this->whatsappFrom = config('services.twilio.whatsapp_from', '');
        $this->smsFrom      = config('services.twilio.sms_from', '');
    }

    /**
     * @return array{ok: bool, sid: ?string, error: ?string}
     */
    public function sendWhatsApp(string $to, string $message): array
    {
        if (! $this->sid || ! $this->authToken || ! $this->whatsappFrom) {
            Log::warning('Twilio non configuré — message WhatsApp non envoyé', ['to' => $to]);
            return ['ok' => false, 'sid' => null, 'error' => 'Twilio WhatsApp non configuré'];
        }

        return $this->send('whatsapp:' . $this->whatsappFrom, 'whatsapp:' . $this->normalize($to), $message);
    }

    /**
     * @return array{ok: bool, sid: ?string, error: ?string}
     */
    public function sendSms(string $to, string $message): array
    {
        if (! $this->sid || ! $this->authToken || ! $this->smsFrom) {
            Log::warning('Twilio non configuré — SMS non envoyé', ['to' => $to]);
            return ['ok' => false, 'sid' => null, 'error' => 'Twilio SMS non configuré'];
        }

        return $this->send($this->smsFrom, $this->normalize($to), $message);
    }

    private function normalize(string $phone): string
    {
        $phone = preg_replace('/[^+\d]/', '', $phone);
        if (! str_starts_with($phone, '+')) {
            $phone = '+' . $phone;
        }
        return $phone;
    }

    /**
     * @return array{ok: bool, sid: ?string, error: ?string}
     */
    private function send(string $from, string $to, string $message): array
    {
        $payload = [
            'From' => $from,
            'To'   => $to,
            'Body' => $message,
        ];

        $appUrl = config('app.url');
        if ($appUrl && ! str_contains($appUrl, 'localhost') && ! str_contains($appUrl, '127.0.0.1')) {
            $payload['StatusCallback'] = rtrim($appUrl, '/') . '/api/webhooks/twilio/status';
        }

        $response = Http::withBasicAuth($this->sid, $this->authToken)
            ->asForm()
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$this->sid}/Messages.json", $payload);

        if (! $response->successful()) {
            Log::error('Twilio send error', [
                'from'   => $from,
                'to'     => $to,
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);
            return ['ok' => false, 'sid' => null, 'error' => $response->json('message') ?? $response->body()];
        }

        return ['ok' => true, 'sid' => $response->json('sid'), 'error' => null];
    }
}
