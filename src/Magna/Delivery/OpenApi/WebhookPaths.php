<?php

declare(strict_types=1);

namespace Magna\Delivery\OpenApi;

/**
 * The Management API's webhook operations in the OpenAPI document, split out
 * of ManagementPaths so that class keeps to its pinned size.
 */
final class WebhookPaths
{
    private const TAG = 'Management — Webhooks';

    /**
     * @return array<string, mixed>
     */
    public function paths(): array
    {
        return [
            '/api/v1/manage/webhooks' => [
                'get' => ResponseShapes::operation(
                    'manage_webhooks_list',
                    'List webhook subscriptions',
                    self::TAG,
                    ResponseShapes::guarded(['200' => 'OK']),
                ),
                'post' => ResponseShapes::operation(
                    'manage_webhooks_create',
                    'Create a webhook subscription',
                    self::TAG,
                    ResponseShapes::guarded(['201' => 'Created'], ['422' => 'Validation error']),
                    requestBody: ResponseShapes::jsonBody([
                        'type' => 'object',
                        'properties' => [
                            'url' => ['type' => 'string', 'format' => 'uri'],
                            'events' => ['type' => 'array', 'items' => ['type' => 'string']],
                            'description' => ['type' => 'string', 'nullable' => true],
                        ],
                        'required' => ['url', 'events'],
                    ]),
                ),
            ],
            '/api/v1/manage/webhooks/{webhook}' => [
                'get' => ResponseShapes::operation(
                    'manage_webhooks_show',
                    'Get a webhook subscription',
                    self::TAG,
                    ResponseShapes::guarded(['200' => 'OK'], ['404' => 'Not found']),
                    parameters: [ResponseShapes::pathParam('webhook')],
                ),
                'put' => ResponseShapes::operation(
                    'manage_webhooks_update',
                    'Update a webhook subscription',
                    self::TAG,
                    ResponseShapes::guarded(['200' => 'OK'], ['404' => 'Not found']),
                    parameters: [ResponseShapes::pathParam('webhook')],
                    requestBody: ResponseShapes::jsonBody(['type' => 'object']),
                ),
                'delete' => ResponseShapes::operation(
                    'manage_webhooks_delete',
                    'Delete a webhook subscription',
                    self::TAG,
                    ResponseShapes::guarded(['204' => 'Deleted'], ['404' => 'Not found']),
                    parameters: [ResponseShapes::pathParam('webhook')],
                ),
            ],
            '/api/v1/manage/webhooks/{webhook}/rotate-secret' => [
                'post' => ResponseShapes::operation(
                    'manage_webhooks_rotate_secret',
                    'Rotate the signing secret (returned once)',
                    self::TAG,
                    ResponseShapes::guarded(['200' => 'OK'], ['404' => 'Not found']),
                    parameters: [ResponseShapes::pathParam('webhook')],
                ),
            ],
            '/api/v1/manage/webhooks/{webhook}/deliveries' => [
                'get' => ResponseShapes::operation(
                    'manage_webhook_deliveries_list',
                    'List deliveries for a webhook',
                    self::TAG,
                    ResponseShapes::guarded(['200' => 'OK'], ['404' => 'Not found']),
                    parameters: [ResponseShapes::pathParam('webhook'), ResponseShapes::perPageParam()],
                ),
            ],
            '/api/v1/manage/webhooks/{webhook}/deliveries/{delivery}/retry' => [
                'post' => ResponseShapes::operation(
                    'manage_webhook_delivery_retry',
                    'Retry a failed webhook delivery',
                    self::TAG,
                    ResponseShapes::guarded(['200' => 'Re-queued'], ['404' => 'Not found', '422' => 'Already delivered']),
                    parameters: [ResponseShapes::pathParam('webhook'), ResponseShapes::pathParam('delivery')],
                ),
            ],
        ];
    }
}
