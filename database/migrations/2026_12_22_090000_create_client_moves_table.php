<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The moves of a client's production or staging to another server
     * (« Modifier l'emplacement sur les serveurs »): where each one goes, the
     * step it is at and the GitHub run that step follows.
     */
    public function up(): void
    {
        Schema::create('client_moves', function (Blueprint $table) {
            $table->id();
            $table->string('repository')->index();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('production_server_id')->nullable()->constrained('servers');
            $table->foreignId('staging_server_id')->nullable()->constrained('servers');
            $table->string('old_production_host')->nullable();
            $table->string('old_staging_host')->nullable();
            $table->string('production_slug')->nullable();
            $table->string('step');
            $table->string('state');
            $table->text('failure')->nullable();
            $table->boolean('retryable')->default(false);
            $table->text('deploy_public_key')->nullable();
            // A new deploy key's private part, encrypted, only until « Autoriser
            // une clé » succeeded: then sealed into DEPLOY_SSH_KEY and erased.
            $table->text('pending_deploy_key')->nullable();
            $table->unsignedBigInteger('run_id')->nullable();
            $table->string('run_url')->nullable();
            $table->string('run_status')->nullable();
            $table->timestamp('production_moved_at')->nullable();
            $table->timestamp('staging_moved_at')->nullable();
            $table->timestamp('cleaned_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_moves');
    }
};
