<?php

declare(strict_types=1);

namespace OCA\AdvancedFileLog\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version1001Date20260608140000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('advanced_file_log')) {
			return null;
		}

		$table = $schema->getTable('advanced_file_log');

		// Add event_action column to replace the reserved-word column 'action'
		if (!$table->hasColumn('event_action')) {
			$table->addColumn('event_action', Types::STRING, [
				'notnull' => true,
				'length' => 32,
				'default' => 'download',
			]);
		}

		// Drop old reserved-word column
		if ($table->hasColumn('action')) {
			$table->dropColumn('action');
		}

		// Update index
		if (!$table->hasIndex('afl_event_action_idx')) {
			$table->addIndex(['event_action'], 'afl_event_action_idx');
		}

		return $schema;
	}
}
