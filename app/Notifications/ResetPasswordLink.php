<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The e-mail with the link where a person who forgot their password chooses a
 * new one (« Mot de passe oublié ? »). Queued like the invitations: only the
 * queue container may send e-mails (smtp-out network, compose.production.yaml).
 */
final class ResetPasswordLink extends ResetPassword implements ShouldQueue
{
    use Queueable;

    /**
     * Get the mail representation of the notification.
     *
     * @param  User  $notifiable
     */
    public function toMail($notifiable): MailMessage
    {
        $minutes = config()->integer('auth.passwords.'.config()->string('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject(__('authentication.reset_mail.subject', ['app' => __('common.app_name')]))
            ->greeting(__('authentication.reset_mail.greeting', ['name' => $notifiable->first_name]))
            ->line(__('authentication.reset_mail.intro', ['app' => __('common.app_name')]))
            ->action(__('authentication.reset_mail.action'), $this->resetUrl($notifiable))
            ->line(trans_choice('authentication.reset_mail.expiry', $minutes, ['minutes' => $minutes]))
            ->line(__('authentication.reset_mail.ignore'))
            ->salutation(__('authentication.reset_mail.salutation', ['app' => __('common.app_name')]));
    }
}
