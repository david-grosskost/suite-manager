<?php

namespace App\Notifications;

use App\Enums\DemoStatus;
use App\Models\Demo;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * The push notification sent to a demo's creator when its creation is over:
 * ready or failed. A click opens the demo's page (public/push-worker.js).
 * A subscription the browser refuses as expired is deleted by the channel.
 */
final class DemoFinished extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Demo $demo) {}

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
        $outcome = $this->demo->status === DemoStatus::Ready ? 'ready' : 'failed';

        return (new WebPushMessage)
            ->title(__("demos.push.{$outcome}.title", ['name' => $this->demo->client_name]))
            ->body(__("demos.push.{$outcome}.body"))
            ->icon('/favicon.ico')
            ->tag("demo-{$this->demo->id}")
            ->lang('fr')
            ->data(['url' => route('demos.show', $this->demo)]);
    }
}
