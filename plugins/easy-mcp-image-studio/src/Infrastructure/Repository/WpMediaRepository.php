<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Repository;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Repository\MediaRepositoryInterface;

final class WpMediaRepository implements MediaRepositoryInterface {

	public function sideload_from_url( string $url, string $filename, string $alt = '', int $parent_post_id = 0 ): array {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $url, 60 );
		if ( is_wp_error( $tmp ) ) {
			throw new StudioException( $tmp->get_error_message(), 'media_download_failed' );
		}
		return $this->handle_tmp( $tmp, $filename, $alt, $parent_post_id );
	}

	public function sideload_from_bytes( string $bytes, string $filename, string $mime, string $alt = '', int $parent_post_id = 0 ): array {
		if ( $bytes === '' ) {
			throw new StudioException( 'Empty image bytes.', 'media_empty' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = wp_tempnam( $filename );
		if ( $tmp === false || file_put_contents( $tmp, $bytes ) === false ) {
			throw new StudioException( 'Could not write temp image.', 'media_temp_failed' );
		}
		return $this->handle_tmp( $tmp, $filename, $alt, $parent_post_id, $mime );
	}

	public function list_images( string $search, int $page, int $per_page ): array {
		if ( $page < 1 ) {
			$page = 1;
		}
		if ( $per_page < 1 ) {
			$per_page = 18;
		}
		if ( $per_page > 40 ) {
			$per_page = 40;
		}
		$query = new \WP_Query(
			[
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image',
				'posts_per_page' => $per_page,
				'paged'          => $page,
				's'              => $search,
				'orderby'        => 'date',
				'order'          => 'DESC',
			]
		);
		$items = [];
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$items[] = $this->card( (int) $post->ID );
		}
		$total = (int) $query->found_posts;
		$pages = $total > 0 ? (int) ceil( $total / $per_page ) : 1;
		return [
			'items'    => $items,
			'count'    => $total,
			'page'     => $page,
			'pages'    => $pages,
			'per_page' => $per_page,
			'search'   => $search,
		];
	}

	public function read_bytes( int $id ): array {
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || $post->post_type !== 'attachment' ) {
			throw new StudioException( 'Media item not found.', 'media_missing' );
		}
		$path = get_attached_file( $id );
		if ( ! is_string( $path ) || $path === '' || ! is_readable( $path ) ) {
			throw new StudioException( 'Could not read media file.', 'media_unreadable' );
		}
		$bytes = file_get_contents( $path );
		if ( ! is_string( $bytes ) || $bytes === '' ) {
			throw new StudioException( 'Media file is empty.', 'media_empty' );
		}
		$mime = get_post_mime_type( $id );
		return [
			'bytes'    => $bytes,
			'mime'     => is_string( $mime ) ? $mime : 'image/jpeg',
			'filename' => basename( $path ),
			'title'    => $post->post_title,
		];
	}

	public function replace_bytes( int $id, string $bytes, string $filename, string $mime ): array {
		if ( $bytes === '' ) {
			throw new StudioException( 'Empty image bytes.', 'media_empty' );
		}
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || $post->post_type !== 'attachment' ) {
			throw new StudioException( 'Media item not found.', 'media_missing' );
		}
		$path = get_attached_file( $id );
		if ( ! is_string( $path ) || $path === '' ) {
			throw new StudioException( 'Could not read media file.', 'media_unreadable' );
		}
		$old_urls = $this->public_urls( $id );
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$this->delete_sizes( $id, $path );
		$dir     = dirname( $path );
		$wanted  = sanitize_file_name( $filename );
		if ( $wanted === '' ) {
			$wanted = pathinfo( $path, PATHINFO_FILENAME ) . '.jpg';
		}
		$target = trailingslashit( $dir ) . $wanted;
		if ( $target !== $path && file_exists( $target ) ) {
			$target = trailingslashit( $dir ) . wp_unique_filename( $dir, $wanted );
		}
		if ( file_put_contents( $target, $bytes ) === false ) {
			throw new StudioException( 'Could not write media file.', 'media_write_failed' );
		}
		if ( $target !== $path && file_exists( $path ) ) {
			wp_delete_file( $path );
		}
		update_attached_file( $id, $target );
		$new_mime = $mime !== '' ? $mime : 'image/jpeg';
		try {
			wp_update_post(
				[
					'ID'             => $id,
					'post_mime_type' => $new_mime,
					'post_content'   => '',
				]
			);
			$meta = wp_generate_attachment_metadata( $id, $target );
			if ( is_array( $meta ) ) {
				wp_update_attachment_metadata( $id, $meta );
			}
			$new_url = wp_get_attachment_url( $id );
			if ( is_string( $new_url ) && $new_url !== '' ) {
				$new_url = remove_query_arg( 'ver', $new_url );
				wp_update_post(
					[
						'ID'   => $id,
						'guid' => $new_url,
					]
				);
			}
			$this->rewrite_public_urls( $old_urls, $this->public_urls( $id ) );
		} catch ( \Throwable $e ) {
			error_log( '[EMIS] Post-write hooks skipped: ' . $e->getMessage() );
		}
		update_post_meta( $id, '_emis_piped', (string) time() );
		clean_post_cache( $id );
		try {
			return $this->card( $id );
		} catch ( \Throwable $e ) {
			return [
				'media_id'      => $id,
				'attachment_id' => $id,
				'filename'      => basename( $target ),
				'url'           => '',
			];
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	private function handle_tmp( string $tmp, string $filename, string $alt, int $parent_post_id, string $mime = '' ): array {
		$name = sanitize_file_name( $filename );
		if ( $name === '' ) {
			$name = 'image-' . time() . '.jpg';
		}
		$file_array = [
			'name'     => $name,
			'tmp_name' => $tmp,
		];
		if ( $mime !== '' ) {
			$file_array['type'] = $mime;
		}
		$id = media_handle_sideload( $file_array, $parent_post_id, '' );
		if ( is_wp_error( $id ) ) {
			if ( file_exists( $tmp ) ) {
				unlink( $tmp );
			}
			throw new StudioException( $id->get_error_message(), 'media_sideload_failed' );
		}
		$id = (int) $id;
		if ( $alt !== '' ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		}
		return $this->card( $id );
	}

	/**
	 * @return array{full:string,sizes:array<string,string>}
	 */
	private function public_urls( int $id ): array {
		$full = wp_get_attachment_url( $id );
		$full = is_string( $full ) ? remove_query_arg( 'ver', $full ) : '';
		$meta = wp_get_attachment_metadata( $id );
		$sizes = [];
		$base  = $full !== '' ? trailingslashit( (string) dirname( $full ) ) : '';
		if ( is_array( $meta ) && ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $name => $size ) {
				if ( empty( $size['file'] ) ) {
					continue;
				}
				$sizes[ (string) $name ] = $base . (string) $size['file'];
			}
		}
		return [
			'full'  => $full,
			'sizes' => $sizes,
		];
	}

	/**
	 * @param array{full:string,sizes:array<string,string>} $old
	 * @param array{full:string,sizes:array<string,string>} $new
	 */
	private function rewrite_public_urls( array $old, array $new ): void {
		$pairs = [];
		if ( $old['full'] !== '' && $new['full'] !== '' && $old['full'] !== $new['full'] ) {
			$pairs[] = [ $old['full'], $new['full'] ];
		}
		foreach ( $old['sizes'] as $name => $url ) {
			if ( $url === '' || empty( $new['sizes'][ $name ] ) || $url === $new['sizes'][ $name ] ) {
				continue;
			}
			$pairs[] = [ $url, $new['sizes'][ $name ] ];
		}
		$upload = wp_get_upload_dir();
		$baseurl = isset( $upload['baseurl'] ) ? (string) $upload['baseurl'] : '';
		$extra   = [];
		foreach ( $pairs as $pair ) {
			$from = $pair[0];
			$to   = $pair[1];
			$extra[] = $pair;
			if ( $baseurl !== '' && strpos( $from, $baseurl ) === 0 && strpos( $to, $baseurl ) === 0 ) {
				$from_rel = ltrim( substr( $from, strlen( $baseurl ) ), '/' );
				$to_rel   = ltrim( substr( $to, strlen( $baseurl ) ), '/' );
				if ( $from_rel !== '' && $from_rel !== $to_rel ) {
					$extra[] = [ $from_rel, $to_rel ];
				}
			}
		}
		usort(
			$extra,
			static function ( array $a, array $b ): int {
				return strlen( $b[0] ) <=> strlen( $a[0] );
			}
		);
		foreach ( $extra as $pair ) {
			$this->db_replace_url( $pair[0], $pair[1] );
		}
	}

	private function db_replace_url( string $from, string $to ): void {
		global $wpdb;
		$from = remove_query_arg( 'ver', $from );
		$to   = remove_query_arg( 'ver', $to );
		if ( $from === '' || $from === $to ) {
			return;
		}
		$like = '%' . $wpdb->esc_like( $from ) . '%';
		$ids  = $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM ' . $wpdb->posts . ' WHERE post_content LIKE %s OR post_excerpt LIKE %s', $like, $like ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . $wpdb->posts . ' SET post_content = REPLACE(post_content, %s, %s)', $from, $to ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . $wpdb->posts . ' SET post_excerpt = REPLACE(post_excerpt, %s, %s)', $from, $to ) );
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . $wpdb->postmeta . ' SET meta_value = REPLACE(meta_value, %s, %s) WHERE meta_value LIKE %s AND meta_value NOT LIKE %s AND meta_value NOT LIKE %s AND meta_value NOT LIKE %s',
				$from,
				$to,
				$like,
				'a:%',
				's:%',
				'O:%'
			)
		);
		if ( is_array( $ids ) ) {
			foreach ( $ids as $pid ) {
				clean_post_cache( (int) $pid );
			}
		}
	}

	private function delete_sizes( int $id, string $path ): void {
		$meta = wp_get_attachment_metadata( $id );
		$dir  = trailingslashit( dirname( $path ) );
		if ( ! is_array( $meta ) || empty( $meta['sizes'] ) || ! is_array( $meta['sizes'] ) ) {
			return;
		}
		foreach ( $meta['sizes'] as $size ) {
			if ( empty( $size['file'] ) ) {
				continue;
			}
			$file = $dir . $size['file'];
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
	}

	private function size_url( int $id, string $size, string $fallback ): string {
		$file = get_attached_file( $id );
		$meta = wp_get_attachment_metadata( $id );
		if ( is_string( $file ) && $file !== '' && is_array( $meta ) && ! empty( $meta['sizes'][ $size ]['file'] ) ) {
			$path = trailingslashit( dirname( $file ) ) . (string) $meta['sizes'][ $size ]['file'];
			if ( ! is_file( $path ) ) {
				return $fallback;
			}
		}
		$src = wp_get_attachment_image_url( $id, $size );
		return is_string( $src ) && $src !== '' ? $src : $fallback;
	}

	private function with_bust( string $url, int $bust ): string {
		if ( $url === '' ) {
			return '';
		}
		return add_query_arg( 'emis', (string) $bust, $url );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function card( int $id ): array {
		$full  = wp_get_attachment_url( $id );
		$full  = is_string( $full ) ? $full : '';
		$large = $this->size_url( $id, 'large', $full );
		$thumb = $this->size_url( $id, 'thumbnail', $large !== '' ? $large : $full );
		$edit  = get_edit_post_link( $id, 'raw' );
		$file  = get_attached_file( $id );
		$mime  = get_post_mime_type( $id );
		$post  = get_post( $id );
		$bytes = is_string( $file ) && is_file( $file ) ? filesize( $file ) : 0;
		$mtime = is_string( $file ) && is_file( $file ) ? (int) filemtime( $file ) : 0;
		$bust  = $mtime > 0 ? $mtime : time();
		return [
			'media_id'      => $id,
			'attachment_id' => $id,
			'title'         => $post instanceof \WP_Post ? $post->post_title : '',
			'url'           => $full,
			'source_url'    => $full,
			'large_url'     => $this->with_bust( $large !== '' ? $large : $full, $bust ),
			'thumb'         => $this->with_bust( $thumb !== '' ? $thumb : $full, $bust ),
			'mime'          => is_string( $mime ) ? $mime : '',
			'filename'      => is_string( $file ) ? basename( $file ) : '',
			'bytes'         => is_int( $bytes ) ? $bytes : 0,
			'mtime'         => $mtime,
			'edit_link'     => $edit ? $edit : null,
		];
	}
}
