<?php

declare(strict_types=1);

namespace OCA\Akomemo\Controller;

use OCA\Akomemo\Sync\SyncService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\IUserSession;

class DevicesController extends Controller
{
    public function __construct(
        string $appName,
        IRequest $request,
        private IUserSession $userSession,
        private SyncService $syncService,
    ) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function register(): DataResponse
    {
        $user = $this->userSession->getUser();
        if (!$user) {
            return new DataResponse(['error' => 'unauthorized'], 401);
        }

        $input = json_decode((string) file_get_contents('php://input'), true) ?? [];
        $deviceId = (string) ($input['device_id'] ?? '');
        if ($deviceId === '') {
            return new DataResponse(['error' => 'missing device_id'], 400);
        }

        $timestamp = $this->syncService->registerDevice(
            $user->getUID(),
            $deviceId,
            (string) ($input['device_name'] ?? ''),
            (string) ($input['platform'] ?? ''),
            (string) ($input['app_version'] ?? ''),
        );
        return new DataResponse(['ok' => true, 'timestamp' => $timestamp]);
    }
}
