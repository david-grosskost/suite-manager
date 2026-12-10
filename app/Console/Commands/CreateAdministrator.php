<?php

namespace App\Console\Commands;

use App\Actions\Users\InviteUser;
use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * The first administrator of a new installation: nobody can invite them from
 * the pages yet. They receive the invitation e-mail, and the link is also
 * shown here in case e-mails do not go out yet.
 */
#[Signature('users:create-administrator {email : E-mail address} {name : Full name}')]
#[Description('Invite an administrator (first account of an installation)')]
final class CreateAdministrator extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(InviteUser $inviteUser): int
    {
        $email = Str::lower(trim($this->stringArgument('email')));
        $name = trim($this->stringArgument('name'));

        $validator = Validator::make(['email' => $email, 'name' => $name], [
            'email' => ['required', 'email', 'max:255', 'unique:'.User::class],
            'name' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $this->callSilently('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--force' => true]);

        $user = $inviteUser->handle($name, $email, RoleName::Administrator);

        $this->components->info(__('users.command.invited', ['email' => $user->email]));
        $this->line($user->invitationUrl());

        return self::SUCCESS;
    }

    /**
     * A string argument of the command.
     */
    private function stringArgument(string $name): string
    {
        $value = $this->argument($name);

        return is_string($value) ? $value : '';
    }
}
