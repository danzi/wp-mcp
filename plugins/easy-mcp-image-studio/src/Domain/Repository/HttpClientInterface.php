<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Repository;

interface HttpClientInterface {

	/**
	 * @param array<string, string> $headers
	 * @return array{status:int,body:string,json:?array}
	 */
	public function get( string $url, array $headers = [], int $timeout = 30 ): array;

	/**
	 * @param array<string, string> $headers
	 * @param array<string, mixed>  $body
	 * @return array{status:int,body:string,json:?array}
	 */
	public function post_json( string $url, array $headers, array $body, int $timeout = 120 ): array;

	/**
	 * @param array<string, string> $headers
	 */
	public function download( string $url, array $headers = [], int $timeout = 120 ): string;
}
