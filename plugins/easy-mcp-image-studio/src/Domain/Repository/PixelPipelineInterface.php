<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Repository;

interface PixelPipelineInterface {

	public function is_available(): bool;

	/**
	 * @param array<string, mixed> $opts
	 * @return array{bytes:string,mime:string}
	 */
	public function process( string $bytes, array $opts ): array;
}
