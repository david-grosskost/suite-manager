<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What Grafana last said of the backups and the standby copies. Only
     * shown: nothing here starts, restores or deletes a backup. « server » is
     * the full address of the server that made them, « kept_on » that of the
     * one that keeps a copy, « kind » a BackupKind.
     */
    public function up(): void
    {
        // Where they are kept: when their list was last read there.
        Schema::create('backup_repositories', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('server');
            $table->string('kept_on')->nullable();
            // Whether Grafana still had it at the last reading.
            $table->boolean('current');
            $table->timestamp('read_at')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->timestamps();

            $table->index(['server', 'kind']);
        });

        // A date one can go back to: one line per client a backup holds.
        Schema::create('backup_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('server');
            $table->string('kept_on')->nullable();
            $table->string('snapshot', 64);
            // The tag of a backup: nightly, pre-deploy…
            $table->string('type', 40)->nullable();
            // The client's slug; null for a backup without any production.
            $table->string('client')->nullable()->index();
            $table->timestamp('taken_at');
            $table->timestamps();

            $table->index(['server', 'kind']);
        });

        // The last attempt: per type of backup, per client copied.
        Schema::create('backup_attempts', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('server');
            $table->string('type', 40)->nullable();
            $table->string('client')->nullable()->index();
            $table->timestamp('attempted_at');
            $table->boolean('succeeded');
            $table->timestamps();

            $table->index(['server', 'kind']);
        });

        // How often each production is copied, or why it is not.
        Schema::create('standby_plans', function (Blueprint $table) {
            $table->id();
            $table->string('server');
            $table->string('client')->index();
            $table->string('kept_on')->nullable();
            $table->unsignedInteger('interval_seconds')->nullable();
            $table->string('disabled_reason', 40)->nullable();
            $table->timestamps();

            $table->unique(['server', 'client']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('standby_plans');
        Schema::dropIfExists('backup_attempts');
        Schema::dropIfExists('backup_snapshots');
        Schema::dropIfExists('backup_repositories');
    }
};
