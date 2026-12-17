<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whether the server answers on its SSH port (servers:check-reachability):
     * unknown until it is first checked.
     */
    public function up(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->boolean('reachable')->nullable()->after('hosts_production');
            $table->timestamp('reachability_checked_at')->nullable()->after('reachable');
            $table->timestamp('reachability_changed_at')->nullable()->after('reachability_checked_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->dropColumn(['reachable', 'reachability_checked_at', 'reachability_changed_at']);
        });
    }
};
