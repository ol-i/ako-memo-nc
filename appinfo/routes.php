<?php

declare(strict_types=1);

return [
    'routes' => [
        // Sync-API (LMW-Protokoll, Bulk + Sessions)
        ['name' => 'sync#status', 'url' => '/v1/sync/status', 'verb' => 'GET'],
        ['name' => 'sync#entities', 'url' => '/v1/sync/entities', 'verb' => 'GET'],
        ['name' => 'sync#upload', 'url' => '/v1/sync/entities', 'verb' => 'POST'],
        ['name' => 'sync#now', 'url' => '/v1/sync/now', 'verb' => 'POST'],
        ['name' => 'sync#createSession', 'url' => '/v1/sync/sessions', 'verb' => 'POST'],
        ['name' => 'sync#completeSession', 'url' => '/v1/sync/sessions/complete', 'verb' => 'POST'],
        ['name' => 'sync#sessions', 'url' => '/v1/sync/sessions', 'verb' => 'GET'],
        ['name' => 'devices#register', 'url' => '/v1/sync/devices/register', 'verb' => 'POST'],
    ],
];
