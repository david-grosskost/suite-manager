<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The VPS the platform deploys to. Adding one here does not install it:
     * it must already follow the "VPS pour les nuls" guide.
     */
    public function up(): void
    {
        Schema::create('servers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 63)->unique();
            $table->string('host')->unique();
            // A provider used by a server cannot be deleted, only deactivated.
            $table->foreignId('hosting_provider_id')->constrained()->restrictOnDelete();
            // Public key of the server (known_hosts line), checked by the workflows.
            $table->text('ssh_host_key');
            $table->boolean('hosts_demos')->default(false);
            $table->boolean('hosts_staging')->default(false);
            $table->boolean('hosts_production')->default(false);
            // Free notes of the administrators (what runs there, quirks…).
            $table->text('comment')->nullable();
            // Retired servers are kept (demos and history refer to them), never offered.
            $table->timestamp('retired_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('servers');
    }
};
