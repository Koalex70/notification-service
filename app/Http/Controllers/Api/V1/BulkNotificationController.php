<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkNotificationRequest;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;

class BulkNotificationController extends Controller
{
    public function __construct(
        private readonly NotificationService $notificationService,
    ) {}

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
