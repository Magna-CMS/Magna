<?php

declare(strict_types=1);

namespace Magna\Webhooks\Support;

/**
 * Resolves a webhook host to its addresses for {@see WebhookUrlGuard}.
 *
 * Abstracted behind an interface so the SSRF guard can be exercised without
 * touching the network. A live lookup makes every test that saves or dispatches
 * a webhook depend on the machine having working DNS *and* on the resolver
 * answering quickly enough under the load of a full suite run — which is how
 * `example.com` intermittently started failing validation with a 422.
 *
 * Swapping the resolver in a test does not weaken the guard: the range checks
 * in WebhookUrlGuard still run against whatever addresses come back, and a
 * resolver that returns nothing still fails closed.
 */
interface HostResolver
{
    /**
     * Every address the host resolves to.
     *
     * @return list<string> Empty when the host does not resolve; callers must
     *                      fail closed on an empty list rather than allowing
     *                      an unresolvable host through.
     */
    public function resolve(string $host): array;
}
