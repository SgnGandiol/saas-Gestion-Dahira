<?php

namespace App\GraphQL\Queries;

use App\Models\Notification;

final class NotificationQuery
{
    public function stats(null $root, array $args): array
    {
        $dahiraId = (int) $args['dahira_id'];

        $rows = Notification::where('dahira_id', $dahiraId)
            ->selectRaw('channel, status, count(*) as total')
            ->groupBy('channel', 'status')
            ->get();

        $channels = [];
        foreach ($rows as $row) {
            $channels[$row->channel] ??= ['channel' => $row->channel, 'sent' => 0, 'delivered' => 0, 'pending' => 0, 'failed' => 0];

            $bucket = match ($row->status) {
                'delivered' => 'delivered',
                'sent'      => 'sent',
                'pending'   => 'pending',
                'failed'    => 'failed',
                default     => null,
            };

            if ($bucket) {
                $channels[$row->channel][$bucket] += $row->total;
            }
        }

        return [
            'channels'     => array_values($channels),
            'total_sent'   => Notification::where('dahira_id', $dahiraId)->whereIn('status', ['sent', 'delivered'])->count(),
            'total_failed' => Notification::where('dahira_id', $dahiraId)->where('status', 'failed')->count(),
        ];
    }
}
