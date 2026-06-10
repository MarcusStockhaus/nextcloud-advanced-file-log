<?php

declare(strict_types=1);

namespace OCA\AdvancedFileLog\Db;

use OCP\AppFramework\Db\Entity;

/**
 * @method int getFileId()
 * @method void setFileId(int $fileId)
 * @method string getFilePath()
 * @method void setFilePath(string $filePath)
 * @method string getFileName()
 * @method void setFileName(string $fileName)
 * @method string|null getUserId()
 * @method void setUserId(?string $userId)
 * @method string|null getDisplayName()
 * @method void setDisplayName(?string $displayName)
 * @method string getEventAction()
 * @method void setEventAction(string $eventAction)
 * @method string getClientType()
 * @method void setClientType(string $clientType)
 * @method string|null getUserAgent()
 * @method void setUserAgent(?string $userAgent)
 * @method string|null getIpAddress()
 * @method void setIpAddress(?string $ipAddress)
 * @method int getTimestamp()
 * @method void setTimestamp(int $timestamp)
 * @method string|null getShareToken()
 * @method void setShareToken(?string $shareToken)
 */
class FileAccessLog extends Entity {
	public const ACTION_DOWNLOAD = 'download';
	public const ACTION_PREVIEW = 'preview';
	public const ACTION_DIRECT_DOWNLOAD = 'direct_download';

	public const CLIENT_WEB = 'web';
	public const CLIENT_IOS = 'ios';
	public const CLIENT_ANDROID = 'android';
	public const CLIENT_DESKTOP = 'desktop';
	public const CLIENT_UNKNOWN = 'unknown';

	protected int $fileId = 0;
	protected string $filePath = '';
	protected string $fileName = '';
	protected ?string $userId = null;
	protected ?string $displayName = null;
	protected string $eventAction = self::ACTION_DOWNLOAD;
	protected string $clientType = self::CLIENT_UNKNOWN;
	protected ?string $userAgent = null;
	protected ?string $ipAddress = null;
	protected int $timestamp = 0;
	protected ?string $shareToken = null;

	public function __construct() {
		$this->addType('fileId', 'integer');
		$this->addType('timestamp', 'integer');
	}
}
