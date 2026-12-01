<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Repository\HistoryRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Repository\SettingsRepositoryInterface;
use EasyMCP\ImageStudio\Infrastructure\Service\PickServiceFactory;

final class SearchImagesInteractor {

	private PickServiceFactory $factory;
	private SettingsRepositoryInterface $settings;
	private HistoryRepositoryInterface $history;
	private LoggerInterface $logger;

	public function __construct(
		PickServiceFactory $factory,
		SettingsRepositoryInterface $settings,
		HistoryRepositoryInterface $history,
		LoggerInterface $logger
	) {
		$this->factory  = $factory;
		$this->settings = $settings;
		$this->history  = $history;
		$this->logger   = $logger;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input ): array {
		try {
			$cfg     = $this->settings->get();
			$service = isset( $input['service'] ) && trim( (string) $input['service'] ) !== ''
				? sanitize_key( (string) $input['service'] )
				: (string) $cfg['pick_service'];
			$query = isset( $input['query'] ) ? trim( (string) $input['query'] ) : '';
			if ( $query === '' ) {
				throw new StudioException( 'Search words are required.', 'empty_query' );
			}
			$per_page = isset( $input['per_page'] ) ? (int) $input['per_page'] : (int) $cfg['pick_per_page'];
			$orientation = isset( $input['orientation'] ) && trim( (string) $input['orientation'] ) !== ''
				? sanitize_key( (string) $input['orientation'] )
				: (string) $cfg['pick_orientation'];
			$params = [
				'query'       => $query,
				'per_page'    => $per_page,
				'orientation' => $orientation,
			];
			$items = $this->factory->get( $service )->search( $params );
			$this->settings->save(
				[
					'pick_service'     => $service,
					'pick_per_page'    => $per_page,
					'pick_orientation' => $orientation,
				]
			);
			$params['service'] = $service;
			$cards             = [];
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$cards[] = [
					'id'     => isset( $item['id'] ) ? (string) $item['id'] : '',
					'title'  => isset( $item['title'] ) ? (string) $item['title'] : '',
					'thumb'  => isset( $item['thumb'] ) ? (string) $item['thumb'] : '',
					'url'    => isset( $item['url'] ) ? (string) $item['url'] : '',
					'credit' => isset( $item['credit'] ) ? (string) $item['credit'] : '',
					'source' => isset( $item['source'] ) ? (string) $item['source'] : $service,
				];
			}
			$this->history->remember(
				'pick',
				$service,
				$params,
				[
					'count' => count( $items ),
					'items' => $cards,
				]
			);
			$this->history->push(
				[
					'kind'    => 'pick',
					'service' => $service,
					'params'  => $params,
					'result'  => [ 'count' => count( $items ) ],
					'api'     => [
						'success' => true,
						'service' => $service,
						'query'   => $query,
						'count'   => count( $items ),
					],
				]
			);
			$this->logger->info( 'Pick search done.', [ 'service' => $service, 'count' => count( $items ) ] );
			return ApiResponse::ok(
				[
					'service' => $service,
					'query'   => $query,
					'count'   => count( $items ),
					'items'   => $items,
					'message' => count( $items ) . ' images found.',
				]
			);
		} catch ( StudioException $e ) {
			return ApiResponse::fail( $e->getMessage(), $e->error_code(), [ 'items' => [], 'count' => 0 ] );
		} catch ( \Throwable $e ) {
			$this->logger->error( $e->getMessage() );
			return ApiResponse::fail( $e->getMessage(), 'search_failed', [ 'items' => [], 'count' => 0 ] );
		}
	}
}
