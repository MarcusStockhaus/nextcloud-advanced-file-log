<?php

declare(strict_types=1);

return [
	'routes' => [
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
	],
	'ocs' => [
		['name' => 'log#logView', 'url' => '/api/v1/log-view', 'verb' => 'POST'],
		['name' => 'log#getLogs',       'url' => '/api/v1/logs',               'verb' => 'GET'],
		['name' => 'log#getLogsByFile', 'url' => '/api/v1/logs/file/{fileId}', 'verb' => 'GET'],
		['name' => 'log#getLogsByUser', 'url' => '/api/v1/logs/user/{userId}', 'verb' => 'GET'],
		['name' => 'log#getStats',      'url' => '/api/v1/stats',              'verb' => 'GET'],
		['name' => 'log#getUsers',      'url' => '/api/v1/users',              'verb' => 'GET'],
		['name' => 'log#getFiles',      'url' => '/api/v1/files',              'verb' => 'GET'],
	],
];
