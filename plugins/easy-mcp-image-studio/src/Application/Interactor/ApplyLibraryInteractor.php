<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Pipeline\RequestFlags;
use EasyMCP\ImageStudio\Domain\Repository\HistoryRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Repository\MediaRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Repository\SettingsRepositoryInterface;

final class ApplyLibraryInteractor {

	private MediaRepositoryInterface $media;
	private HistoryRepositoryInterface $history;
	private PrepareMediaInteractor $prepare;
	private SettingsRepositoryInterface $settings;
	private LoggerInterface $logger;

	public function __construct(
		MediaRepositoryInterface $media,
		HistoryRepositoryInterface $history,
		PrepareMediaInteractor $prepare,
		SettingsRepositoryInterface $settings,
		LoggerInterface $logger
	) {
		$this->media    = $media;
		$this->history  = $history;
		$this->prepare  = $prepare;
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input ): array {
		try {
			$ids = isset( $input['ids'] ) && is_array( $input['ids'] ) ? $input['ids'] : [];
			$clean = [];
			foreach ( $ids as $id ) {
				$n = (int) $id;
				if ( $n > 0 ) {
					$clean[ $n ] = $n;
				}
			}
			$clean = array_values( $clean );
			if ( $clean === [] ) {
				throw new StudioException( 'Select at least one media item.', 'ids_required' );
			}
			if ( count( $clean ) > 50 ) {
				throw new StudioException( 'Apply at most 50 items at once.', 'ids_limit' );
			}
			$this->logger->info( 'apply-library overlay input.', RequestFlags::debug_snapshot( $input ) );
			$flags   = RequestFlags::from_input( $input );
			// When MCP/REST omit create_new_file / rename_file, use library pipeline settings
			// (same as dashboard checkboxes). Explicit request values still win.
			$cfg  = $this->settings->get();
			$pipe = ( isset( $cfg['pipelines']['library'] ) && is_array( $cfg['pipelines']['library'] ) )
				? $cfg['pipelines']['library']
				: [];
			if ( ! array_key_exists( 'create_new_file', $flags ) ) {
				$flags['create_new_file'] = array_key_exists( 'create_new_file', $pipe )
					? ! empty( $pipe['create_new_file'] )
					: ! empty( $cfg['library_create_new_file'] );
			}
			if ( ! array_key_exists( 'rename_file', $flags ) ) {
				$flags['rename_file'] = array_key_exists( 'rename_file', $pipe )
					? ! empty( $pipe['rename_file'] )
					: ! empty( $cfg['library_rename_file'] );
			}
			$this->logger->info(
				'apply-library overlay flags.',
				[
					'flag_keys'       => array_keys( $flags ),
					'create_new_file' => ! empty( $flags['create_new_file'] ),
					'rename_file'     => ! empty( $flags['rename_file'] ),
					'caption'         => $flags['caption'] ?? null,
					'caption_items'   => isset( $flags['caption_items'] ) && is_array( $flags['caption_items'] )
						? count( $flags['caption_items'] )
						: null,
				]
			);
			$cap_n   = 0;
			if ( ! empty( $flags['caption_items'] ) && is_array( $flags['caption_items'] ) ) {
				$cap_n = count( $flags['caption_items'] );
			} elseif ( ! empty( $input['captions'] ) && is_array( $input['captions'] ) ) {
				$cap_n = count( $input['captions'] );
			}
			$img_n = 0;
			if ( ! empty( $flags['caption_image_items'] ) && is_array( $flags['caption_image_items'] ) ) {
				$img_n = count( $flags['caption_image_items'] );
			} elseif ( ! empty( $input['caption_images'] ) && is_array( $input['caption_images'] ) ) {
				$img_n = count( $input['caption_images'] );
			}
			$updated = [];
			$failed  = [];
			$cap_ok  = 0;
			foreach ( $clean as $id ) {
				try {
					$src = $this->media->read_bytes( $id );
					$prepared = $this->prepare->execute(
						$src['bytes'],
						$src['filename'],
						$src['mime'],
						$src['title'],
						$flags,
						false,
						'library'
					);
					// create_new_file: keep original attachment, write a new media item.
					$as_new = ! empty( $flags['create_new_file'] );
					if ( $as_new ) {
						// Always unique name so the new file never collides with the original path.
						$fname = (string) ( $prepared['filename'] ?? $src['filename'] );
						if ( empty( $flags['rename_file'] ) ) {
							$fname = \EasyMCP\ImageStudio\Infrastructure\Image\MediaFilename::bust( $fname );
						}
						$row = $this->media->sideload_from_bytes(
							$prepared['bytes'],
							$fname,
							$prepared['mime'],
							isset( $src['title'] ) ? (string) $src['title'] : '',
							0
						);
						$row['created_new'] = true;
						$row['source_media_id'] = $id;
					} else {
						$row = $this->media->replace_bytes(
							$id,
							$prepared['bytes'],
							$prepared['filename'],
							$prepared['mime']
						);
					}
					$row['caption']       = ! empty( $prepared['caption'] );
					$row['caption_image'] = ! empty( $prepared['caption_image'] );
					if ( ! empty( $prepared['caption'] ) ) {
						++$cap_ok;
					}
					$updated[] = $row;
				} catch ( \Throwable $e ) {
					$failed[] = [
						'media_id' => $id,
						'error'    => $e->getMessage(),
					];
				}
			}
			if ( $updated === [] ) {
				$hint = isset( $failed[0]['error'] ) ? (string) $failed[0]['error'] : '';
				throw new StudioException(
					$hint !== '' ? 'No items were updated. ' . $hint : 'No items were updated.',
					'apply_empty'
				);
			}
			$first = $updated[0];
			$this->history->remember(
				'apply',
				'library',
				[ 'ids' => $clean ],
				$first
			);
			$this->history->push(
				[
					'kind'    => 'apply',
					'service' => 'library',
					'params'  => [ 'ids' => $clean, 'count' => count( $updated ) ],
					'result'  => [
						'media_id'      => $first['media_id'],
						'attachment_id' => $first['attachment_id'],
						'url'           => $first['url'],
						'large_url'     => $first['large_url'],
						'updated'       => count( $updated ),
					],
				]
			);
			$this->logger->info(
				'Applied pipeline to library items.',
				[ 'updated' => count( $updated ), 'failed' => count( $failed ) ]
			);
			$as_new = ! empty( $flags['create_new_file'] );
			$msg = $as_new
				? count( $updated ) . ' new file(s) created in the media library (originals kept).'
				: count( $updated ) . ' file(s) updated in the media library.';
			if ( $cap_n > 0 ) {
				$msg .= ' Text overlays requested: ' . $cap_n . ' (drawn on ' . $cap_ok . ').';
			} else {
				$msg .= ' No captions[] in request (text overlays skipped).';
			}
			if ( $img_n > 0 ) {
				$msg .= ' Image overlays: ' . $img_n . '.';
			}
			return ApiResponse::ok(
				[
					'updated'           => $updated,
					'failed'            => $failed,
					'count'             => count( $updated ),
					'captions_received' => $cap_n,
					'captions_drawn'    => $cap_ok,
					'caption_images'    => $img_n,
					'message'           => $msg,
				]
			);
		} catch ( StudioException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code() );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'apply_failed' );
		}
	}
}
