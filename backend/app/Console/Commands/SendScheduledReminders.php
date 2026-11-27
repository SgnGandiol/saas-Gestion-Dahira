<?php

namespace App\Console\Commands;

use App\Models\Dahira;
use App\Models\Notification;
use App\Models\Rotation;
use App\Services\NotificationService;
use Illuminate\Console\Command;

class SendScheduledReminders extends Command
{
    protected $signature = 'notifications:send-reminders';

    protected $description = "Envoie les rappels WhatsApp/SMS automatiques (24h et 2h avant chaque tour)";

    public function handle(NotificationService $notifications): int
    {
        $dahiras = Dahira::where('is_active', true)
            ->where(function ($q) {
                $q->where('reminders_24h_enabled', true)->orWhere('reminders_2h_enabled', true);
            })
            ->get();

        foreach ($dahiras as $dahira) {
            $this->remindForDahira($dahira, $notifications);
        }

        return self::SUCCESS;
    }

    private function remindForDahira(Dahira $dahira, NotificationService $notifications): void
    {
        $rotations = Rotation::where('dahira_id', $dahira->id)
            ->whereIn('status', ['planned', 'confirmed'])
            ->whereBetween('scheduled_date', [now()->toDateString(), now()->addDays(2)->toDateString()])
            ->with(['member', 'house', 'assignments.member'])
            ->get();

        foreach ($rotations as $rotation) {
            $dateTime = $notifications->rotationDateTime($rotation, $dahira);
            $hoursUntil = ($dateTime->getTimestamp() - now()->getTimestamp()) / 3600;

            if ($hoursUntil < 0) {
                continue;
            }

            if ($dahira->reminders_24h_enabled && $hoursUntil <= 24) {
                $this->maybeSend($dahira, $rotation, $notifications, 'tour_reminder_24h');
            }

            if ($dahira->reminders_2h_enabled && $hoursUntil <= 2) {
                $this->maybeSend($dahira, $rotation, $notifications, 'tour_reminder_2h');
            }
        }
    }

    private function maybeSend(Dahira $dahira, Rotation $rotation, NotificationService $notifications, string $template): void
    {
        $alreadySent = Notification::where('dahira_id', $dahira->id)
            ->where('rotation_id', $rotation->id)
            ->where('template', $template)
            ->exists();

        if ($alreadySent) {
            return;
        }

        $members = collect([$rotation->member])
            ->merge($rotation->assignments->pluck('member'))
            ->filter()
            ->unique('id');

        if ($members->isEmpty()) {
            return;
        }

        $notifications->send(
            dahira: $dahira,
            members: $members,
            channel: 'whatsapp',
            template: $template,
            extraVariables: $notifications->variablesForRotation($rotation, $dahira),
            rotationId: $rotation->id,
        );

        $this->info("Rappel {$template} envoyé pour le tour #{$rotation->id} ({$dahira->name})");
    }
}
