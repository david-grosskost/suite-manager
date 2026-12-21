<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What GitHub last said about each client repository (suitecrm-client-*),
     * those created by the suite-manager and the others alike: the clients
     * list and a client's page read it instead of GitHub. Refreshed in the
     * background (clients:refresh, after each action, « Actualiser »).
     */
    public function up(): void
    {
        Schema::create('client_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('repository')->unique();
            $table->string('html_url');
            $table->string('name')->nullable();
            $table->string('app_host')->nullable();
            $table->string('deploy_host')->nullable();
            $table->json('deploy_addresses');
            $table->string('staging_deploy_host')->nullable();
            $table->json('staging_deploy_addresses');
            $table->string('deployed_version')->nullable();
            $table->timestamp('deployed_at')->nullable();
            $table->string('environment_url')->nullable();
            $table->string('latest_release')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_snapshots');
    }
};
