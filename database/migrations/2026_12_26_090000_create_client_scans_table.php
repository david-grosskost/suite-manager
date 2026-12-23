<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The scans of the clients' production images for known vulnerabilities,
     * and what each one found.
     */
    public function up(): void
    {
        Schema::create('client_scans', function (Blueprint $table) {
            $table->id();
            // suitecrm-client-<slug>, as in client_runs.
            $table->string('repository', 100);
            // The version deployed in production when the scan was launched.
            $table->string('version', 100);
            // Null: launched by the scheduler.
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('run_id')->nullable()->unique();
            $table->string('run_url')->nullable();
            $table->string('status', 20);
            // Why a failed scan has no result.
            $table->string('failure', 20)->nullable();
            // Counted apart from the report: the clients list reads it alone.
            $table->unsignedInteger('critical_count')->nullable();
            $table->json('report')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['repository', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_scans');
    }
};
