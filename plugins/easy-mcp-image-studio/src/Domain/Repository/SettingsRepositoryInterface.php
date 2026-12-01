<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Repository;

interface SettingsRepositoryInterface {

	/**
	 * @return array<string, mixed>
	 */
	public function get(): array;

	/**
	 * Public view: secrets become has_* flags, never raw keys.
	 *
	 * @return array<string, mixed>
	 */
	public function public_view(): array;

	/**
	 * @param array<string, mixed> $input
	 */
	public function save( array $input ): void;

	public function credential( string $service, string $field ): string;

	public function debug_enabled(): bool;
}
