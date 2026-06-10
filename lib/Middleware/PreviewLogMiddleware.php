<?php

declare(strict_types=1);

namespace OCA\AdvancedFileLog\Middleware;

use OCA\AdvancedFileLog\Db\FileAccessLog;
use OCA\AdvancedFileLog\Db\FileAccessLogMapper;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Middleware;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Global middleware that intercepts /core/preview requests.
 *
 * This fires BEFORE the preview cache is checked, so it logs iOS/Android
 * image views even when the preview is served from cache — which the
 * filesystem hook cannot detect.
 *
 * Registered with $global = true so it runs for ALL app controllers,
 * including OC\Core\Controller\PreviewController.
 */
class PreviewLogMiddleware extends Middleware {

	public function __construct(
		private FileAccessLogMapper $mapper,
		private IRequest $request,
		private IUserSession $userSession,
		private IRootFolder $rootFolder,
		private LoggerInterface $logger,
	) {
	}

	public function beforeController(Controller $controller, string $methodName): void {
		try {
			$controllerClass = get_class($controller);

			// Intercept NC Text app session creation (TXT/MD file opens in browser)
			if (str_ends_with($controllerClass, 'SessionController') && $methodName === 'create') {
				$this->handleTextOpen();
				return;
			}

			// Only intercept PreviewController for everything below
			if (!str_ends_with($controllerClass, 'PreviewController')) {
				return;
			}

			$userAgent = $this->request->getHeader('User-Agent') ?? '';
			$clientType = $this->detectClientType($userAgent);

			// Web browsers are logged via JS viewer interceptor — skip here
			// Unknown / empty UA = internal server call — skip
			if ($clientType === FileAccessLog::CLIENT_WEB
				|| $clientType === FileAccessLog::CLIENT_UNKNOWN
				|| $clientType === FileAccessLog::CLIENT_DESKTOP
			) {
				return;
			}

			// Only iOS and Android reach this point
			// Distinguish thumbnail (small square) from real image open
			$x = (int)($this->request->getParam('x') ?? 0);
			$y = (int)($this->request->getParam('y') ?? 0);

			// Distinguish folder-list thumbnails from real file opens.
			// iOS uses screen dimensions (e.g. 390×844) for actual opens → large & non-square.
			// Android uses 512×512 for all folder thumbnails → square at any size.
			// iOS uses ≤ 256 px square for thumbnails.
			// Rule: skip if dimensions are ≤ 512 on both axes AND roughly square (ratio < 1.5).
			if ($x > 0 && $y > 0) {
				$isSmall = $x <= 512 && $y <= 512;
				$ratio = $x > $y ? ($x / $y) : ($y / $x);
				$isSquarish = $ratio < 1.5;
				if ($isSmall && $isSquarish) {
					return; // thumbnail — skip
				}
			}

			$fileId = (int)($this->request->getParam('fileId') ?? 0);
			if ($fileId === 0) {
				return;
			}

			$user = $this->userSession->getUser();
			if ($user === null) {
				return;
			}

			// Resolve file name and path from fileId
			$fileName = '';
			$filePath = '';
			try {
				$userFolder = $this->rootFolder->getUserFolder($user->getUID());
				$nodes = $userFolder->getById($fileId);
				if (!empty($nodes)) {
					$node = $nodes[0];
					$fileName = $node->getName();
					$filePath = $node->getPath();
				}
			} catch (\Throwable) {
				// Cannot resolve file — skip
				return;
			}

			if ($fileName === '') {
				return;
			}

			// Skip files that NC cannot natively preview — the mobile app fetches
			// /core/preview for generic icons too, which is not a real user open.
			if (!$this->isNativelyPreviewable($fileName)) {
				return;
			}

			$log = new FileAccessLog();
			$log->setFileId($fileId);
			$log->setFilePath($filePath);
			$log->setFileName($fileName);
			$log->setUserId($user->getUID());
			$log->setDisplayName($user->getDisplayName());
			$log->setEventAction(FileAccessLog::ACTION_PREVIEW);
			$log->setClientType($clientType);
			$log->setUserAgent($this->truncate($userAgent, 512));
			$log->setIpAddress($this->request->getRemoteAddress());
			$log->setTimestamp(time());

			$this->mapper->insertIfNotDuplicate($log, 30);
		} catch (\Throwable $e) {
			$this->logger->warning('AdvancedFileLog PreviewMiddleware: ' . $e->getMessage());
		}
	}

	/**
	 * Log a text-app file open (TXT, MD, etc.) triggered by the NC Text editor.
	 * The Text app's SessionController::create() receives either a fileId or a filePath.
	 * We log these as ACTION_PREVIEW since the file is opened in the in-browser editor.
	 */
	private function handleTextOpen(): void {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return;
		}

		$userAgent = $this->request->getHeader('User-Agent') ?? '';
		$clientType = $this->detectClientType($userAgent);

		// Only log known clients; skip internal/unknown calls
		if ($clientType === FileAccessLog::CLIENT_UNKNOWN) {
			return;
		}

		// Web browsers: log explicit editor opens (SessionController::create is only called
		// when the user actually opens a file in the text editor, not for file-list thumbnails
		// which go through /core/preview instead).
		// Exception: skip NC's default Readme.md which gets auto-opened on first login.

		// Resolve file from fileId or path parameter
		$fileId = (int)($this->request->getParam('fileId') ?? 0);
		$filePath = $this->request->getParam('filePath') ?? '';
		$fileName = '';
		$resolvedPath = '';

		try {
			$userFolder = $this->rootFolder->getUserFolder($user->getUID());
			if ($fileId > 0) {
				$nodes = $userFolder->getById($fileId);
				if (!empty($nodes)) {
					$node = $nodes[0];
					$fileName = $node->getName();
					$resolvedPath = $node->getPath();
					$fileId = (int)$node->getId();
				}
			} elseif ($filePath !== '') {
				$cleanPath = ltrim($filePath, '/');
				$node = $userFolder->get($cleanPath);
				$fileName = $node->getName();
				$resolvedPath = $node->getPath();
				$fileId = (int)$node->getId();
			}
		} catch (\Throwable) {
			return;
		}

		if ($fileName === '') {
			return;
		}

		// Skip NC's default welcome file — auto-opened on first login, not a real user open
		if (strtolower($fileName) === 'readme.md') {
			return;
		}

		$log = new FileAccessLog();
		$log->setFileId($fileId);
		$log->setFilePath($resolvedPath);
		$log->setFileName($fileName);
		$log->setUserId($user->getUID());
		$log->setDisplayName($user->getDisplayName());
		$log->setEventAction(FileAccessLog::ACTION_PREVIEW);
		$log->setClientType($clientType);
		$log->setUserAgent($this->truncate($userAgent, 512));
		$log->setIpAddress($this->request->getRemoteAddress());
		$log->setTimestamp(time());

		$this->mapper->insertIfNotDuplicate($log, 30);
	}

	/**
	 * Returns true for file types that Nextcloud can natively render a preview for.
	 * Only these should be logged via PreviewLogMiddleware — for other types,
	 * /core/preview is called by mobile apps just to fetch a generic icon (not a real open).
	 */
	private function isNativelyPreviewable(string $fileName): bool {
		$ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
		return in_array($ext, [
			// Images
			'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp', 'tiff', 'tif', 'heic', 'heif', 'avif',
			// PDF
			'pdf',
			// Video
			'mp4', 'mov', 'avi', 'mkv', 'webm', 'm4v',
			// Audio
			'mp3', 'm4a', 'wav', 'flac', 'ogg', 'aac',
		], true);
	}

	private function detectClientType(string $userAgent): string {
		$ua = strtolower($userAgent);

		if (str_contains($ua, 'nextcloud') && (str_contains($ua, 'ios') || str_contains($ua, 'iphone') || str_contains($ua, 'ipad'))) {
			return FileAccessLog::CLIENT_IOS;
		}
		if (str_contains($ua, 'nextcloud') && str_contains($ua, 'android')) {
			return FileAccessLog::CLIENT_ANDROID;
		}
		if (str_contains($ua, 'nextcloud') || str_contains($ua, 'mirall')) {
			return FileAccessLog::CLIENT_DESKTOP;
		}
		if (str_contains($ua, 'iphone') || str_contains($ua, 'ipad')) {
			return FileAccessLog::CLIENT_IOS;
		}
		if (str_contains($ua, 'android') && (str_contains($ua, 'webkit') || str_contains($ua, 'mobile'))) {
			return FileAccessLog::CLIENT_ANDROID;
		}
		if (str_contains($ua, 'mozilla') || str_contains($ua, 'chrome') || str_contains($ua, 'safari') || str_contains($ua, 'firefox')) {
			return FileAccessLog::CLIENT_WEB;
		}
		return FileAccessLog::CLIENT_UNKNOWN;
	}

	private function truncate(string $value, int $maxLength): string {
		return strlen($value) <= $maxLength ? $value : substr($value, 0, $maxLength);
	}
}
