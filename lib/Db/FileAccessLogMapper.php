<?php

declare(strict_types=1);

namespace OCA\AdvancedFileLog\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

class FileAccessLogMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'advanced_file_log', FileAccessLog::class);
	}

	public function getDb(): IDBConnection {
		return $this->db;
	}

	/**
	 * Insert a log entry. Duplicates (e.g. from video range requests) are
	 * handled at query time in findAll/countAll via the 5-minute bucket GROUP BY.
	 */
	public function insertIfNotDuplicate(FileAccessLog $log, int $windowSeconds = 30): bool {
		$this->insert($log);
		return true;
	}

	/** @return FileAccessLog[] */
	public function findByFileId(int $fileId, int $limit = 50, int $offset = 0): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->orderBy('timestamp', 'DESC')
			->setMaxResults($limit)
			->setFirstResult($offset);
		return $this->findEntities($qb);
	}

	/** @return FileAccessLog[] */
	public function findByUserId(string $userId, int $limit = 50, int $offset = 0): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('timestamp', 'DESC')
			->setMaxResults($limit)
			->setFirstResult($offset);
		return $this->findEntities($qb);
	}

	/** @return FileAccessLog[] */
	public function findAll(int $limit = 50, int $offset = 0, array $actions = [], array $clients = [], ?string $userId = null, ?int $dateFrom = null, ?int $dateTo = null, ?string $filePath = null, ?string $fileName = null, string $sortCol = 'timestamp', string $sortDir = 'desc'): array {
		[$where, $params, $types] = $this->buildFilterWhere($actions, $clients, $userId, $dateFrom, $dateTo, $filePath, $fileName);
		$whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

		// Whitelist sort columns to prevent SQL injection
		$colMap = [
			'timestamp' => 't.timestamp',
			'user'      => 'COALESCE(t.display_name, t.user_id)',
			'file_name' => 't.file_name',
			'action'    => 't.event_action',
			'client'    => 't.client_type',
		];
		$orderCol = $colMap[$sortCol] ?? 't.timestamp';
		$orderDir = strtoupper($sortDir) === 'ASC' ? 'ASC' : 'DESC';

		$sql = "SELECT t.*
			FROM `*PREFIX*advanced_file_log` t
			INNER JOIN (
				SELECT MIN(id) AS min_id
				FROM `*PREFIX*advanced_file_log`
				{$whereClause}
				GROUP BY user_id, file_name, event_action, client_type,
				         FLOOR(timestamp / 300)
			) dedup ON t.id = dedup.min_id
			ORDER BY {$orderCol} {$orderDir}
			LIMIT ? OFFSET ?";

		$params[] = $limit;
		$params[] = $offset;
		$types[]  = \PDO::PARAM_INT;
		$types[]  = \PDO::PARAM_INT;

		$result = $this->db->executeQuery($sql, $params, $types);
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return array_map(function (array $row): FileAccessLog {
			$entity = new FileAccessLog();
			$entity->setId((int)$row['id']);
			$entity->setFileId((int)($row['file_id'] ?? 0));
			$entity->setFilePath($row['file_path'] ?? '');
			$entity->setFileName($row['file_name'] ?? '');
			$entity->setUserId($row['user_id'] ?? null);
			$entity->setDisplayName($row['display_name'] ?? null);
			$entity->setEventAction($row['event_action'] ?? '');
			$entity->setClientType($row['client_type'] ?? '');
			$entity->setUserAgent($row['user_agent'] ?? null);
			$entity->setIpAddress($row['ip_address'] ?? null);
			$entity->setTimestamp((int)($row['timestamp'] ?? 0));
			$entity->setShareToken($row['share_token'] ?? null);
			return $entity;
		}, $rows);
	}

	public function countByFileId(int $fileId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'count'))
			->from($this->getTableName())
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		return (int)($row['count'] ?? 0);
	}

	public function countByUserId(string $userId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'count'))
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		return (int)($row['count'] ?? 0);
	}

	public function countAll(array $actions = [], array $clients = [], ?string $userId = null, ?int $dateFrom = null, ?int $dateTo = null, ?string $filePath = null, ?string $fileName = null): int {
		[$where, $params, $types] = $this->buildFilterWhere($actions, $clients, $userId, $dateFrom, $dateTo, $filePath, $fileName);
		$whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

		$sql = "SELECT COUNT(*) AS cnt FROM (
				SELECT MIN(id)
				FROM `*PREFIX*advanced_file_log`
				{$whereClause}
				GROUP BY user_id, file_name, event_action, client_type,
				         FLOOR(timestamp / 300)
			) deduped";

		$result = $this->db->executeQuery($sql, $params, $types);
		$row    = $result->fetch();
		$result->closeCursor();
		return (int)($row['cnt'] ?? 0);
	}

	/**
	 * Build WHERE conditions + parameter arrays for filter arguments shared by
	 * findAll() and countAll().
	 *
	 * @return array{0: string[], 1: mixed[], 2: int[]}
	 */
	private function buildFilterWhere(
		array $actions,
		array $clients,
		?string $userId,
		?int $dateFrom,
		?int $dateTo,
		?string $filePath = null,
		?string $fileName = null,
	): array {
		$where  = [];
		$params = [];
		$types  = [];

		if (!empty($actions)) {
			$placeholders = implode(',', array_fill(0, count($actions), '?'));
			$where[] = "event_action IN ($placeholders)";
			foreach ($actions as $a) {
				$params[] = $a;
				$types[]  = \PDO::PARAM_STR;
			}
		}
		if (!empty($clients)) {
			$placeholders = implode(',', array_fill(0, count($clients), '?'));
			$where[] = "client_type IN ($placeholders)";
			foreach ($clients as $c) {
				$params[] = $c;
				$types[]  = \PDO::PARAM_STR;
			}
		}
		if ($userId !== null) {
			if ($userId === '__anonymous__') {
				$where[] = '(user_id IS NULL OR user_id = \'\')';
			} else {
				$where[]  = 'user_id = ?';
				$params[] = $userId;
				$types[]  = \PDO::PARAM_STR;
			}
		}
		if ($dateFrom !== null) {
			$where[]  = 'timestamp >= ?';
			$params[] = $dateFrom;
			$types[]  = \PDO::PARAM_INT;
		}
		if ($dateTo !== null) {
			$where[]  = 'timestamp <= ?';
			$params[] = $dateTo;
			$types[]  = \PDO::PARAM_INT;
		}
		if ($filePath !== null) {
			// Match both the full NC path (/user/files/...) and any short variant logged
			// by the JS viewer (e.g. /Folder/file.mov).  Both normalize to the same relative
			// path, so we use an exact match OR a LIKE that catches the full-path variant.
			$relPath = $this->normalizePath($filePath);
			$where[]  = '(file_path = ? OR file_path LIKE ?)';
			$params[] = $filePath;
			$params[] = '%/files/' . $relPath;
			$types[]  = \PDO::PARAM_STR;
			$types[]  = \PDO::PARAM_STR;
		} elseif ($fileName !== null) {
			$where[]  = 'file_name = ?';
			$params[] = $fileName;
			$types[]  = \PDO::PARAM_STR;
		}

		return [$where, $params, $types];
	}

	/** @return array<array{file_id: int, file_name: string, file_path: string, count: int}> */
	public function getTopFiles(int $limit = 10, int $since = 0): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('file_id', 'file_name', 'file_path')
			->addSelect($qb->func()->count('*', 'access_count'))
			->from($this->getTableName())
			->groupBy('file_id', 'file_name', 'file_path')
			->orderBy('access_count', 'DESC')
			->setMaxResults($limit);

		if ($since > 0) {
			$qb->where($qb->expr()->gt('timestamp', $qb->createNamedParameter($since, IQueryBuilder::PARAM_INT)));
		}

		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		return $rows;
	}

	/** @return array<array{day: string, count: int}> */
	public function getDailyStats(int $days = 30): array {
		$since = time() - ($days * 86400);
		$qb = $this->db->getQueryBuilder();

		$qb->select('timestamp')
			->from($this->getTableName())
			->where($qb->expr()->gt('timestamp', $qb->createNamedParameter($since, IQueryBuilder::PARAM_INT)))
			->orderBy('timestamp', 'ASC');

		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		// Group by day in PHP
		$byDay = [];
		foreach ($rows as $row) {
			$day = date('Y-m-d', (int)$row['timestamp']);
			$byDay[$day] = ($byDay[$day] ?? 0) + 1;
		}

		$output = [];
		foreach ($byDay as $day => $count) {
			$output[] = ['day' => $day, 'count' => $count];
		}
		return $output;
	}

	/** @return array<array{user_id: string, display_name: string, count: int}> */
	public function getTopUsers(int $limit = 10): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('user_id', 'display_name')
			->addSelect($qb->func()->count('*', 'access_count'))
			->from($this->getTableName())
			->where($qb->expr()->isNotNull('user_id'))
			->groupBy('user_id', 'display_name')
			->orderBy('access_count', 'DESC')
			->setMaxResults($limit);

		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		return $rows;
	}

	/** @return array<array{file_id: int, file_name: string, file_path: string}> */
	public function getDistinctFiles(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('file_name', 'file_path', 'file_id')
			->from($this->getTableName())
			->where($qb->expr()->neq('file_name', $qb->createNamedParameter('')))
			->groupBy('file_name', 'file_path')
			->orderBy('file_name', 'ASC');
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		// Deduplicate rows whose paths refer to the same location but in different formats
		// (e.g. "/user/files/Folder/file.mov" vs "/Folder/file.mov" from the JS viewer).
		// Normalize: strip the leading /username/files/ prefix to get a canonical relative path.
		$seen = [];
		$deduped = [];
		foreach ($rows as $row) {
			$normalized = $this->normalizePath($row['file_path'] ?? '');
			$key = $row['file_name'] . '|||' . $normalized;
			if (!isset($seen[$key])) {
				$seen[$key] = count($deduped);
				$deduped[] = $row;
			} elseif (preg_match('/^\/[^\/]+\/files\//', $row['file_path'] ?? '')) {
				// Prefer the full NC internal path format so the filter works reliably.
				$deduped[$seen[$key]]['file_path'] = $row['file_path'];
			}
		}
		return $deduped;
	}

	/** Strip /username/files/ prefix → canonical relative path for deduplication. */
	private function normalizePath(string $path): string {
		if (preg_match('/^\/[^\/]+\/files\/(.+)$/', $path, $m)) {
			return $m[1];
		}
		return ltrim($path, '/');
	}

	/** @return array<string> */
	public function getDistinctUsers(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('user_id')
			->addSelect('display_name')
			->from($this->getTableName())
			->where($qb->expr()->isNotNull('user_id'))
			->andWhere($qb->expr()->neq('user_id', $qb->createNamedParameter('')))
			->orderBy('display_name', 'ASC');

		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		// Check if there are any anonymous entries (user_id NULL or empty string)
		$qb2 = $this->db->getQueryBuilder();
		$qb2->select($qb2->func()->count('*', 'cnt'))
			->from($this->getTableName())
			->where($qb2->expr()->orX(
				$qb2->expr()->isNull('user_id'),
				$qb2->expr()->eq('user_id', $qb2->createNamedParameter(''))
			));
		$r2 = $qb2->executeQuery();
		$cnt = (int)($r2->fetchOne() ?? 0);
		$r2->closeCursor();

		if ($cnt > 0) {
			$rows[] = ['user_id' => '__anonymous__', 'display_name' => null];
		}

		return $rows;
	}
}
