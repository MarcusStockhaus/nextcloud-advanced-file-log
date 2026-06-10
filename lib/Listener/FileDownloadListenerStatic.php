<?php

declare(strict_types=1);

namespace OCA\AdvancedFileLog\Listener;

use OCA\AdvancedFileLog\AppInfo\Application;

class FileDownloadListenerStatic {
	public static function onRead(array $params): void {
		try {
			$listener = \OC::$server->get(FileDownloadListener::class);
			$listener->handleLegacyHook($params);
		} catch (\Throwable) {
			// Never break the actual request
		}
	}
}
