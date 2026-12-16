<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the automatic merge decided about each Dependabot pull request of
     * the SuiteCRM repositories: merged, or left and why.
     */
    public function up(): void
    {
        Schema::create('auto_merge_decisions', function (Blueprint $table) {
            $table->id();
            $table->string('repository', 100);
            $table->unsignedInteger('pull_number');
            $table->string('title');
            $table->string('html_url');
            // The commit checked: a decision is recorded again only when it changes.
            $table->string('head_sha', 40);
            $table->string('outcome', 30);
            $table->string('detail', 500)->nullable();
            $table->timestamps();

            $table->index(['repository', 'pull_number']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('auto_merge_decisions');
    }
};
