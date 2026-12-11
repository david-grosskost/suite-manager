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
 * @property string $name short name, as in the server repository (vps-ovh)
 * @property string $host address the workflows connect to
 * @property int $hosting_provider_id
 * @property-read HostingProvider $hostingProvider
 * @property string $ssh_host_key the server's public key, one known_hosts line without the host
 * @property bool $hosts_demos offered in the demo form
 * @property bool $hosts_staging
 * @property bool $hosts_production
 * @property string|null $comment free notes of the administrators
 * @property Carbon|null $retired_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['name', 'host', 'hosting_provider_id', 'ssh_host_key', 'hosts_demos', 'hosts_staging', 'hosts_production', 'comment'])]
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
            'retired_at' => 'datetime',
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
     * Whether the server is in service (not retired by an administrator).
     */
    public function isActive(): bool
    {
        return $this->retired_at === null;
    }
}
