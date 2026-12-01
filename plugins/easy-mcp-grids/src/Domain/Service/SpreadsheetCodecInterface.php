<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Domain\Service;

interface SpreadsheetCodecInterface {

	/**
	 * @param array<string, mixed> $sheet
	 */
	public function encode( array $sheet ): string;

	/**
	 * @return array{name:string,columns:array<int,array<string,mixed>>,rows:array<int,array<string,mixed>>}
	 */
	public function decode( string $bytes, string $filename ): array;
}
