<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Repository;

interface HistoryRepositoryInterface {

	/**
	 * @param array<string, mixed> $entry
	 */
	public function push( array $entry ): void;

	/**
	 * Last selection + result per kind (pick / generate / save).
	 *
	 * @param array<string, mixed> $params
	 * @param array<string, mixed> $result
	 */
	public function remember( string $kind, string $service, array $params, array $result ): void;

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public function last(): array;

	/**
	 * @return list<array<string, mixed>>
	 */
	public function list( int $limit = 20 ): array;

	/**
	 * @return list<array<string, mixed>>
	 */
	public function all(): array;

	/**
	 * @param list<string> $ids
	 */
	public function delete_ids( array $ids ): int;

	public function clear(): void;
}
