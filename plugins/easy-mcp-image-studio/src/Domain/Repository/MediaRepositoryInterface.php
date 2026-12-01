<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Repository;

interface MediaRepositoryInterface {

	/**
	 * @return array<string, mixed>
	 */
	public function sideload_from_url( string $url, string $filename, string $alt = '', int $parent_post_id = 0 ): array;

	/**
	 * @return array<string, mixed>
	 */
	public function sideload_from_bytes( string $bytes, string $filename, string $mime, string $alt = '', int $parent_post_id = 0 ): array;

	/**
	 * @return array{items:list<array<string, mixed>>,count:int,page:int,pages:int,per_page:int,search:string}
	 */
	public function list_images( string $search, int $page, int $per_page ): array;

	/**
	 * @return array{bytes:string,mime:string,filename:string,title:string}
	 */
	public function read_bytes( int $id ): array;

	/**
	 * @return array<string, mixed>
	 */
	public function replace_bytes( int $id, string $bytes, string $filename, string $mime ): array;
}
