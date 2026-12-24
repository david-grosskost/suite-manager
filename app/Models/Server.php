<?php

namespace App\Models;

use Database\Factories\ServerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A VPS of the platform (demos, stagings, prods). Recording it does not
 * install it: it must already follow the "VPS pour les nuls" guide.
 *
 * @property int $id
 * @property string $name short free name, shown to people
 * @property string $host address the workflows connect to
 * @property int $hosting_provider_id
 * @property-read HostingProvider $hostingProvider
 * @property string $ssh_host_key the server's public key, one known_hosts line without the host
 * @property bool $hosts_demos offered in the demo form
 * @property bool $hosts_staging
 * @property bool $hosts_production
 * @property int|null $standby_server_id the server that takes its productions over (STANDBY_HOST of /srv/server/.env)
 * @property-read Server|null $standbyServer
 * @property bool|null $reachable whether it answered on its SSH port at the last check, null before the first one
 * @property Carbon|null $reachability_checked_at
 * @property Carbon|null $reachability_changed_at since when it answers, or does not
 * @property string|null $comment free notes of the administrators
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['name', 'host', 'hosting_provider_id', 'ssh_host_key', 'hosts_demos', 'hosts_staging', 'hosts_production', 'standby_server_id', 'comment'])]
class Server extends Model
{
    /** @use HasFactory<ServerFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hosts_demos' => 'boolean',
            'hosts_staging' => 'boolean',
            'hosts_production' => 'boolean',
            'reachable' => 'boolean',
            'reachability_checked_at' => 'datetime',
            'reachability_changed_at' => 'datetime',
        ];
    }

    /**
     * Who rents us the server.
     *
     * @return BelongsTo<HostingProvider, $this>
     */
    public function hostingProvider(): BelongsTo
    {
        return $this->belongsTo(HostingProvider::class);
    }

    /**
     * The server that takes its productions over when it fails, as chosen in
     * Hébergement › Configuration. The server itself reads STANDBY_HOST in its
     * /srv/server/.env, which a person changes there (StandbySetup).
     *
     * @return BelongsTo<Server, $this>
     */
    public function standbyServer(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'standby_server_id');
    }

    /**
     * Whether the last check found the server silent. A server never checked
     * (always the case in local) is not.
     */
    public function isUnreachable(): bool
    {
        return $this->reachable === false;
    }
}
