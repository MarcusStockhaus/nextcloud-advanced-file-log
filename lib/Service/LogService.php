<?php

declare(strict_types=1);

namespace OCA\AdvancedFileLog\Service;

use OCA\AdvancedFileLog\Db\FileAccessLog;
use OCA\AdvancedFileLog\Db\FileAccessLogMapper;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class LogService {
	public function __construct(
		private FileAccessLogMapper $mapper,
		private IRequest $request,
		private IUserSession $userSession,
		private IRootFolder $rootFolder,
		private LoggerInterface $logger,
	) {
	}

	public function logAccess(int $fileId, string $filePath, string $action): void {
		try {
			// Skip thumbnail/preview-generation requests — these fire internally when browsing
			// a folder and are not real user file opens (URI: /core/preview, /thumbnail, /apps/files/ajax/...)
			if ($this->isThumbnailRequest()) {
				return;
			}

			$user = $this->userSession->getUser();
			$userAgent = $this->request->getHeader('User-Agent') ?? '';
			$clientType = $this->detectClientType($userAgent);

			if ($clientType === FileAccessLog::CLIENT_UNKNOWN && $userAgent === '') {
				return;
			}

			// For direct_download with null user: token-based streaming/range request
			// (video/audio player) whose authenticated counterpart was already logged.
			// Skip for all client types to avoid user_id=null duplicates.
			if ($user === null && $action === FileAccessLog::ACTION_DIRECT_DOWNLOAD) {
				return;
			}

			// Web browsers: server-side hooks fire for many automatic requests
			// (thumbnail generation, browser video preload, text editor auto-open, etc.).
			// Only log web clients when:
			//   (a) it's an explicit direct download (ACTION_DIRECT_DOWNLOAD), OR
			//   (b) the file is a binary download type (not handled by any viewer/hook elsewhere)
			// Skip: images/PDF (auto-thumbnailed), video/audio (browser autoload or JS viewer),
			//        text/markdown (PreviewLogMiddleware SessionController handles these).
			if ($clientType === FileAccessLog::CLIENT_WEB
				&& $action !== FileAccessLog::ACTION_DIRECT_DOWNLOAD
				&& !$this->isBinaryDownloadOnly($filePath)
			) {
				return;
			}

			// On mobile apps, WebDAV reads for previewable files are "previews" not "downloads"
			if ($action === FileAccessLog::ACTION_DOWNLOAD
				&& in_array($clientType, [FileAccessLog::CLIENT_IOS, FileAccessLog::CLIENT_ANDROID], true)
				&& $this->isPreviewableFile($filePath)
			) {
				$action = FileAccessLog::ACTION_PREVIEW;
			}

			// If the server is processing a /core/preview request for a file that NC cannot
			// natively preview (ZIP, DOCX, etc.), the mobile app is just fetching a generic
			// icon — skip. PreviewLogMiddleware handles real preview opens.
			if ($action === FileAccessLog::ACTION_PREVIEW
				&& in_array($clientType, [FileAccessLog::CLIENT_IOS, FileAccessLog::CLIENT_ANDROID], true)
				&& !$this->isPreviewableFile($filePath)
			) {
				return;
			}

			$log = new FileAccessLog();
			$log->setFileId($fileId);
			$log->setFilePath($filePath);
			$log->setFileName(basename($filePath));
			$log->setUserId($user?->getUID());
			$log->setDisplayName($user?->getDisplayName());
			$log->setEventAction($action);
			$log->setClientType($clientType);
			$log->setUserAgent($this->truncate($userAgent, 512));
			$log->setIpAddress($this->request->getRemoteAddress());
			$log->setTimestamp(time());

			$shareToken = $this->request->getParam('token');
			if ($shareToken) {
				$log->setShareToken($this->truncate($shareToken, 64));
			}

			$window = $action === FileAccessLog::ACTION_DIRECT_DOWNLOAD ? 300 : 30;
			$this->mapper->insertIfNotDuplicate($log, $window);
		} catch (\Throwable $e) {
			$this->logger->warning('AdvancedFileLog: failed to log access: ' . $e->getMessage());
		}
	}

	/**
	 * Log an explicit browser viewer open, triggered by the JS preview-logger
	 * (OCA.Viewer.open intercept → POST /api/v1/log-view).
	 *
	 * Unlike logAccess(), this does NOT apply the isBinaryDownloadOnly() filter
	 * because the JS logger fires only on real user-initiated viewer opens.
	 */
	public function logViewFromBrowser(int $fileId, string $filePath, string $fileName): void {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return;
			}

			$userAgent = $this->request->getHeader('User-Agent') ?? '';
			$clientType = $this->detectClientType($userAgent);
			if ($clientType === FileAccessLog::CLIENT_UNKNOWN) {
				return;
			}

			// Normalize to full NC internal path (/user/files/...) so all log entries
			// for the same file use the same path regardless of how the viewer reported it.
			if ($fileId > 0) {
				try {
					$nodes = $this->rootFolder->getById($fileId);
					if (!empty($nodes)) {
						$filePath = $nodes[0]->getPath();
					}
				} catch (\Throwable) {}
			}

			$log = new FileAccessLog();
			$log->setFileId($fileId);
			$log->setFilePath($filePath);
			$log->setFileName($fileName ?: basename($filePath));
			$log->setUserId($user->getUID());
			$log->setDisplayName($user->getDisplayName());
			$log->setEventAction(FileAccessLog::ACTION_PREVIEW);
			$log->setClientType($clientType);
			$log->setUserAgent($this->truncate($userAgent, 512));
			$log->setIpAddress($this->request->getRemoteAddress());
			$log->setTimestamp(time());

			$this->mapper->insertIfNotDuplicate($log, 30);
		} catch (\Throwable $e) {
			$this->logger->warning('AdvancedFileLog: failed to log view: ' . $e->getMessage());
		}
	}

	public function logAccessByPath(string $relativePath, string $action): void {
		try {
			// Skip thumbnail/preview-generation requests
			if ($this->isThumbnailRequest()) {
				return;
			}

			$user = $this->userSession->getUser();
			if ($user === null) {
				return;
			}

			$userAgent = $this->request->getHeader('User-Agent') ?? '';
			$clientType = $this->detectClientType($userAgent);
			if ($clientType === FileAccessLog::CLIENT_UNKNOWN && $userAgent === '') {
				return;
			}
			if ($clientType === FileAccessLog::CLIENT_WEB) {
				return;
			}
			// On mobile apps, WebDAV reads for previewable files are "previews" not "downloads"
			if ($action === FileAccessLog::ACTION_DOWNLOAD
				&& in_array($clientType, [FileAccessLog::CLIENT_IOS, FileAccessLog::CLIENT_ANDROID], true)
				&& $this->isPreviewableFile($relativePath)
			) {
				$action = FileAccessLog::ACTION_PREVIEW;
			}

			// Resolve file metadata from the user folder
			$fileId = 0;
			$fullPath = $relativePath;
			try {
				$userFolder = $this->rootFolder->getUserFolder($user->getUID());
				// $relativePath from legacy hook is relative to user root, e.g. "/files/foo.pdf"
				$cleanPath = ltrim($relativePath, '/');
				// Remove leading "files/" if present
				if (str_starts_with($cleanPath, 'files/')) {
					$cleanPath = substr($cleanPath, 6);
				}
				$nodes = $userFolder->getDirectoryListing();
				// Try direct path lookup
				$node = $userFolder->get($cleanPath);
				$fileId = (int)$node->getId();
				$fullPath = $node->getPath();
			} catch (\Throwable) {
				// Use what we have
			}

			$log = new FileAccessLog();
			$log->setFileId($fileId);
			$log->setFilePath($fullPath);
			$log->setFileName(basename($relativePath));
			$log->setUserId($user->getUID());
			$log->setDisplayName($user->getDisplayName());
			$log->setEventAction($action);
			$log->setClientType($clientType);
			$log->setUserAgent($this->truncate($userAgent, 512));
			$log->setIpAddress($this->request->getRemoteAddress());
			$log->setTimestamp(time());

			$shareToken = $this->request->getParam('token');
			if ($shareToken) {
				$log->setShareToken($this->truncate($shareToken, 64));
			}

			$window = $action === FileAccessLog::ACTION_DIRECT_DOWNLOAD ? 300 : 30;
			$this->mapper->insertIfNotDuplicate($log, $window);
		} catch (\Throwable $e) {
			$this->logger->warning('AdvancedFileLog: failed to log path access: ' . $e->getMessage());
		}
	}

	private function detectClientType(string $userAgent): string {
		$ua = strtolower($userAgent);

		// Nextcloud iOS app (WebDAV UA or WKWebView UA with nextcloud marker)
		if (str_contains($ua, 'nextcloud') && (str_contains($ua, 'ios') || str_contains($ua, 'iphone') || str_contains($ua, 'ipad'))) {
			return FileAccessLog::CLIENT_IOS;
		}
		// Nextcloud Android app
		if (str_contains($ua, 'nextcloud') && str_contains($ua, 'android')) {
			return FileAccessLog::CLIENT_ANDROID;
		}
		// Nextcloud desktop sync client
		if (str_contains($ua, 'nextcloud') || str_contains($ua, 'mirall')) {
			return FileAccessLog::CLIENT_DESKTOP;
		}
		// Android DAV clients
		if (str_contains($ua, 'davdroid') || str_contains($ua, 'dav5') || str_contains($ua, 'ownclouddroid')) {
			return FileAccessLog::CLIENT_ANDROID;
		}
		// Media players / download managers → treat as desktop
		if (str_contains($ua, 'vlc') || str_contains($ua, 'libvlc')
			|| str_contains($ua, 'mpv') || str_contains($ua, 'mplayer')
			|| str_contains($ua, 'wmplayer') || str_contains($ua, 'quicktime')
			|| str_contains($ua, 'wget') || str_contains($ua, 'curl/')
			|| str_contains($ua, 'aria2') || str_contains($ua, 'python-requests')
		) {
			return FileAccessLog::CLIENT_DESKTOP;
		}
		// iOS WKWebView (no "nextcloud" in UA, but clearly an iPhone/iPad device)
		// The Nextcloud iOS app uses a WebKit webview to open images/previews
		if (str_contains($ua, 'iphone') || str_contains($ua, 'ipad')) {
			return FileAccessLog::CLIENT_IOS;
		}
		// Android WebView without Nextcloud marker
		if (str_contains($ua, 'android') && (str_contains($ua, 'webkit') || str_contains($ua, 'mobile'))) {
			return FileAccessLog::CLIENT_ANDROID;
		}
		// Desktop/mobile web browsers
		if (str_contains($ua, 'mozilla') || str_contains($ua, 'chrome') || str_contains($ua, 'safari') || str_contains($ua, 'firefox')) {
			return FileAccessLog::CLIENT_WEB;
		}
		if (str_contains($ua, 'webdav') || str_contains($ua, 'cadaver') || str_contains($ua, 'cyberduck')) {
			return FileAccessLog::CLIENT_DESKTOP;
		}
		if ($userAgent === '') {
			return FileAccessLog::CLIENT_UNKNOWN;
		}
		return FileAccessLog::CLIENT_UNKNOWN;
	}

	/**
	 * Returns true if the current HTTP request is a thumbnail/preview generation
	 * call and should NOT be counted as a real file open.
	 *
	 * Checks:
	 * - URI contains known preview/thumbnail paths (web + server-side generation)
	 * - Accept header indicates image-only request (iOS thumbnail loading via WebDAV)
	 */
	private function isThumbnailRequest(): bool {
		$uri = $this->request->getRequestUri();

		// /core/preview requests are handled exclusively by PreviewLogMiddleware,
		// which runs before the cache and correctly filters thumbnail vs real opens.
		// The filesystem hook fires as a side effect of preview generation — skip it here.
		return str_contains($uri, '/core/preview')
			|| str_contains($uri, '/apps/files/api/v1/thumbnail')
			|| str_contains($uri, '/apps/files_sharing/ajax/')
			|| str_contains($uri, '/apps/files/ajax/download.php');
	}

	/**
	 * Returns true for file types that are pure binary downloads in the browser —
	 * NC has no viewer for them, the browser doesn't auto-request them, and no other
	 * hook/middleware handles them. Only these should be logged via server-side hooks
	 * for web clients.
	 *
	 * Excluded (handled elsewhere):
	 * - Images/PDF: auto-thumbnailed by NC → skip (thumbnail noise)
	 * - Video/Audio: browser auto-requests for preload / JS viewer handles → skip
	 * - TXT/MD: PreviewLogMiddleware (SessionController) handles → skip
	 */
	private function isBinaryDownloadOnly(string $path): bool {
		$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
		return in_array($ext, [
			// Office documents without built-in NC viewer
			'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp',
			// Archives
			'zip', 'tar', 'gz', 'rar', '7z',
			// Other binary formats
			'exe', 'dmg', 'pkg', 'apk', 'iso',
			'psd', 'ai', 'eps',
			'csv',
			// Audio — opened in browser audio player, should be logged
			'mp3', 'm4a', 'wav', 'flac', 'ogg', 'aac',
		], true);
	}

	/**
	 * Formats for which Nextcloud generates folder thumbnails automatically
	 * (images + PDF via Imagick). Used to skip web-client server-hook calls
	 * that are just thumbnail generation, not real user opens.
	 *
	 * Video/audio are NOT included: thumbnail generation requires ffmpeg which
	 * is rarely available on shared hosting, so video/audio hook calls are
	 * real user accesses and should be logged.
	 */
	private function isAutoThumbnailed(string $path): bool {
		$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
		return in_array($ext, [
			'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp', 'tiff', 'tif', 'heic', 'heif', 'avif',
			'pdf',
		], true);
	}

	/**
	 * Formats that mobile apps open in their built-in viewer (not downloaded).
	 * Used to reclassify mobile WebDAV reads as ACTION_PREVIEW.
	 */
	private function isPreviewableFile(string $path): bool {
		$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
		return in_array($ext, [
			'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp', 'tiff', 'tif', 'heic', 'heif', 'avif',
			'pdf',
			'mp4', 'mov', 'avi', 'mkv', 'webm', 'm4v',
			'mp3', 'm4a', 'wav', 'flac', 'ogg', 'aac',
		], true);
	}

	private function truncate(string $value, int $maxLength): string {
		if (strlen($value) <= $maxLength) {
			return $value;
		}
		return substr($value, 0, $maxLength);
	}
}
