<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkNotificationRequest;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

class BulkNotificationController extends Controller
{
    public function __construct(
        private readonly NotificationService $notificationService,
    ) {}

    #[OA\Post(
        path: '/api/v1/notifications/bulk',
        operationId: 'createBulkNotifications',
        description: 'Создаёт bulk-запрос и ставит уведомления в очередь RabbitMQ. Заголовок Idempotency-Key обязателен.',
        summary: 'Массовая отправка уведомлений',
        tags: ['Notifications'],
        parameters: [
            new OA\Parameter(
                name: 'Idempotency-Key',
                description: 'Уникальный ключ запроса (UUID). Повтор с тем же ключом вернёт тот же ответ со статусом 200.',
                in: 'header',
                required: true,
                schema: new OA\Schema(type: 'string', maxLength: 255, example: '550e8400-e29b-41d4-a716-446655440000'),
            ),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/BulkNotificationRequest'),
        ),
        responses: [
            new OA\Response(
                response: 202,
                description: 'Запрос принят, уведомления поставлены в очередь',
                content: new OA\JsonContent(ref: '#/components/schemas/BulkNotificationResponse'),
            ),
            new OA\Response(
                response: 200,
                description: 'Повторный запрос с тем же Idempotency-Key (из кэша или БД)',
                content: new OA\JsonContent(ref: '#/components/schemas/BulkNotificationResponse'),
            ),
            new OA\Response(
                response: 409,
                description: 'Конфликт идемпотентности — параллельный запрос с тем же ключом ещё обрабатывается',
            ),
            new OA\Response(
                response: 422,
                description: 'Ошибка валидации',
                content: new OA\JsonContent(ref: '#/components/schemas/ValidationError'),
            ),
        ],
    )]
    public function store(BulkNotificationRequest $request): JsonResponse
    {
        $result = $this->notificationService->createBulk(
            $request->validated('idempotency_key'),
            [
                'channel' => $request->enum('channel', NotificationChannel::class),
                'priority' => $request->enum('priority', NotificationPriority::class),
                'message' => $request->validated('message'),
                'subscriber_ids' => $request->validated('subscriber_ids'),
            ],
        );

        $status = $result['created'] ? 202 : 200;

        return response()->json([
            'bulk_request_id' => $result['bulk_request_id'],
            'notifications_queued' => $result['notifications_queued'],
        ], $status);
    }
}
