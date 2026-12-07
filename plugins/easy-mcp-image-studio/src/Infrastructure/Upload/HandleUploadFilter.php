<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Upload;

use EasyMCP\ImageStudio\Application\Interactor\PrepareMediaInteractor;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;

final class HandleUploadFilter {

	private PrepareMediaInteractor $prepare;
	private LoggerInterface $logger;

	public function __construct( PrepareMediaInteractor $prepare, LoggerInterface $logger ) {
		$this->prepare = $prepare;
		$this->logger  = $logger;
	}

	/**
	 * @param array{file?:string,url?:string,type?:string} $upload
	 * @return array{file?:string,url?:string,type?:string}
	 */
	public function filter( array $upload, string $context ): array {
		if ( $context !== 'upload' ) {
			return $upload;
		}
		if ( empty( $_POST['emis_studio_pipe'] ) ) {
			return $upload;
		}
		$strip = ! empty( $_POST['emis_strip_meta'] );
		$unify = ! empty( $_POST['emis_unify'] );
		$cap_lists = array_merge( self::json_list( 'captions' ), self::json_list( 'caption_images' ) );
		$has_text = ! empty( $cap_lists['captions'] ) && is_array( $cap_lists['captions'] ) && $cap_lists['captions'] !== [];
		$has_img  = ! empty( $cap_lists['caption_images'] ) && is_array( $cap_lists['caption_images'] ) && $cap_lists['caption_images'] !== [];
		if ( ! $strip && ! $unify && ! $has_text && ! $has_img ) {
			return $upload;
		}
		$path = isset( $upload['file'] ) ? (string) $upload['file'] : '';
		$type = isset( $upload['type'] ) ? (string) $upload['type'] : '';
		if ( $path === '' || ! is_readable( $path ) ) {
			return $upload;
		}
		if ( $type !== '' && strpos( $type, 'image/' ) !== 0 ) {
			return $upload;
		}
		$bytes = file_get_contents( $path );
		if ( ! is_string( $bytes ) || $bytes === '' ) {
			return $upload;
		}
		try {
			$prepared = $this->prepare->execute(
				$bytes,
				basename( $path ),
				$type !== '' ? $type : 'image/jpeg',
				pathinfo( $path, PATHINFO_FILENAME ),
				array_merge(
					[
						'strip_meta'  => $strip,
						'unify'       => $unify,
						'rename_file' => ! empty( $_POST['emis_rename_file'] ),
					],
					$cap_lists
				),
				false,
				'library'
			);
		} catch ( \Throwable $e ) {
			$this->logger->error( 'Upload pipeline failed: ' . $e->getMessage() );
			return $upload;
		}
		$dir  = dirname( $path );
		$name = $prepared['filename'] !== '' ? $prepared['filename'] : ( pathinfo( $path, PATHINFO_FILENAME ) . '.jpg' );
		$name = wp_unique_filename( $dir, $name );
		$dest = trailingslashit( $dir ) . $name;
		if ( file_put_contents( $dest, $prepared['bytes'] ) === false ) {
			$this->logger->error( 'Upload pipeline could not write JPEG.' );
			return $upload;
		}
		if ( $dest !== $path && file_exists( $path ) ) {
			wp_delete_file( $path );
		}
		$old_base         = basename( $path );
		$upload['file']   = $dest;
		$upload['type']   = $prepared['mime'];
		if ( ! empty( $upload['url'] ) ) {
			$upload['url'] = str_replace( $old_base, $name, (string) $upload['url'] );
		}
		$this->logger->debug( 'Upload pipeline wrote JPEG.', [ 'file' => $name ] );
		return $upload;
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function json_list( string $key ): array {
		if ( empty( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
			return [];
		}
		$decoded = json_decode( wp_unslash( (string) $_POST[ $key ] ), true );
		if ( ! is_array( $decoded ) ) {
			return [];
		}
		return [ $key => $decoded ];
	}
}
