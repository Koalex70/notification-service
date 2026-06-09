<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListSubscriberNotificationsRequest;
use App\Http\Resources\NotificationResource;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;

class SubscriberNotificationController extends Controller
{
    public function __construct(
        private readonly NotificationService $notificationService,
    ) {}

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
