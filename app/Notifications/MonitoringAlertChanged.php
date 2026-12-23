<?php

namespace App\Notifications;

use App\Models\MonitoringAlert;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * The push notification sent to the administrators when a critical alert of
 * the monitoring starts, then when it is over: the second one takes the place
 * of the first. A click opens the monitoring page (public/push-worker.js).
 */
final class MonitoringAlertChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly MonitoringAlert $alert, public readonly bool $resolved) {}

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
        $moment = $this->resolved ? 'end' : 'start';

        return (new WebPushMessage)
            ->title(__("monitoring.push.{$moment}.title", ['name' => $this->alert->name]))
            ->body(__("monitoring.push.{$moment}.body", ['summary' => $this->alert->summary]))
            ->icon('/favicon.ico')
            ->tag("monitoring-alert-{$this->alert->fingerprint}")
            ->lang('fr')
            ->data(['url' => route('monitoring.index')]);
    }
}
