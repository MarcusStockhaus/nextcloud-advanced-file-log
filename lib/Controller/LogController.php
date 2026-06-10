<?php

declare(strict_types=1);

namespace OCA\AdvancedFileLog\Controller;

use OCA\AdvancedFileLog\Db\FileAccessLogMapper;
use OCA\AdvancedFileLog\Service\LogService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

class LogController extends OCSController {

	public function __construct(
		string $appName,
		IRequest $request,
		private FileAccessLogMapper $mapper,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
		private LogService $logService,
	) {
		parent::__construct($appName, $request);
	}

	private function checkAdmin(): bool {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}
		return $this->groupManager->isAdmin($user->getUID());
	}

	private function forbidden(): DataResponse {
		return new DataResponse([], Http::STATUS_FORBIDDEN);
	}

	#[NoCSRFRequired]
	#[NoAdminRequired]
	public function getLogs(): DataResponse {
		if (!$this->checkAdmin()) {
			return $this->forbidden();
		}
		$limit = min((int)($this->request->getParam('limit') ?? 50), 200);
		$offset = (int)($this->request->getParam('offset') ?? 0);
		$actionsRaw = $this->request->getParam('actions') ?: '';
		$actions = $actionsRaw ? array_values(array_filter(explode(',', $actionsRaw))) : [];
		$clientsRaw = $this->request->getParam('clients') ?: '';
		$clients = $clientsRaw ? array_values(array_filter(explode(',', $clientsRaw))) : [];
		$userId = $this->request->getParam('user_id') ?: null;
		$dateFrom = $this->request->getParam('date_from') ? (int)$this->request->getParam('date_from') : null;
		$dateTo = $this->request->getParam('date_to') ? (int)$this->request->getParam('date_to') : null;
		$filePath = $this->request->getParam('file_path') ?: null;
		$fileName = (!$filePath) ? ($this->request->getParam('file_name') ?: null) : null;
		$sortCol  = $this->request->getParam('sort_col') ?: 'timestamp';
		$sortDir  = $this->request->getParam('sort_dir') ?: 'desc';

		$logs = $this->mapper->findAll($limit, $offset, $actions, $clients, $userId, $dateFrom, $dateTo, $filePath, $fileName, $sortCol, $sortDir);
		$total = $this->mapper->countAll($actions, $clients, $userId, $dateFrom, $dateTo, $filePath, $fileName);

		return new DataResponse([
			'logs' => array_map([$this, 'serializeLog'], $logs),
			'total' => $total,
		]);
	}

	#[NoCSRFRequired]
	#[NoAdminRequired]
	public function getLogsByFile(int $fileId): DataResponse {
		if (!$this->checkAdmin()) {
			return $this->forbidden();
		}
		$limit = min((int)($this->request->getParam('limit') ?? 50), 200);
		$offset = (int)($this->request->getParam('offset') ?? 0);

		$logs = $this->mapper->findByFileId($fileId, $limit, $offset);
		$total = $this->mapper->countByFileId($fileId);

		return new DataResponse([
			'logs' => array_map([$this, 'serializeLog'], $logs),
			'total' => $total,
			'file_id' => $fileId,
		]);
	}

	#[NoCSRFRequired]
	#[NoAdminRequired]
	public function getLogsByUser(string $userId): DataResponse {
		if (!$this->checkAdmin()) {
			return $this->forbidden();
		}
		$limit = min((int)($this->request->getParam('limit') ?? 50), 200);
		$offset = (int)($this->request->getParam('offset') ?? 0);

		$logs = $this->mapper->findByUserId($userId, $limit, $offset);
		$total = $this->mapper->countByUserId($userId);

		return new DataResponse([
			'logs' => array_map([$this, 'serializeLog'], $logs),
			'total' => $total,
			'user_id' => $userId,
		]);
	}

	#[NoCSRFRequired]
	#[NoAdminRequired]
	public function getStats(): DataResponse {
		if (!$this->checkAdmin()) {
			return $this->forbidden();
		}
		$since30 = time() - (30 * 86400);

		return new DataResponse([
			'total_accesses' => $this->mapper->countAll(),
			'top_files' => $this->mapper->getTopFiles(10, $since30),
			'top_users' => $this->mapper->getTopUsers(10),
			'daily_stats' => $this->mapper->getDailyStats(30),
		]);
	}

	#[NoCSRFRequired]
	#[NoAdminRequired]
	public function logView(): DataResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataResponse([], Http::STATUS_UNAUTHORIZED);
		}
		$fileId   = (int)($this->request->getParam('fileId') ?? 0);
		$fileName = (string)($this->request->getParam('fileName') ?? '');
		$filePath = (string)($this->request->getParam('filePath') ?? '');
		$action   = $this->request->getParam('action') ?? 'preview';

		if ($fileName === '') {
			return new DataResponse(['error' => 'missing params'], Http::STATUS_BAD_REQUEST);
		}

		$allowedActions = ['preview', 'download', 'direct_download'];
		if (!in_array($action, $allowedActions, true)) {
			$action = 'preview';
		}

		try {
			$this->logService->logViewFromBrowser($fileId, $filePath ?: $fileName, $fileName);
			return new DataResponse(['logged' => true]);
		} catch (\Throwable $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	#[NoCSRFRequired]
	#[NoAdminRequired]
	public function getUsers(): DataResponse {
		if (!$this->checkAdmin()) {
			return $this->forbidden();
		}
		return new DataResponse([
			'users' => $this->mapper->getDistinctUsers(),
		]);
	}

	#[NoCSRFRequired]
	#[NoAdminRequired]
	public function getFiles(): DataResponse {
		if (!$this->checkAdmin()) {
			return $this->forbidden();
		}
		return new DataResponse([
			'files' => $this->mapper->getDistinctFiles(),
		]);
	}

	private function serializeLog(\OCA\AdvancedFileLog\Db\FileAccessLog $log): array {
		return [
			'id' => $log->getId(),
			'file_id' => $log->getFileId(),
			'file_path' => $log->getFilePath(),
			'file_name' => $log->getFileName(),
			'user_id' => $log->getUserId(),
			'display_name' => $log->getDisplayName(),
			'action' => $log->getEventAction(),
			'client_type' => $log->getClientType(),
			'user_agent' => $log->getUserAgent(),
			'ip_address' => $log->getIpAddress(),
			'timestamp' => $log->getTimestamp(),
			'share_token' => $log->getShareToken(),
		];
	}
}
