<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Domain\Exception;

final class GridException extends \RuntimeException {

	private string $error_code;

	public function __construct( string $message, string $error_code = 'grid_failed', int $http = 0, ?\Throwable $previous = null ) {
		parent::__construct( $message, $http, $previous );
		$this->error_code = $error_code;
	}

	public function error_code(): string {
		return $this->error_code;
	}
}
