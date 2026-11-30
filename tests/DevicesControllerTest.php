<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use OCA\Akomemo\Controller\DevicesController;
use OCA\Akomemo\Sync\SyncService;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\AppFramework\Http\DataResponse;

final class DevicesControllerTest extends TestCase
{
    public function testRegisterMissingDeviceId(): void
    {
        $request = $this->createMock(IRequest::class);

        $userSession = $this->createMock(IUserSession::class);
        $userSession->method('getUser')->willReturn(new class {
            public function getUID()
            {
                return 'u1';
            }
        });

        $controller = new DevicesController(
            'akomemo',
            $request,
            $userSession,
            $this->createMock(SyncService::class),
        );

        // php://input is empty here -> no device_id -> 400.
        $resp = $controller->register();

        $this->assertInstanceOf(DataResponse::class, $resp);
        $this->assertSame(400, $resp->getStatus());
    }
}
