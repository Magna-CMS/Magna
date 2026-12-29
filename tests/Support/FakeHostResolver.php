<?php

declare(strict_types=1);

namespace Tests\Support;

use Magna\Webhooks\Support\HostResolver;

/**
 * Answers webhook host lookups from a fixed table, without touching DNS.
 *
 * A real lookup makes any test that saves or dispatches a webhook depend on the
 * machine's network and on DNS being fast enough under a full-suite run, which
 * showed up as an intermittent 422 ("host could not be resolved") in
 * WebhooksTest. Hosts default to a public address so the SSRF guard's range
 * checks pass; map a host to an empty list to make it unresolvable.
 */
final class FakeHostResolver implements HostResolver
{
    /** @param array<string, list<string>> $hosts Host => addresses it resolves to. */
    public function __construct(
        private array $hosts = [],
        private readonly string $default = '93.184.216.34',
    ) {}

    /** @param list<string> $ips An empty list makes the host unresolvable. */
    public function map(string $host, array $ips): self
    {
        $this->hosts[$host] = $ips;

        return $this;
    }

    /** @return list<string> */
    public function resolve(string $host): array
    {
        return $this->hosts[$host] ?? [$this->default];
    }
}
