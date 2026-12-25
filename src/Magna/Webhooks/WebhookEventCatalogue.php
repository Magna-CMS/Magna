<?php

declare(strict_types=1);

namespace Magna\Webhooks;

use Magna\Contracts\RegistersWebhookEvents;
use Magna\Management\Controllers\WebhookController;
use Magna\Plugins\PluginManager;

/**
 * Every event key a subscription may name: the core events plus whatever the
 * enabled plugins declare through RegistersWebhookEvents. A key outside this
 * list can never fire, so accepting one only stores a subscription that
 * silently does nothing.
 */
final class WebhookEventCatalogue
{
    public function __construct(private readonly PluginManager $plugins) {}

    /** @return list<string> */
    public function keys(): array
    {
        $keys = WebhookController::CORE_EVENTS;

        foreach ($this->plugins->getEnabled() as $plugin) {
            if ($plugin instanceof RegistersWebhookEvents) {
                foreach ($plugin->webhookEvents() as $key) {
                    $keys[] = $key;
                }
            }
        }

        return array_values(array_unique($keys));
    }
}
