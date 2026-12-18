<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The SuiteCRM extensions, until now a list in the code (the DemoExtension
 * enum): kept up to date from the suitecrm-ext-* repositories by
 * extensions:sync. The enum's extensions are written here, so that nothing
 * is lost before the first synchronisation.
 */
return new class extends Migration
{
    /**
     * The enum's extensions, with their names and descriptions of the time.
     * upstream-fixes and french-locale come with the core. The names were
     * chosen for the demo form: the synchronisation keeps them.
     *
     * @var list<array{0: string, 1: string, 2: string, 3: list<string>, 4: bool}>
     */
    private const array EXTENSIONS = [
        ['custom-theme', 'Thème du client', 'Menu vertical, couleurs et logo du client', [], false],
        ['french-company-fields', 'Entreprise française', 'SIRET, code NAF, forme juridique', [], false],
        ['french-company-validation', 'Contrôle SIRET et NAF', 'Refuse un numéro invalide (ajoute « Entreprise française »)', ['french-company-fields'], false],
        ['opportunity-reminders', 'Relance des affaires', 'Rappel des affaires sans nouvelles', [], false],
        ['french-currency-format', 'Montants à la française', '1 234,56 €', [], false],
        ['pwa', 'Application mobile', 'SuiteCRM installable sur téléphone', [], false],
        ['login-background', 'Fond de connexion', 'Une image sur l’écran de connexion', [], false],
        ['upstream-fixes', 'Correctifs de SuiteCRM', 'Corrections de SuiteCRM en attendant les siennes', [], true],
        ['french-locale', 'Traduction et réglages français', 'SuiteCRM en français, avec les réglages de la France', [], true],
    ];

    public function up(): void
    {
        Schema::create('extensions', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name');
            // The synchronisation no longer changes a name set in the page.
            $table->boolean('name_customized')->default(false);
            $table->text('description')->nullable();
            $table->string('package')->nullable();
            $table->string('repository')->nullable();
            $table->string('latest_version', 50)->nullable();
            $table->timestamp('released_at')->nullable();
            $table->json('requires');
            $table->boolean('provided_by_core')->default(false);
            $table->boolean('is_default')->default(false);
            $table->boolean('active')->default(true);
            // No longer found among the repositories by the last synchronisation.
            $table->timestamp('missing_since')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        $owner = config()->string('services.github.owner');
        $now = now();

        DB::table('extensions')->insert(array_map(fn (array $extension): array => [
            'slug' => $extension[0],
            'name' => $extension[1],
            'name_customized' => true,
            'description' => $extension[2],
            'package' => "{$owner}/suitecrm-ext-{$extension[0]}",
            'repository' => "suitecrm-ext-{$extension[0]}",
            'requires' => json_encode($extension[3], JSON_THROW_ON_ERROR),
            'provided_by_core' => $extension[4],
            'created_at' => $now,
            'updated_at' => $now,
        ], self::EXTENSIONS));
    }

    public function down(): void
    {
        Schema::dropIfExists('extensions');
    }
};
