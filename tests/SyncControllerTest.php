<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use OCA\Akomemo\Controller\SyncController;
use OCA\Akomemo\Sync\SyncService;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\AppFramework\Http\DataResponse;

final class SyncControllerTest extends TestCase
{
    public function testStatusUnauthorized(): void
    {
        $userSession = $this->createMock(IUserSession::class);
        $userSession->method('getUser')->willReturn(null);

        $controller = new SyncController(
            'akomemo',
            $this->createMock(IRequest::class),
            $userSession,
            $this->createMock(SyncService::class),
        );

        $resp = $controller->status();

        $this->assertInstanceOf(DataResponse::class, $resp);
        $this->assertSame(401, $resp->getStatus());
    }
}
