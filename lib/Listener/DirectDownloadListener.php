<?php

declare(strict_types=1);

namespace OCA\AdvancedFileLog\Listener;

use OCA\AdvancedFileLog\Db\FileAccessLog;
use OCA\AdvancedFileLog\Service\LogService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\BeforeDirectFileDownloadEvent;
use OCP\Files\IRootFolder;
use OCP\IUserSession;

/** @template-implements IEventListener<BeforeDirectFileDownloadEvent> */
class DirectDownloadListener implements IEventListener {

	public function __construct(
		private LogService $logService,
		private IRootFolder $rootFolder,
		private IUserSession $userSession,
	) {
	}

	public function handle(Event $event): void {
		if (!($event instanceof BeforeDirectFileDownloadEvent)) {
			return;
		}

		$path = $event->getPath();

		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return;
			}

			$userFolder = $this->rootFolder->getUserFolder($user->getUID());
			$nodes = $userFolder->getById((int)basename($path));

			if (!empty($nodes)) {
				$node = $nodes[0];
				$fileId = $node->getId();
				if ($fileId !== null) {
					$this->logService->logAccess((int)$fileId, $node->getPath(), FileAccessLog::ACTION_DIRECT_DOWNLOAD);
					return;
				}
			}

			// Fallback: log with path only, no fileId lookup
			$this->logService->logAccess(0, $path, FileAccessLog::ACTION_DIRECT_DOWNLOAD);
		} catch (\Throwable) {
			// Never break the actual request
		}
	}
}
