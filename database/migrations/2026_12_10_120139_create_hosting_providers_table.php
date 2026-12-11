<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who rents us the servers (OVH, Hostinger…), managed by administrators.
     */
    public function up(): void
    {
        Schema::create('hosting_providers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            // Deactivated providers stay (servers refer to them), never offered.
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hosting_providers');
    }
};
