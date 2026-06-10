<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    title: 'Notification Service API',
    description: 'Микросервис массовой отправки SMS и Email уведомлений с очередями RabbitMQ, идемпотентностью и приоритетами.',
)]
#[OA\Server(
    url: 'http://localhost:8000',
    description: 'Локальный Docker (docker compose up)',
)]
#[OA\Tag(name: 'Notifications', description: 'Массовая отправка и статусы уведомлений')]
class OpenApiSpec
{
}
