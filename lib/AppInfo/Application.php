<?php

declare(strict_types=1);

namespace OCA\AdvancedFileLog\AppInfo;

use OCA\AdvancedFileLog\Listener\DirectDownloadListener;
use OCA\AdvancedFileLog\Listener\FileDownloadListener;
use OCA\AdvancedFileLog\Listener\FileDownloadListenerStatic;
use OCA\AdvancedFileLog\Middleware\PreviewLogMiddleware;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Files\Events\BeforeDirectFileDownloadEvent;
use OCP\Files\Events\Node\BeforeNodeReadEvent;
use OCP\Util;

class Application extends App implements IBootstrap {
	public const APP_ID = 'advanced_file_log';

	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
		// Modern typed events (may or may not fire depending on NC version/path)
		$context->registerEventListener(BeforeNodeReadEvent::class, FileDownloadListener::class);
		$context->registerEventListener(BeforeDirectFileDownloadEvent::class, DirectDownloadListener::class);

		// Global middleware: intercepts /core/preview before cache check.
		// This enables logging iOS/Android image views even when preview is cached.
		$context->registerMiddleware(PreviewLogMiddleware::class, true);
	}

	public function boot(IBootContext $context): void {
		// Legacy filesystem hooks — these fire reliably for all file reads
		Util::connectHook('OC_Filesystem', 'read', FileDownloadListenerStatic::class, 'onRead');

		// Load preview logger JS on every page (API rejects unauthenticated calls)
		Util::addScript(self::APP_ID, 'advanced_file_log-preview-logger');
	}
}
