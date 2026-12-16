<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The suite-manager's signing key pairs (Ed25519), such as the one of the
     * signed links that open a demo's phpMyAdmin. The secret key is encrypted
     * with APP_KEY.
     */
    public function up(): void
    {
        Schema::create('signing_keys', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            // base64 of the 32-byte public key: 44 characters.
            $table->string('public_key', 44);
            $table->text('secret_key');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('signing_keys');
    }
};
