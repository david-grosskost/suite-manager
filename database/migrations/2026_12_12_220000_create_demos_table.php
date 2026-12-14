<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The demos created for prospects, and where their creation stands.
     */
    public function up(): void
    {
        Schema::create('demos', function (Blueprint $table) {
            $table->id();
            $table->string('client_name', 100);
            // atelier-martin: gives the demo its name and address (demo-atelier-martin).
            $table->string('slug', 35)->unique();
            $table->foreignId('server_id')->constrained()->restrictOnDelete();
            // Accounts are deactivated, never deleted: the creator is always known.
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('prospect_first_name', 60)->nullable();
            $table->string('prospect_last_name', 60);
            $table->string('prospect_email');
            $table->json('extensions');
            $table->boolean('demo_data')->default(false);
            $table->string('logo_url')->nullable();
            $table->string('status', 20);
            $table->string('failure', 20)->nullable();
            // The GitHub run creating the demo, and the state of each of its stages.
            $table->unsignedBigInteger('run_id')->nullable();
            $table->string('run_url')->nullable();
            $table->json('stages')->nullable();
            $table->timestamp('launched_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('demos');
    }
};
