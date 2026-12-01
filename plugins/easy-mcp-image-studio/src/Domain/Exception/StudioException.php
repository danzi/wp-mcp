<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Exception;

final class StudioException extends \RuntimeException {

	private string $error_code;

	public function __construct( string $message, string $error_code = 'studio_failed', int $http = 0, ?\Throwable $previous = null ) {
		parent::__construct( $message, $http, $previous );
		$this->error_code = $error_code;
	}

	public function error_code(): string {
		return $this->error_code;
	}
}
