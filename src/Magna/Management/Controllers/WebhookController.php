<?php

declare(strict_types=1);

namespace Magna\Management\Controllers;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Magna\Audit\AuditLog;
use Magna\Webhooks\Http\Resources\WebhookSubscriptionResource;
use Magna\Webhooks\Support\NotPrivateUrlRule;
use Magna\Webhooks\WebhookEventCatalogue;
use Magna\Webhooks\WebhookSubscription;
use Symfony\Component\HttpFoundation\Response;

class WebhookController extends ManagementController
{
    public function __construct(private readonly WebhookEventCatalogue $catalogue) {}

    /** All event keys the system can emit (core + any plugin-registered). */
    public const CORE_EVENTS = [
        'entry.created',
        'entry.published',
        'entry.updated',
        'entry.unpublished',
        'entry.deleted',
        'media.created',
        'media.deleted',
    ];

    public function index(): JsonResponse
    {
        Gate::authorize('webhooks.manage');

        /** @var Collection<int, WebhookSubscription> $subs */
        $subs = WebhookSubscription::query()->orderByDesc('created_at')->get();

        return response()->json([
            'data' => WebhookSubscriptionResource::collection($subs),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('webhooks.manage');

        $validated = $request->validate([
            'url' => ['required', 'url', 'max:2048', new NotPrivateUrlRule],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['required', 'string', Rule::in($this->catalogue->keys())],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $sub = WebhookSubscription::create([
            'url' => $validated['url'],
            'secret' => Str::random(32),
            'events' => $validated['events'],
            'description' => $validated['description'] ?? null,
            'active' => true,
        ]);

        $this->audit($request, 'webhooks.created', $sub, after: $this->auditShape($sub));

        return response()->json(['data' => WebhookSubscriptionResource::make($sub)->withSecret()], 201);
    }

    public function show(string $webhook): JsonResponse
    {
        Gate::authorize('webhooks.manage');

        $sub = $this->findOrFail(WebhookSubscription::query(), $webhook, 'Webhook');

        return response()->json(['data' => WebhookSubscriptionResource::make($sub)]);
    }

    public function update(Request $request, string $webhook): JsonResponse
    {
        Gate::authorize('webhooks.manage');

        $sub = $this->findOrFail(WebhookSubscription::query(), $webhook, 'Webhook');

        $validated = $request->validate([
            'url' => ['sometimes', 'url', 'max:2048', new NotPrivateUrlRule],
            'events' => ['sometimes', 'array', 'min:1'],
            'events.*' => ['required', 'string', Rule::in($this->catalogue->keys())],
            'active' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $before = $this->auditShape($sub);
        $sub->fill($validated);
        $sub->save();

        $this->audit($request, 'webhooks.updated', $sub, $before, $this->auditShape($sub));

        return response()->json(['data' => WebhookSubscriptionResource::make($sub)]);
    }

    public function destroy(Request $request, string $webhook): Response
    {
        Gate::authorize('webhooks.manage');

        $sub = $this->findOrFail(WebhookSubscription::query(), $webhook, 'Webhook');
        $before = $this->auditShape($sub);

        $sub->delete();

        $this->audit($request, 'webhooks.deleted', $sub, before: $before);

        return response()->noContent();
    }

    /** Issue a new signing secret. It is returned here once and never again. */
    public function rotateSecret(Request $request, string $webhook): JsonResponse
    {
        Gate::authorize('webhooks.manage');

        $sub = $this->findOrFail(WebhookSubscription::query(), $webhook, 'Webhook');

        $sub->forceFill(['secret' => Str::random(32)])->save();

        $this->audit($request, 'webhooks.secret_rotated', $sub);

        return response()->json(['data' => WebhookSubscriptionResource::make($sub)->withSecret()]);
    }

    /**
     * The audit-safe view of a subscription: never the signing secret.
     *
     * @return array<string, mixed>
     */
    private function auditShape(WebhookSubscription $sub): array
    {
        return [
            'url' => $sub->url,
            'events' => $sub->events,
            'active' => $sub->active,
            'description' => $sub->description,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(Request $request, string $action, WebhookSubscription $sub, ?array $before = null, ?array $after = null): void
    {
        AuditLog::record(
            action: $action,
            actorId: $this->actorId(),
            ip: $request->ip(),
            subject: $sub,
            before: $before,
            after: $after,
        );
    }
}
