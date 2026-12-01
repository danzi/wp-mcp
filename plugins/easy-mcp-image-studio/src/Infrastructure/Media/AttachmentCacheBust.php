<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Media;

final class AttachmentCacheBust {

	public function register(): void {
		add_filter( 'wp_get_attachment_image_src', [ $this, 'image_src' ], 20, 2 );
		add_filter( 'wp_get_attachment_url', [ $this, 'url' ], 20, 2 );
		add_filter( 'wp_calculate_image_srcset', [ $this, 'srcset' ], 20, 5 );
		add_filter( 'rest_prepare_attachment', [ $this, 'rest' ], 20, 3 );
	}

	/**
	 * @param array<int, mixed>|false $image
	 * @return array<int, mixed>|false
	 */
	public function image_src( $image, $attachment_id ) {
		if ( ! is_array( $image ) || empty( $image[0] ) ) {
			return $image;
		}
		$image[0] = $this->with_ver( (string) $image[0], (int) $attachment_id );
		return $image;
	}

	public function url( $url, $attachment_id ): string {
		if ( ! is_string( $url ) || $url === '' ) {
			return is_string( $url ) ? $url : '';
		}
		return $this->with_ver( $url, (int) $attachment_id );
	}

	/**
	 * @param array<string, array<string, mixed>> $sources
	 * @return array<string, array<string, mixed>>
	 */
	public function srcset( $sources, $size_array, $image_src, $image_meta, $attachment_id ) {
		if ( ! is_array( $sources ) ) {
			return $sources;
		}
		foreach ( $sources as $width => $source ) {
			if ( empty( $source['url'] ) ) {
				continue;
			}
			$sources[ $width ]['url'] = $this->with_ver( (string) $source['url'], (int) $attachment_id );
		}
		return $sources;
	}

	/**
	 * @param \WP_REST_Response $response
	 * @param \WP_Post          $post
	 * @return \WP_REST_Response
	 */
	public function rest( $response, $post, $request ) {
		if ( ! $response instanceof \WP_REST_Response || ! $post instanceof \WP_Post ) {
			return $response;
		}
		$data = $response->get_data();
		if ( ! is_array( $data ) ) {
			return $response;
		}
		$id = (int) $post->ID;
		if ( isset( $data['source_url'] ) && is_string( $data['source_url'] ) ) {
			$data['source_url'] = $this->with_ver( $data['source_url'], $id );
		}
		if ( isset( $data['guid']['rendered'] ) && is_string( $data['guid']['rendered'] ) ) {
			$data['guid']['rendered'] = $this->with_ver( $data['guid']['rendered'], $id );
		}
		if ( isset( $data['media_details']['sizes'] ) && is_array( $data['media_details']['sizes'] ) ) {
			foreach ( $data['media_details']['sizes'] as $name => $size ) {
				if ( empty( $size['source_url'] ) ) {
					continue;
				}
				$data['media_details']['sizes'][ $name ]['source_url'] = $this->with_ver( (string) $size['source_url'], $id );
			}
		}
		$response->set_data( $data );
		return $response;
	}

	private function with_ver( string $url, int $id ): string {
		if ( $id < 1 || $url === '' ) {
			return $url;
		}
		if ( ! get_post_meta( $id, '_emis_piped', true ) ) {
			return $url;
		}
		$path = get_attached_file( $id );
		if ( ! is_string( $path ) || ! is_file( $path ) ) {
			return $url;
		}
		return add_query_arg( 'ver', (string) filemtime( $path ), $url );
	}
}
