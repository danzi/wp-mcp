<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Service;

interface PickServiceInterface {

	public function slug(): string;

	/**
	 * @param array<string, mixed> $params
	 * @return list<array<string, mixed>>
	 */
	public function search( array $params ): array;
}
