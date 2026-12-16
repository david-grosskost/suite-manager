<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The password of the demo's mailbox (Mailpit), encrypted with APP_KEY:
     * only its bcrypt hash goes to the server. Null for the demos created
     * before, whose password was chosen on the server.
     */
    public function up(): void
    {
        Schema::table('demos', function (Blueprint $table) {
            $table->text('mailpit_password')->nullable()->after('logo_url');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('demos', function (Blueprint $table) {
            $table->dropColumn('mailpit_password');
        });
    }
};
