<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Repository;

interface LayoutPresetRepositoryInterface {

	/**
	 * @return list<array<string, mixed>>
	 */
	public function all(): array;

	/**
	 * @return array<string, mixed>|null
	 */
	public function get( string $id ): ?array;

	/**
	 * @param array<string, mixed> $preset
	 * @return array<string, mixed>
	 */
	public function save( array $preset ): array;

	public function delete( string $id ): bool;

	/**
	 * Replace entire preset store (import replace mode).
	 *
	 * @param list<array<string, mixed>> $presets
	 * @return list<array<string, mixed>>
	 */
	public function replace_all( array $presets ): array;

	/**
	 * @return list<array{id:string,label:string,default_type:string}>
	 */
	public function roles(): array;

	/**
	 * @param list<array{id?:string,label?:string,default_type?:string}> $custom
	 * @return list<array{id:string,label:string,default_type:string}>
	 */
	public function save_custom_roles( array $custom ): array;
}
