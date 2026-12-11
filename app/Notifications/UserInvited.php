<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The e-mail with the link where an invited person chooses their password.
 */
final class UserInvited extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Get the notification's delivery channels.
     *
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(User $notifiable): MailMessage
    {
        $days = intdiv(config()->integer('auth.invitations.expire'), 24 * 60);

        return (new MailMessage)
            ->subject(__('users.invitation_mail.subject', ['app' => __('common.app_name')]))
            ->greeting(__('users.invitation_mail.greeting', ['name' => $notifiable->first_name]))
            ->line(__('users.invitation_mail.intro', ['app' => __('common.app_name')]))
            ->action(__('users.invitation_mail.action'), $notifiable->invitationUrl())
            ->line(trans_choice('users.invitation_mail.expiry', $days, ['days' => $days]))
            ->salutation(__('users.invitation_mail.salutation', ['app' => __('common.app_name')]));
    }
}
