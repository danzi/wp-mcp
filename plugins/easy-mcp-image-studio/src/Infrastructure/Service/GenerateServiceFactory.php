<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Service;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Service\GenerateServiceInterface;

final class GenerateServiceFactory {

	/** @var array<string, GenerateServiceInterface> */
	private array $services;

	/**
	 * @param array<string, GenerateServiceInterface> $services
	 */
	public function __construct( array $services ) {
		$this->services = $services;
	}

	public function get( string $slug ): GenerateServiceInterface {
		$key = sanitize_key( $slug );
		if ( ! isset( $this->services[ $key ] ) ) {
			throw new StudioException( 'Unknown generate provider: ' . $slug, 'unknown_generate_provider' );
		}
		return $this->services[ $key ];
	}
}
