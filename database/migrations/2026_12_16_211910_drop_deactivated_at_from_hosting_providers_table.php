<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Providers are no longer deactivated: all of them are offered in the
     * server form, the deactivated ones included.
     */
    public function up(): void
    {
        Schema::table('hosting_providers', function (Blueprint $table) {
            $table->dropColumn('deactivated_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('hosting_providers', function (Blueprint $table) {
            $table->timestamp('deactivated_at')->nullable()->after('name');
        });
    }
};
