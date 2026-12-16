<?php

use App\Models\User;
use App\Notifications\ResetPasswordLink;
use App\Notifications\UserInvited;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Yaml\Yaml;

it('queues every e-mail: only the queue container sends them', function (): void {
    expect(new ResetPasswordLink('token'))->toBeInstanceOf(ShouldQueue::class)
        ->and(new UserInvited)->toBeInstanceOf(ShouldQueue::class);
});

it('sends the forgotten password e-mail in French, with its link', function (): void {
    Notification::fake();
    $user = User::factory()->create(['first_name' => 'Claire']);

    $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');

    Notification::assertSentTo($user, ResetPasswordLink::class, function (ResetPasswordLink $notification) use ($user): bool {
        $mail = $notification->toMail($user);
        $html = (string) $mail->render();

        expect($mail->subject)->toBe('Nouveau mot de passe pour le Suite Manager')
            ->and($html)->toContain('Bonjour Claire,')
            ->toContain('Choisir un nouveau mot de passe')
            ->toContain('Ce lien est valable 60 minutes.')
            ->toContain(e(route('password.reset', ['token' => $notification->token, 'email' => $user->email])))
            ->toContain('Tous droits réservés.')
            ->not->toContain('Reset Password')
            ->not->toContain('Regards');

        return true;
    });
});

it('sends the invitation in French', function (): void {
    $user = User::factory()->invited()->create(['first_name' => 'Claire']);

    $html = (string) (new UserInvited)->toMail($user)->render();

    expect($html)->toContain('Bonjour Claire,')
        ->toContain('Choisir mon mot de passe')
        ->toContain('copiez et collez')
        ->not->toContain('Regards');
});

it('lets the queue container alone out through the smtp-out network in production', function (): void {
    $compose = Yaml::parseFile(base_path('compose.production.yaml'));

    expect($compose['services']['queue']['networks'])->toHaveKey('smtp-out')
        ->and($compose['services']['queue']['networks']['smtp-out'])->toBe(['gw_priority' => 1])
        ->and($compose['services']['queue']['networks'])->toHaveKey('default')
        ->and($compose['services']['app'])->not->toHaveKey('networks')
        ->and($compose['services']['scheduler'])->not->toHaveKey('networks')
        ->and($compose['networks']['smtp-out'])->toBe(['name' => 'smtp-out', 'external' => true]);
});
