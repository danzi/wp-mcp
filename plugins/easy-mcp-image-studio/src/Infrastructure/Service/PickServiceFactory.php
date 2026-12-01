<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Service;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Service\PickServiceInterface;

final class PickServiceFactory {

	/** @var array<string, PickServiceInterface> */
	private array $services;

	/**
	 * @param array<string, PickServiceInterface> $services
	 */
	public function __construct( array $services ) {
		$this->services = $services;
	}

	public function get( string $slug ): PickServiceInterface {
		$key = sanitize_key( $slug );
		if ( ! isset( $this->services[ $key ] ) ) {
			throw new StudioException( 'Unknown pick service: ' . $slug, 'unknown_pick_service' );
		}
		return $this->services[ $key ];
	}
}
