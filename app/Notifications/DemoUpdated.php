<?php

namespace App\Notifications;

use App\Models\Demo;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * The push notification sent to the person who asked for the update of a demo
 * (« Mettre à jour ») when the run is over: updated, or back as it was. A
 * click opens the demo's page (public/push-worker.js).
 */
final class DemoUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Demo $demo,
        public readonly bool $succeeded,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(User $notifiable): WebPushMessage
    {
        $outcome = $this->succeeded ? 'updated' : 'update_failed';

        return (new WebPushMessage)
            ->title(__("demos.push.{$outcome}.title", ['name' => $this->demo->client_name]))
            ->body(__("demos.push.{$outcome}.body", ['version' => (string) $this->demo->core_version]))
            ->icon('/favicon.ico')
            ->tag("demo-{$this->demo->id}")
            ->lang('fr')
            ->data(['url' => route('demos.show', $this->demo)]);
    }
}
