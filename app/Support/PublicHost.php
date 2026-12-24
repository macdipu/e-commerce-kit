<?php

namespace App\Support;

/** Looks up a website name typed by staff, so the server never calls itself or its private network. */
class PublicHost
{
    /** A public IPv4 address of this website, or null when it has none or any of them is private. */
    public function ip(string $host): ?string
    {
        $ips = gethostbynamel($host) ?: [];
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) === false) {
                return null;
            }
        }

        return $ips[0] ?? null;
    }
}
