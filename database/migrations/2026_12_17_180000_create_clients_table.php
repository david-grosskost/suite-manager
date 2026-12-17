<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('repository')->unique();
            $table->foreignId('demo_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('production_server_id')->constrained('servers')->restrictOnDelete();
            $table->foreignId('staging_server_id')->constrained('servers')->restrictOnDelete();
            $table->string('step');
            $table->json('steps')->nullable();
            $table->text('failure')->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('clients');
    }
};
