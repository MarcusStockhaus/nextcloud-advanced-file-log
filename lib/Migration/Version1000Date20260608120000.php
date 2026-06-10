<?php

declare(strict_types=1);

namespace OCA\AdvancedFileLog\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version1000Date20260608120000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('advanced_file_log')) {
			return null;
		}

		$table = $schema->createTable('advanced_file_log');
		$table->addColumn('id', Types::BIGINT, [
			'autoincrement' => true,
			'notnull' => true,
			'unsigned' => true,
		]);
		$table->addColumn('file_id', Types::BIGINT, [
			'notnull' => true,
			'unsigned' => true,
		]);
		$table->addColumn('file_path', Types::STRING, [
			'notnull' => true,
			'length' => 4000,
		]);
		$table->addColumn('file_name', Types::STRING, [
			'notnull' => true,
			'length' => 512,
		]);
		$table->addColumn('user_id', Types::STRING, [
			'notnull' => false,
			'length' => 64,
			'default' => null,
		]);
		$table->addColumn('display_name', Types::STRING, [
			'notnull' => false,
			'length' => 255,
			'default' => null,
		]);
		// action: download | preview | direct_download
		$table->addColumn('action', Types::STRING, [
			'notnull' => true,
			'length' => 32,
		]);
		// client_type: web | ios | android | desktop | unknown
		$table->addColumn('client_type', Types::STRING, [
			'notnull' => true,
			'length' => 32,
			'default' => 'unknown',
		]);
		$table->addColumn('user_agent', Types::STRING, [
			'notnull' => false,
			'length' => 512,
			'default' => null,
		]);
		$table->addColumn('ip_address', Types::STRING, [
			'notnull' => false,
			'length' => 64,
			'default' => null,
		]);
		$table->addColumn('timestamp', Types::BIGINT, [
			'notnull' => true,
			'unsigned' => true,
		]);
		$table->addColumn('share_token', Types::STRING, [
			'notnull' => false,
			'length' => 64,
			'default' => null,
		]);

		$table->setPrimaryKey(['id']);
		$table->addIndex(['file_id'], 'afl_file_id_idx');
		$table->addIndex(['user_id'], 'afl_user_id_idx');
		$table->addIndex(['timestamp'], 'afl_timestamp_idx');
		$table->addIndex(['action'], 'afl_action_idx');

		return $schema;
	}
}
