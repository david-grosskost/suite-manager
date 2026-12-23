<?php

namespace App\Notifications;

use App\Models\ClientScan;
use App\Models\User;
use App\Support\Clients\ClientServers;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * The push notification sent to the administrators when a client's image in
 * production has a new critical vulnerability. A click opens the client's
 * page (public/push-worker.js).
 */
final class ClientVulnerable extends Notification implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly ClientScan $scan) {}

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
        $state = $this->scan->clientState();
        $count = (int) $this->scan->critical_count;

        return (new WebPushMessage)
            ->title(__('clients.scans.push.title', ['name' => app(ClientServers::class)->row($state)->name()]))
            ->body(trans_choice('clients.scans.push.body', $count, ['count' => $count, 'version' => $this->scan->version]))
            ->icon('/favicon.ico')
            ->tag("client-scan-{$state->slug()}")
            ->lang('fr')
            ->data(['url' => route('clients.show', $state->slug())]);
    }
}
