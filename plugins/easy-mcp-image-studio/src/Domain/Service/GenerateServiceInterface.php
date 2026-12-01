<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Service;

interface GenerateServiceInterface {

	public function slug(): string;

	/**
	 * @param array<string, mixed> $params
	 * @return array{bytes:?string,url:string,mime:string,filename:string,meta:array<string,mixed>}
	 */
	public function generate( array $params ): array;
}
