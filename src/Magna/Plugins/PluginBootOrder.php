<?php

declare(strict_types=1);

namespace Magna\Plugins;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Magna\Plugins\Exceptions\DependencyException;
use Throwable;

/**
 * Works out the order enabled plugins register and boot in. Extracted from
 * PluginManager (per the collaborator pattern): boot ordering is its own
 * concern, and unlike enable() it must never refuse. enable() already
 * validates the dependency graph, so a failure here means on-disk state
 * drifted (e.g. a dependency was disabled by hand) — fall back to a stable
 * name order rather than bricking the panel, and let the manager's
 * per-plugin guards auto-disable anything that then fails to boot.
 */
class PluginBootOrder
{
    public function __construct(private readonly DependencyResolver $dependencies) {}

    /**
     * @param  Collection<string, PluginRecord>  $records
     * @return list<string>
     */
    public function resolve(Collection $records): array
    {
        $manifests = [];
        foreach ($records as $name => $record) {
            try {
                $manifests[$name] = Manifest::fromArray($record->manifest);
            } catch (Throwable) {
                // Skip — the register() pass will auto-disable it.
            }
        }

        try {
            $order = $this->dependencies->resolveBootOrder($manifests);
        } catch (DependencyException $e) {
            Log::error('Plugin dependency resolution failed; booting in name order. '.$e->getMessage());
            $order = array_keys($manifests);
            sort($order);
        }

        // Append any record whose manifest failed to parse so the register()
        // pass still runs (and auto-disables it).
        foreach ($records as $name => $record) {
            if (! in_array($name, $order, true)) {
                $order[] = $name;
            }
        }

        return $order;
    }
}
