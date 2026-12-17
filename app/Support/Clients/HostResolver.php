<?php

namespace App\Support\Clients;

/**
 * The IPv4 addresses of a host name, from the DNS: a client's DEPLOY_HOST is a
 * name, while a server may be recorded by its address. Bound to a fake in the
 * tests.
 */
class HostResolver
{
    /**
     * @return list<string> none when the name does not resolve (or is already an address)
     */
    public function addresses(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [];
        }

        $addresses = gethostbynamel($host);

        return $addresses === false ? [] : $addresses;
    }
}
