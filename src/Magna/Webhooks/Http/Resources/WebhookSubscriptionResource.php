<?php

declare(strict_types=1);

namespace Magna\Webhooks\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Magna\Webhooks\WebhookSubscription;

/**
 * @mixin WebhookSubscription
 */
class WebhookSubscriptionResource extends JsonResource
{
    private bool $revealSecret = false;

    /**
     * Include the signing secret. Only the create and rotate responses call
     * this: the secret is shown once, never on a read.
     */
    public function withSecret(): static
    {
        $this->revealSecret = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url,
            ...($this->revealSecret ? ['secret' => $this->secret] : []),
            'events' => $this->events,
            'active' => $this->active,
            'description' => $this->description,
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
