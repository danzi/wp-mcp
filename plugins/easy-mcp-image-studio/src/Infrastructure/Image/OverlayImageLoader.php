<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Image;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Repository\HttpClientInterface;

final class OverlayImageLoader {

	private HttpClientInterface $http;
	private LoggerInterface $logger;

	public function __construct( HttpClientInterface $http, LoggerInterface $logger ) {
		$this->http   = $http;
		$this->logger = $logger;
	}

	/**
	 * @param array<string, mixed> $item
	 */
	public function load( array $item ): string {
		$id = isset( $item['media_id'] ) ? (int) $item['media_id'] : 0;
		if ( $id > 0 ) {
			return $this->from_media( $id );
		}
		$url = isset( $item['url'] ) ? trim( (string) $item['url'] ) : '';
		if ( $url === '' ) {
			throw new StudioException( 'Image overlay needs url or media_id.', 'overlay_source' );
		}
		$local = attachment_url_to_postid( $url );
		if ( $local > 0 ) {
			return $this->from_media( $local );
		}
		return $this->from_url( $url );
	}

	private function from_media( int $id ): string {
		if ( ! current_user_can( 'upload_files' ) ) {
			throw new StudioException( 'Cannot read media for overlay.', 'overlay_forbidden' );
		}
		$file = get_attached_file( $id );
		if ( ! is_string( $file ) || $file === '' || ! is_readable( $file ) ) {
			throw new StudioException( 'Overlay media not found: ' . $id, 'overlay_media_missing' );
		}
		$mime = (string) get_post_mime_type( $id );
		if ( $mime !== '' && strpos( $mime, 'image/' ) !== 0 ) {
			throw new StudioException( 'Overlay media is not an image: ' . $id, 'overlay_media_type' );
		}
		$bytes = file_get_contents( $file );
		if ( ! is_string( $bytes ) || $bytes === '' ) {
			throw new StudioException( 'Overlay media is empty: ' . $id, 'overlay_media_empty' );
		}
		return $bytes;
	}

	private function from_url( string $url ): string {
		$clean = esc_url_raw( $url );
		if ( $clean === '' || ! preg_match( '/^https?:\/\//i', $clean ) ) {
			throw new StudioException( 'Overlay URL must be http(s).', 'overlay_url_invalid' );
		}
		if ( function_exists( 'wp_http_validate_url' ) && wp_http_validate_url( $clean ) === false ) {
			throw new StudioException( 'Overlay URL is not allowed.', 'overlay_url_blocked' );
		}
		try {
			return $this->http->download( $clean, [], 60 );
		} catch ( StudioException $e ) {
			$this->logger->error( 'Overlay download failed: ' . $e->getMessage() );
			throw $e;
		}
	}
}
