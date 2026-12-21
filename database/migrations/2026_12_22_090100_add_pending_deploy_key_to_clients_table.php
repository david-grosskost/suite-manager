<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The private part of a client's new deploy key, encrypted, kept only
     * while « Autoriser une clé » waits for its approval: DEPLOY_SSH_KEY is
     * written once the servers accept the public key, then it is erased.
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->text('pending_deploy_key')->nullable()->after('deploy_public_key');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('pending_deploy_key');
        });
    }
};
