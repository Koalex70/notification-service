<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListSubscriberNotificationsRequest;
use App\Http\Resources\NotificationResource;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

class SubscriberNotificationController extends Controller
{
    public function __construct(
        private readonly NotificationService $notificationService,
    ) {}

    #[OA\Get(
        path: '/api/v1/subscribers/{subscriberId}/notifications',
        operationId: 'listSubscriberNotifications',
        description: 'Возвращает список уведомлений подписчика с пагинацией и опциональным фильтром по статусу.',
        summary: 'Статусы уведомлений подписчика',
        tags: ['Notifications'],
        parameters: [
            new OA\Parameter(
                name: 'subscriberId',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'string', example: 'user-1'),
            ),
            new OA\Parameter(
                name: 'status',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'string', enum: ['queued', 'sent', 'delivered', 'dropped']),
            ),
            new OA\Parameter(
                name: 'page',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer', minimum: 1, default: 1),
            ),
            new OA\Parameter(
                name: 'per_page',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 20),
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Список уведомлений',
                content: new OA\JsonContent(ref: '#/components/schemas/SubscriberNotificationsResponse'),
            ),
            new OA\Response(
                response: 422,
                description: 'Ошибка валидации',
                content: new OA\JsonContent(ref: '#/components/schemas/ValidationError'),
            ),
        ],
    )]
    public function index(string $subscriberId, ListSubscriberNotificationsRequest $request): JsonResponse
    {
        $paginator = $this->notificationService->listForSubscriber(
            $subscriberId,
            $request->enum('status', NotificationStatus::class),
            $request->integer('per_page', 20),
        );

        return response()->json([
            'data' => NotificationResource::collection($paginator->items())->resolve(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}
