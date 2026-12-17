<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            // The commit of main that merged its first release pull request: its Release run builds the image.
            $table->string('release_sha', 40)->nullable()->after('pull_request_url');
            // Passer en prod: 1 while its production is deployed, 2 while the demo is taken over.
            $table->unsignedTinyInteger('promote_stage')->nullable()->after('release_sha');
            // A failure « Relancer » must not touch: the demo may already be taken over.
            $table->boolean('retry_blocked')->default(false)->after('promote_stage');
            $table->timestamp('promoted_at')->nullable()->after('retry_blocked');
        });

        Schema::table('demos', function (Blueprint $table) {
            // Become a client's production (Passer en prod): kept, not deleted.
            $table->timestamp('promoted_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn(['release_sha', 'promote_stage', 'retry_blocked', 'promoted_at']);
        });

        Schema::table('demos', function (Blueprint $table) {
            $table->dropColumn('promoted_at');
        });
    }
};
