<?php

namespace App\Services;

use App\Models\Dahira;
use App\Models\House;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Rotation;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class NotificationService
{
    public function __construct(private readonly TwilioService $twilio) {}

    /**
     * @var array<string, string>
     */
    private const TEMPLATES = [
        'tour_created' => "🔄 Nouveau tour programmé\n\n{member_name}, votre tour est prévu le {date} à {time}.\n📍 {house_label}\n\nMerci d'être présent quelques minutes avant.",
        'tour_reminder_24h' => "⏰ Rappel — Tour demain\n\n{member_name}, votre tour est prévu demain {date} à {time}.\n📍 {house_label}",
        'tour_reminder_2h' => "🔔 Rappel — Dans 2 heures\n\n{member_name}, votre tour commence dans 2 heures ({time}) à {house_label}.",
    ];

    /**
     * Resolve the list of members targeted by an audience selector.
     *
     * @param array{type: string, rotation_id?: string|int, house_id?: string|int, member_ids?: array} $audience
     */
    public function resolveAudience(int $dahiraId, array $audience): Collection
    {
        return match ($audience['type']) {
            'all' => Member::where('dahira_id', $dahiraId)->where('is_active', true)->get(),

            'rotation' => $this->rotationAudience($dahiraId, (int) $audience['rotation_id']),

            'house' => Member::where('dahira_id', $dahiraId)
                ->where('house_id', $audience['house_id'])
                ->where('is_active', true)
                ->get(),

            'custom' => Member::where('dahira_id', $dahiraId)
                ->whereIn('id', $audience['member_ids'] ?? [])
                ->get(),

            default => collect(),
        };
    }

    private function rotationAudience(int $dahiraId, int $rotationId): Collection
    {
        $rotation = Rotation::where('dahira_id', $dahiraId)->with(['member', 'assignments.member'])->find($rotationId);

        if (! $rotation) {
            return collect();
        }

        $members = collect([$rotation->member])
            ->merge($rotation->assignments->pluck('member'))
            ->filter()
            ->unique('id');

        return $members->values();
    }

    /**
     * Render a message template with variables. Falls back to the raw string
     * for the "custom" template.
     */
    public function render(string $template, array $variables, ?string $customMessage = null): string
    {
        if ($template === 'custom') {
            return $customMessage ?? '';
        }

        $text = self::TEMPLATES[$template] ?? ($customMessage ?? '');

        foreach ($variables as $key => $value) {
            $text = str_replace('{' . $key . '}', (string) $value, $text);
        }

        return $text;
    }

    /**
     * Send a notification to every member in the audience, recording one
     * Notification row per recipient. Falls back to SMS if WhatsApp fails.
     *
     * @return Collection<int, Notification>
     */
    public function send(
        Dahira $dahira,
        Collection $members,
        string $channel,
        string $template,
        array $extraVariables = [],
        ?string $customMessage = null,
        ?int $createdBy = null,
        ?int $rotationId = null,
    ): Collection {
        return $members->map(function (Member $member) use (
            $dahira, $channel, $template, $extraVariables, $customMessage, $createdBy, $rotationId
        ) {
            $variables = array_merge([
                'member_name'  => $member->full_name,
                'dahira_name'  => $dahira->name,
            ], $extraVariables);

            $message = $this->render($template, $variables, $customMessage);

            $notification = Notification::create([
                'dahira_id'   => $dahira->id,
                'member_id'   => $member->id,
                'rotation_id' => $rotationId,
                'created_by'  => $createdBy,
                'channel'     => $channel,
                'template'    => $template,
                'message'     => $message,
                'status'      => 'pending',
            ]);

            if (! $member->phone) {
                $notification->update(['status' => 'failed', 'error' => 'Membre sans numéro de téléphone']);
                return $notification;
            }

            $this->dispatch($notification, $member->phone, $channel, $message);

            return $notification->fresh();
        });
    }

    private function dispatch(Notification $notification, string $phone, string $channel, string $message): void
    {
        $result = $channel === 'sms'
            ? $this->twilio->sendSms($phone, $message)
            : $this->twilio->sendWhatsApp($phone, $message);

        // Automatic SMS fallback when WhatsApp fails
        if (! $result['ok'] && $channel === 'whatsapp') {
            $fallback = $this->twilio->sendSms($phone, $message);
            if ($fallback['ok']) {
                $notification->update([
                    'channel'              => 'sms',
                    'status'               => 'sent',
                    'sent_at'              => now(),
                    'provider_message_sid' => $fallback['sid'],
                    'error'                => 'WhatsApp indisponible, envoyé par SMS',
                ]);
                return;
            }
            $result = $fallback;
        }

        $notification->update($result['ok'] ? [
            'status'               => 'sent',
            'sent_at'              => now(),
            'provider_message_sid' => $result['sid'],
        ] : [
            'status' => 'failed',
            'error'  => $result['error'],
        ]);
    }

    /**
     * Compute the full datetime of a rotation using the dahira's default tour time.
     */
    public function rotationDateTime(Rotation $rotation, Dahira $dahira): Carbon
    {
        $time = $dahira->default_tour_time ?? '16:00:00';
        return Carbon::parse($rotation->scheduled_date->toDateString() . ' ' . $time);
    }

    public function variablesForRotation(Rotation $rotation, Dahira $dahira): array
    {
        /** @var House|null $house */
        $house = $rotation->house;
        $dateTime = $this->rotationDateTime($rotation, $dahira);

        return [
            'date'        => $dateTime->locale('fr')->translatedFormat('l j F Y'),
            'time'        => $dateTime->format('H:i'),
            'house_label' => $house?->label ?? $house?->address ?? '—',
        ];
    }
}
