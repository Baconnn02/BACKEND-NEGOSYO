<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Support\Collection;

class NotificationService
{
    public function notify(
        User|int $recipient,
        string $type,
        string $title,
        string $message,
        ?string $actionUrl = null,
        array $data = [],
    ): AppNotification {
        $userId = $recipient instanceof User ? $recipient->id : $recipient;

        return AppNotification::create([
            'user_id' => $userId,
            'type' => $type,
            'title' => mb_substr($title, 0, 180),
            'message' => $message,
            'action_url' => $actionUrl,
            'data' => $data,
        ]);
    }

    /**
     * @param  iterable<int, User|int>  $recipients
     */
    public function notifyMany(
        iterable $recipients,
        string $type,
        string $title,
        string $message,
        ?string $actionUrl = null,
        array $data = [],
    ): Collection {
        $created = collect();
        foreach ($recipients as $recipient) {
            $created->push($this->notify($recipient, $type, $title, $message, $actionUrl, $data));
        }
        return $created;
    }
}
