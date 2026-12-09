<?php

namespace App\Support\Access;

use App\Models\CalendarEvent;
use App\Models\Project;
use App\Models\User;
use Filament\Notifications\BroadcastNotification;
use Filament\Notifications\DatabaseNotification;
use Filament\Notifications\Notification;
use Illuminate\Notifications\Events\NotificationSending;

class WorkspaceNotification extends Notification
{
    private array $workspace;

    public static function forProject(int $id): static
    {
        $notification = static::make();
        $notification->workspace = ['workspace_project_id' => $id];

        return $notification;
    }

    public static function forEvent(CalendarEvent $event): static
    {
        $notification = static::make();
        $notification->workspace = ['workspace_event_id' => $event->id];
        if ($event->project_id) {
            $notification->workspace['workspace_project_id'] = $event->project_id;
        }

        return $notification;
    }

    public function toArray(): array
    {
        return parent::toArray() + $this->workspace;
    }

    public function deliver(User|iterable $recipients, bool $broadcast = false): void
    {
        foreach (is_iterable($recipients) ? $recipients : [$recipients] as $user) {
            if (self::allowed($user, $this->workspace)) {
                $this->sendToDatabase($user);
                if ($broadcast) {
                    $this->broadcast($user);
                }
            }
        }
    }

    /** Recheck when the worker actually delivers a queued Filament message. */
    public static function beforeSending(NotificationSending $event): ?bool
    {
        $message = $event->notification;
        if (($message instanceof DatabaseNotification || $message instanceof BroadcastNotification)
            && $event->notifiable instanceof User) {
            $message->data += LegacyNotificationWorkspace::references($message->data);
            if (! self::allowed($event->notifiable, $message->data)) {
                return false;
            }
        }

        return null;
    }

    private static function allowed(User $user, array $data): bool
    {
        if (isset($data['workspace_project_id'])) {
            $project = Project::find($data['workspace_project_id']);
            $user = $project ? $user->asProjectRecipient($project) : null;
            if (! $user || ! $project->isReadableBy($user)) {
                return false;
            }
        }
        if (isset($data['workspace_event_id'])) {
            return CalendarEvent::visibleTo($user)->whereKey($data['workspace_event_id'])->exists();
        }

        return true;
    }
}
