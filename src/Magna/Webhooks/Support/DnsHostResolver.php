<?php

declare(strict_types=1);

namespace Magna\Webhooks\Support;

/** Resolves A and AAAA records through the host's real DNS resolver. */
final class DnsHostResolver implements HostResolver
{
    /** @return list<string> */
    public function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if ($records === false) {
            return [];
        }

        $ips = [];
        foreach ($records as $record) {
            if (isset($record['ip']) && is_string($record['ip'])) {
                $ips[] = $record['ip'];
            } elseif (isset($record['ipv6']) && is_string($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return $ips;
    }
}
