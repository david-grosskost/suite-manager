<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Servers are no longer « retired », they are deleted. A retired server with
 * nothing on it (no demo, no client's staging or production) is deleted; if
 * something is still recorded on one, the migration stops and names it: it is
 * for a person to decide.
 */
return new class extends Migration
{
    public function up(): void
    {
        $retired = DB::table('servers')->whereNotNull('retired_at')->get(['id', 'name']);

        foreach ($retired as $server) {
            /** @var object{id: int, name: string} $server */
            $demos = DB::table('demos')->where('server_id', $server->id)->count();
            $clients = DB::table('clients')
                ->where(fn (Builder $query) => $query->where('production_server_id', $server->id)->orWhere('staging_server_id', $server->id))
                ->count();

            if ($demos + $clients > 0) {
                throw new RuntimeException(
                    "The retired server « {$server->name} » (id {$server->id}) still has {$demos} demo(s) and {$clients} client(s) recorded on it: "
                    .'move or delete them, or put the server back in service (retired_at = NULL), then migrate again.',
                );
            }

            DB::table('servers')->where('id', $server->id)->delete();
        }

        Schema::table('servers', function (Blueprint $table): void {
            $table->dropColumn('retired_at');
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table): void {
            $table->timestamp('retired_at')->nullable();
        });
    }
};
