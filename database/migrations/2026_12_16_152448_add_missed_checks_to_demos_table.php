<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How many hourly checks in a row found nothing at the demo's address:
     * at three, the demo is shown as missing (deleted elsewhere).
     */
    public function up(): void
    {
        Schema::table('demos', function (Blueprint $table) {
            $table->unsignedTinyInteger('missed_checks')->default(0)->after('launched_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('demos', function (Blueprint $table) {
            $table->dropColumn('missed_checks');
        });
    }
};
