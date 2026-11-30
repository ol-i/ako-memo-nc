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

class SyncController extends Controller
{

    public function __construct(
        string $appName,
        IRequest $request,
        private IUserSession $userSession,
        private SyncService $syncService,
    ) {
        parent::__construct($appName, $request);
    }

    private function getUserId(): ?string
    {
        $user = $this->userSession->getUser();
        return $user?->getUID();
    }

    /**
     * GET /v1/sync/status
     */
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function status(): DataResponse
    {
        $userId = $this->getUserId();
        if (!$userId) {
            return new DataResponse(['error' => 'unauthorized'], 401);
        }
        return new DataResponse($this->syncService->getStatus($userId));
    }

    /**
     * GET /v1/sync/entities
     * Pull with optional entity_types filter.
     *
     * The Range annotation overrides the Nextcloud dispatcher validation for
     * `limit` (default 1-500) so that values > 1000 are not rejected with
     * HTTP 500 but clamped by the controller to MAX_PULL_LIMIT (see SYNC-013).
     * `max` = PHP_INT_MAX.
     *
     * @param int<1, max> $limit Maximum number of entities (clamped to 1000).
     */
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function entities(
        int $since = 0,
        ?string $after_id = null,
        int $limit = SyncService::MAX_PULL_LIMIT,
        ?string $entity_types = null,
    ): DataResponse {
        $userId = $this->getUserId();
        if (!$userId) {
            return new DataResponse(['error' => 'unauthorized'], 401);
        }

        $limit = max(1, min($limit, SyncService::MAX_PULL_LIMIT));

        $typeFilter = null;
        if ($entity_types !== null && $entity_types !== '') {
            $typeFilter = array_filter(array_map('trim', explode(',', $entity_types)));
        }

        return new DataResponse($this->syncService->pullEntities(
            $userId,
            $since,
            $after_id,
            $limit,
            $typeFilter,
        ));
    }

    /**
     * POST /v1/sync/entities
     * Bulk push with optional session assignment.
     */
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function upload(): DataResponse
    {
        $userId = $this->getUserId();
        if (!$userId) {
            return new DataResponse(['error' => 'unauthorized'], 401);
        }

        $input = json_decode((string) file_get_contents('php://input'), true) ?? [];
        $deviceId = $input['device_id'] ?? null;
        $entities = $input['entities'] ?? [];
        $sessionId = $input['session_id'] ?? null;

        if (!$deviceId || !is_array($entities)) {
            return new DataResponse(['error' => 'missing device_id or entities'], 400);
        }

        $validationError = $this->validateEntities($entities);
        if ($validationError !== null) {
            return new DataResponse(['error' => $validationError], 400);
        }

        if (count($entities) === 0) {
            return new DataResponse([
                'accepted' => 0,
                'conflicts' => 0,
                'rejected' => 0,
                'results' => [],
                'timestamp' => (int) floor(microtime(true) * 1000),
            ]);
        }

        try {
            $result = $this->syncService->pushEntitiesBulk(
                $userId,
                (string) $deviceId,
                $entities,
                $sessionId,
            );
        } catch (\InvalidArgumentException $e) {
            return new DataResponse(['error' => $e->getMessage()], 400);
        } catch (\Throwable) {
            return new DataResponse(['error' => 'database error'], 500);
        }

        return new DataResponse($result);
    }

    /**
     * POST /v1/sync/now
     * Server-side sync for the web client.
     */
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function now(): DataResponse
    {
        $userId = $this->getUserId();
        if (!$userId) {
            return new DataResponse(['error' => 'unauthorized'], 401);
        }

        try {
            $result = $this->syncService->syncNow($userId);
        } catch (\Throwable $e) {
            return new DataResponse(['error' => 'sync failed: ' . $e->getMessage()], 500);
        }

        return new DataResponse($result);
    }

    /**
     * POST /v1/sync/sessions
     * Creates a new sync session.
     */
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function createSession(): DataResponse
    {
        $userId = $this->getUserId();
        if (!$userId) {
            return new DataResponse(['error' => 'unauthorized'], 401);
        }

        $input = json_decode((string) file_get_contents('php://input'), true) ?? [];
        $deviceId = $input['device_id'] ?? null;

        if (!$deviceId) {
            return new DataResponse(['error' => 'missing device_id'], 400);
        }

        $result = $this->syncService->createSession($userId, (string) $deviceId);
        return new DataResponse($result);
    }

    /**
     * POST /v1/sync/sessions/complete
     * Closes a sync session.
     */
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function completeSession(): DataResponse
    {
        $userId = $this->getUserId();
        if (!$userId) {
            return new DataResponse(['error' => 'unauthorized'], 401);
        }

        $input = json_decode((string) file_get_contents('php://input'), true) ?? [];
        $sessionId = $input['session_id'] ?? null;
        $status = $input['status'] ?? null;

        if (!$sessionId || !$status) {
            return new DataResponse(['error' => 'missing session_id or status'], 400);
        }

        if (!in_array($status, ['completed', 'failed', 'cancelled'], true)) {
            return new DataResponse(['error' => 'invalid status'], 400);
        }

        $diagnostics = [
            'pushed_count' => (int)($input['pushed_count'] ?? 0),
            'pulled_count' => (int)($input['pulled_count'] ?? 0),
            'applied_upserts' => (int)($input['applied_upserts'] ?? 0),
            'applied_deletes' => (int)($input['applied_deletes'] ?? 0),
            'applied_skipped' => (int)($input['applied_skipped'] ?? 0),
            'conflicts' => (int)($input['conflicts'] ?? 0),
        ];

        if (isset($input['error'])) {
            $diagnostics['error'] = (string) $input['error'];
        }

        $this->syncService->completeSession($userId, (string) $sessionId, $status, $diagnostics);

        return new DataResponse(['ok' => true]);
    }

    /**
     * GET /v1/sync/sessions
     * Loads the most recent sync sessions.
     */
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function sessions(int $limit = 20): DataResponse
    {
        $userId = $this->getUserId();
        if (!$userId) {
            return new DataResponse(['error' => 'unauthorized'], 401);
        }

        $limit = max(1, min($limit, 100));
        $sessions = $this->syncService->getRecentSessions($userId, $limit);

        return new DataResponse(['sessions' => $sessions]);
    }

    /**
     * @param array<int, mixed> $entities
     */
    private function validateEntities(array $entities): ?string
    {
        foreach ($entities as $idx => $e) {
            if (!is_array($e)) {
                return "invalid entity at index {$idx}";
            }
            $id = $e['id'] ?? null;
            $type = $e['entity_type'] ?? null;
            $deleted = (bool) ($e['deleted'] ?? false);
            if (!is_string($id) || $id === '' || !is_string($type) || $type === '') {
                return "invalid id or entity_type at index {$idx}";
            }
            if (!$deleted) {
                if (!array_key_exists('data', $e)) {
                    return "missing data at index {$idx}";
                }
                if (!is_array($e['data'])) {
                    return "data must be object at index {$idx}";
                }
            }
        }
        return null;
    }
}
