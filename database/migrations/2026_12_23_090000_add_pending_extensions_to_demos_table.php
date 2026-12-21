<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * « Ajouter des extensions »: the extensions on their way to a ready demo
     * (they join its list once the run succeeds), and who asked for them.
     */
    public function up(): void
    {
        Schema::table('demos', function (Blueprint $table) {
            $table->json('pending_extensions')->nullable()->after('logo_url');
            $table->foreignId('extensions_requested_by')->nullable()->after('pending_extensions')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('demos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('extensions_requested_by');
            $table->dropColumn('pending_extensions');
        });
    }
};
