<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What Grafana last said: the measures of the servers and the sites, and
     * the alerts. The pages read these tables, never Grafana.
     */
    public function up(): void
    {
        Schema::create('monitored_servers', function (Blueprint $table) {
            $table->id();
            // Its full address: the label « server » of the measures.
            $table->string('host')->unique();
            $table->boolean('up')->nullable();
            // Shares, from 0 to 1.
            $table->float('cpu')->nullable();
            $table->float('memory')->nullable();
            $table->float('disk')->nullable();
            $table->timestamps();
        });

        Schema::create('monitored_sites', function (Blueprint $table) {
            $table->id();
            $table->string('address');
            $table->string('server');
            // The client's slug; null for an address that is not a client's.
            $table->string('client')->nullable()->index();
            $table->string('environment', 20)->nullable();
            $table->boolean('up')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->integer('certificate_days')->nullable();
            $table->timestamps();

            $table->unique(['address', 'server']);
        });

        Schema::create('monitoring_alerts', function (Blueprint $table) {
            $table->id();
            // Grafana's identity of the alert: the same each time it starts again.
            $table->string('fingerprint', 64)->unique();
            $table->string('name');
            $table->string('severity', 20);
            $table->string('server')->nullable();
            $table->string('client')->nullable();
            $table->string('environment', 20)->nullable();
            // The address concerned, for an alert about a site.
            $table->string('site')->nullable();
            $table->text('summary');
            $table->text('description')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('resolved_at')->nullable()->index();
            // The push notifications sent for this start: each one once.
            $table->timestamp('start_notified_at')->nullable();
            $table->timestamp('end_notified_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monitoring_alerts');
        Schema::dropIfExists('monitored_sites');
        Schema::dropIfExists('monitored_servers');
    }
};
