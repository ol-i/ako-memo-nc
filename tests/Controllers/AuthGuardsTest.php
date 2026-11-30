<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use OCA\Akomemo\Controller\SyncController;
use OCA\Akomemo\Controller\DevicesController;
use OCA\Akomemo\Sync\SyncService;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\AppFramework\Http\DataResponse;

final class AuthGuardsTest extends TestCase
{
    private function unauthorizedUserSession(): IUserSession
    {
        $userSession = $this->createMock(IUserSession::class);
        $userSession->method('getUser')->willReturn(null);
        return $userSession;
    }

    /**
     * SyncService is never called in the unauthorized paths, so a simple
     * mock is sufficient (createMock does not call the constructor).
     */
    private function syncService(): SyncService
    {
        return $this->createMock(SyncService::class);
    }

    public function testSyncStatusUnauthorized(): void
    {
        $c = new SyncController('akomemo', $this->createMock(IRequest::class), $this->unauthorizedUserSession(), $this->syncService());
        $resp = $c->status();
        $this->assertInstanceOf(DataResponse::class, $resp);
        $this->assertSame(401, $resp->getStatus());
    }

    public function testSyncEntitiesUnauthorized(): void
    {
        $c = new SyncController('akomemo', $this->createMock(IRequest::class), $this->unauthorizedUserSession(), $this->syncService());
        $resp = $c->entities();
        $this->assertInstanceOf(DataResponse::class, $resp);
        $this->assertSame(401, $resp->getStatus());
    }

    public function testSyncUploadUnauthorized(): void
    {
        $c = new SyncController('akomemo', $this->createMock(IRequest::class), $this->unauthorizedUserSession(), $this->syncService());
        $resp = $c->upload();
        $this->assertInstanceOf(DataResponse::class, $resp);
        $this->assertSame(401, $resp->getStatus());
    }

    public function testDevicesRegisterUnauthorized(): void
    {
        $c = new DevicesController('akomemo', $this->createMock(IRequest::class), $this->unauthorizedUserSession(), $this->syncService());
        $resp = $c->register();
        $this->assertInstanceOf(DataResponse::class, $resp);
        $this->assertSame(401, $resp->getStatus());
    }
}
