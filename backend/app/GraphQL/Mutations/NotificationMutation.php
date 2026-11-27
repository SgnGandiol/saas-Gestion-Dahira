<?php

namespace App\GraphQL\Mutations;

use App\Models\Dahira;
use App\Models\Rotation;
use App\Services\NotificationService;
use GraphQL\Error\Error;
use Illuminate\Support\Facades\Auth;

final class NotificationMutation
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function send(null $root, array $args): array
    {
        $dahira = Dahira::findOrFail($args['dahira_id']);
        $audience = $args['audience'];
        $channel = $args['channel'];
        $template = $args['template'];

        if ($template === 'custom' && empty($args['custom_message'])) {
            throw new Error('Un message est requis pour le template "custom".');
        }

        $members = $this->notifications->resolveAudience((int) $dahira->id, $audience);

        if ($members->isEmpty()) {
            throw new Error("Aucun membre trouvé pour cette audience.");
        }

        $rotationId = $audience['type'] === 'rotation' ? (int) $audience['rotation_id'] : null;

        $extraVariables = [];
        if ($rotationId) {
            $rotation = Rotation::where('dahira_id', $dahira->id)->with('house')->find($rotationId);
            if ($rotation) {
                $extraVariables = $this->notifications->variablesForRotation($rotation, $dahira);
            }
        }

        $sent = $this->notifications->send(
            dahira: $dahira,
            members: $members,
            channel: $channel,
            template: $template,
            extraVariables: $extraVariables,
            customMessage: $args['custom_message'] ?? null,
            createdBy: Auth::id(),
            rotationId: $rotationId,
        );

        return [
            'recipients_count' => $sent->count(),
            'sent_count'       => $sent->where('status', 'sent')->count(),
            'failed_count'     => $sent->where('status', 'failed')->count(),
            'notifications'    => $sent,
        ];
    }
}
