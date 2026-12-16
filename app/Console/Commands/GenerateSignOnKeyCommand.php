<?php

namespace App\Console\Commands;

use App\Actions\SignOn\GenerateSignOnKey;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Creates the key pair of the links that open a demo's phpMyAdmin. Shows the
 * public key only: the secret key stays in the database, encrypted.
 */
#[Signature('signon:generate-key {--force : Replace the existing pair (every demo must then be deployed again)}')]
#[Description('Create the key pair of the signed links to the demos\' phpMyAdmin')]
final class GenerateSignOnKeyCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(GenerateSignOnKey $generateKey): int
    {
        try {
            $key = $generateKey->handle($this->option('force') === true);
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(__('signon.command.created'));
        $this->line($key->public_key);
        $this->newLine();
        $this->line(__('signon.command.next'));

        return self::SUCCESS;
    }
}
