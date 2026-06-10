<?php

declare(strict_types=1);

namespace OCA\AdvancedFileLog\Controller;

use OCA\AdvancedFileLog\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Util;

class PageController extends Controller {

	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoCSRFRequired]
	#[NoAdminRequired]
	public function index(): TemplateResponse {
		$user = $this->userSession->getUser();
		if ($user === null || !$this->groupManager->isAdmin($user->getUID())) {
			return new TemplateResponse('core', '403', [], TemplateResponse::RENDER_AS_ERROR);
		}
		Util::addScript(Application::APP_ID, 'advanced_file_log-main');
		return new TemplateResponse(Application::APP_ID, 'index');
	}
}
