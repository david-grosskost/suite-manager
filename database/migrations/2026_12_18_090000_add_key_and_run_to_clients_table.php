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
            // The public half of its deploy key (the private one is only in GitHub).
            $table->text('deploy_public_key')->nullable()->after('repository');
            $table->timestamp('key_authorized_at')->nullable()->after('deploy_public_key');
            // The workflow run of the current step (authorize-key, init).
            $table->unsignedBigInteger('run_id')->nullable()->after('failure');
            $table->string('run_url')->nullable()->after('run_id');
            $table->string('run_status')->nullable()->after('run_url');
            $table->string('pull_request_url')->nullable()->after('run_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn(['deploy_public_key', 'key_authorized_at', 'run_id', 'run_url', 'run_status', 'pull_request_url']);
        });
    }
};
