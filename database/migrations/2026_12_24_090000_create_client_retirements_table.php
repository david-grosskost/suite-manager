<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * « Retirer le client »: the step each retirement is at, and, kept once
     * the client is gone, the trace of who retired it and when.
     */
    public function up(): void
    {
        Schema::create('client_retirements', function (Blueprint $table) {
            $table->id();
            $table->string('repository')->index();
            $table->string('slug');
            $table->string('name');
            $table->foreignId('user_id')->constrained();
            $table->boolean('forget_backups');
            $table->boolean('delete_repository');
            $table->string('step');
            $table->string('state');
            $table->text('failure')->nullable();
            $table->boolean('retryable')->default(false);
            $table->unsignedBigInteger('run_id')->nullable();
            $table->string('run_url')->nullable();
            $table->string('run_status')->nullable();
            // What each step found or did: the servers (done, nothing, manual),
            // the image (deleted, manual), the repository (deleted, archived, gone).
            $table->string('servers_outcome')->nullable();
            $table->timestamp('key_revoked_at')->nullable();
            $table->string('image_outcome')->nullable();
            $table->string('repository_outcome')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_retirements');
    }
};
