<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The workflows launched on the clients' repositories from the
     * suite-manager (deploy, staging, extensions), and where they stand.
     */
    public function up(): void
    {
        Schema::create('client_runs', function (Blueprint $table) {
            $table->id();
            // suitecrm-client-<slug>: the clients live in GitHub, not in this database.
            $table->string('repository', 100);
            $table->string('action', 20);
            $table->string('environment', 20);
            $table->string('ref', 100);
            // The workflow's inputs: never a secret (they show in the run's logs).
            $table->json('inputs');
            // Accounts are deactivated, never deleted: who launched it stays known.
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('run_id')->nullable()->unique();
            $table->string('run_url')->nullable();
            $table->string('status', 20);
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['repository', 'environment', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_runs');
    }
};
