<?php

namespace App\Support;

use App\Exceptions\UserFacing;

/**
 * Server names that an agency types in itself. They have to be on the public
 * internet, so nobody can point us at a machine inside our own network.
 */
final class PublicHost
{
    /**
     * The address to connect to. Use this and not the name, because a name can
     * point somewhere else a moment later.
     *
     * @throws UserFacing
     */
    public static function address(string $host): string
    {
        if (config('travelsetu.allow_private_hosts')) {
            return $host;
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if ($addresses === []) {
            throw new UserFacing("There is no server called {$host}. Check the name for a typing mistake.");
        }
        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
                throw new UserFacing("{$host} is not a server on the public internet.");
            }
        }

        return $addresses[0];
    }
}
