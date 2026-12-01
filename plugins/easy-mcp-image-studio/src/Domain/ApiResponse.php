<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain;

final class ApiResponse {

	/**
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	public static function ok( array $data = [] ): array {
		return array_merge(
			[
				'success' => true,
				'error'   => null,
				'code'    => null,
			],
			$data
		);
	}

	/**
	 * @param array<string, mixed> $extra
	 * @return array<string, mixed>
	 */
	public static function fail( string $message, string $code, array $extra = [] ): array {
		return array_merge(
			[
				'success' => false,
				'error'   => $message,
				'code'    => $code,
			],
			$extra
		);
	}
}
