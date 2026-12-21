<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The server that takes this one's productions over when it fails (the
     * STANDBY_HOST of /srv/server/.env on the server), shown on the clients'
     * pages. Forgotten when that server is deleted.
     */
    public function up(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->foreignId('standby_server_id')->nullable()->after('hosts_production')
                ->constrained('servers')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('standby_server_id');
        });
    }
};
