<?php

namespace App\Services;

use App\Enums\NotificationStatus;
use App\Jobs\SendNotificationJob;
use App\Models\BulkRequest;
use App\Models\Notification;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NotificationService
{
    
    public function createBulk(string $idempotencyKey, array $data): array
    {
        $existing = BulkRequest::query()
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return [
                'bulk_request_id' => $existing->id,
                'notifications_queued' => $existing->notifications()->count(),
                'created' => false,
            ];
        }

        return DB::transaction(function () use ($idempotencyKey, $data) {
            $bulkRequest = BulkRequest::query()->create([
                'idempotency_key' => $idempotencyKey,
                'channel' => $data['channel'],
                'priority' => $data['priority'],
                'message' => $data['message'],
            ]);

            $notifications = collect($data['subscriber_ids'])->map(fn (string $subscriberId) => [
                'id' => (string) Str::uuid(),
                'bulk_request_id' => $bulkRequest->id,
                'subscriber_id' => $subscriberId,
                'channel' => $data['channel']->value,
                'message' => $data['message'],
                'priority' => $data['priority']->value,
                'status' => NotificationStatus::Queued->value,
                'created_at' => now(),
                'updated_at' => now(),
            ])->all();

            Notification::query()->insert($notifications);

            $notificationIds = array_column($notifications, 'id');

            DB::afterCommit(function () use ($notificationIds, $data): void {
                foreach ($notificationIds as $notificationId) {
                    SendNotificationJob::dispatch($notificationId, $data['priority']);
                }
            });

            return [
                'bulk_request_id' => $bulkRequest->id,
                'notifications_queued' => count($notifications),
                'created' => true,
            ];
        });
    }

    public function listForSubscriber(
        string $subscriberId,
        ?NotificationStatus $status = null,
        int $perPage = 20,
    ): LengthAwarePaginator {
        return Notification::query()
            ->where('subscriber_id', $subscriberId)
            ->when($status !== null, fn ($query) => $query->where('status', $status->value))
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }
}
