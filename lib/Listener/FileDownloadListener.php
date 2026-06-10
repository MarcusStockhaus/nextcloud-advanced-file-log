<?php

declare(strict_types=1);

namespace OCA\AdvancedFileLog\Listener;

use OCA\AdvancedFileLog\Db\FileAccessLog;
use OCA\AdvancedFileLog\Service\LogService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\BeforeNodeReadEvent;
use OCP\Files\File;
use OCP\IRequest;

/** @template-implements IEventListener<BeforeNodeReadEvent> */
class FileDownloadListener implements IEventListener {

	private const SKIP_PATHS = [
		'/appdata_',
		'/.ocdata',
	];

	private const SKIP_URIS = [
		'/cron.php',
		'/remote.php/dav/uploads',
	];

	public function __construct(
		private LogService $logService,
		private IRequest $request,
	) {
	}

	public function handle(Event $event): void {
		if (!($event instanceof BeforeNodeReadEvent)) {
			return;
		}
		$node = $event->getNode();
		if (!($node instanceof File)) {
			return;
		}
		$this->logNode($node);
	}

	public function handleLegacyHook(array $params): void {
		// Called via OC_Filesystem 'read' hook
		// params: ['path' => '/relative/path']
		$path = $params['path'] ?? '';
		if (empty($path)) {
			return;
		}
		foreach (self::SKIP_PATHS as $skip) {
			if (str_contains($path, $skip)) {
				return;
			}
		}
		$requestUri = $this->request->getRequestUri() ?? '';
		foreach (self::SKIP_URIS as $skip) {
			if (str_contains($requestUri, $skip)) {
				return;
			}
		}
		$action = $this->detectAction($requestUri);
		// For legacy hooks we only have the relative path; use 0 as fileId placeholder
		// The full path will be resolved from the user context in LogService
		$this->logService->logAccessByPath($path, $action);
	}

	private function logNode(File $node): void {
		$path = $node->getPath();
		foreach (self::SKIP_PATHS as $skip) {
			if (str_contains($path, $skip)) {
				return;
			}
		}
		$requestUri = $this->request->getRequestUri() ?? '';
		foreach (self::SKIP_URIS as $skip) {
			if (str_contains($requestUri, $skip)) {
				return;
			}
		}
		$fileId = $node->getId();
		if ($fileId === null) {
			return;
		}
		$action = $this->detectAction($requestUri);
		$this->logService->logAccess((int)$fileId, $path, $action);
	}

	private function detectAction(string $uri): string {
		if (
			str_contains($uri, '/core/preview') ||
			str_contains($uri, 'preview.png') ||
			str_contains($uri, '/apps/files_pdfviewer') ||
			str_contains($uri, '/apps/text') ||
			str_contains($uri, '/apps/viewer')
		) {
			return FileAccessLog::ACTION_PREVIEW;
		}
		if (str_contains($uri, '/remote.php/direct/')) {
			return FileAccessLog::ACTION_DIRECT_DOWNLOAD;
		}
		return FileAccessLog::ACTION_DOWNLOAD;
	}
}
