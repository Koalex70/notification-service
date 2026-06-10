<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'BulkNotificationRequest',
    required: ['channel', 'priority', 'message', 'subscriber_ids'],
    properties: [
        new OA\Property(property: 'channel', type: 'string', enum: ['sms', 'email'], example: 'sms'),
        new OA\Property(property: 'priority', type: 'string', enum: ['transactional', 'marketing'], example: 'transactional'),
        new OA\Property(property: 'message', type: 'string', maxLength: 10000, example: 'Your code is 1234'),
        new OA\Property(
            property: 'subscriber_ids',
            type: 'array',
            items: new OA\Items(type: 'string', maxLength: 255),
            minItems: 1,
            maxItems: 1000,
            example: ['user-1', 'user-2'],
        ),
    ],
)]
#[OA\Schema(
    schema: 'BulkNotificationResponse',
    properties: [
        new OA\Property(property: 'bulk_request_id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'notifications_queued', type: 'integer', example: 2),
    ],
)]
#[OA\Schema(
    schema: 'Notification',
    properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'channel', type: 'string', enum: ['sms', 'email']),
        new OA\Property(property: 'message', type: 'string'),
        new OA\Property(property: 'priority', type: 'string', enum: ['transactional', 'marketing']),
        new OA\Property(property: 'status', type: 'string', enum: ['queued', 'sent', 'delivered', 'dropped']),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'sent_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'delivered_at', type: 'string', format: 'date-time', nullable: true),
    ],
)]
#[OA\Schema(
    schema: 'SubscriberNotificationsResponse',
    properties: [
        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Notification')),
        new OA\Property(
            property: 'meta',
            properties: [
                new OA\Property(property: 'current_page', type: 'integer', example: 1),
                new OA\Property(property: 'total', type: 'integer', example: 10),
            ],
            type: 'object',
        ),
    ],
)]
#[OA\Schema(
    schema: 'ValidationError',
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'The Idempotency-Key header is required.'),
        new OA\Property(property: 'errors', type: 'object', additionalProperties: new OA\AdditionalProperties(
            type: 'array',
            items: new OA\Items(type: 'string'),
        )),
    ],
)]
class Schemas
{
}
