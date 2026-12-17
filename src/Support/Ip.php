<?php

namespace BlazingSun\Gdpr\Support;

/** Data minimisation (spec §1): IPv4 last octet zeroed, IPv6 last 80 bits zeroed. */
final class Ip
{
    public static function anonymise(?string $ip): ?string
    {
        if ($ip === null || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }
        $packed = inet_pton($ip);
        $keepBytes = strlen($packed) === 4 ? 3 : 6;
        $masked = substr($packed, 0, $keepBytes).str_repeat("\0", strlen($packed) - $keepBytes);

        return inet_ntop($masked);
    }

    /** Rate-limit client key: an IPv6 subscriber usually holds a whole /64, so the /64 counts as one client. */
    public static function limiterKey(?string $ip): string
    {
        $packed = $ip === null || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false ? false : inet_pton($ip);
        // IPv4-mapped (::ffff:a.b.c.d) addresses are single IPv4 clients.
        if ($packed === false || str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            return (string) $ip;
        }

        return inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }
}
