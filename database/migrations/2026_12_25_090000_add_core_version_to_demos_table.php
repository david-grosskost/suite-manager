<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * « Mettre à jour »: the core's version each demo runs (read in GitHub for
     * the demos already there: demos:read-versions), the one on its way, and
     * who asked for it.
     */
    public function up(): void
    {
        Schema::table('demos', function (Blueprint $table) {
            $table->string('core_version')->nullable()->after('demo_data');
            $table->string('pending_version')->nullable()->after('core_version');
            $table->foreignId('update_requested_by')->nullable()->after('pending_version')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('demos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('update_requested_by');
            $table->dropColumn(['core_version', 'pending_version']);
        });
    }
};
