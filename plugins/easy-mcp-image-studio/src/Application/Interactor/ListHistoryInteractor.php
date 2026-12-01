<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Application\Interactor;

use EasyMCP\ImageStudio\Domain\ApiResponse;
use EasyMCP\ImageStudio\Domain\Repository\HistoryRepositoryInterface;

final class ListHistoryInteractor {

	private HistoryRepositoryInterface $history;

	public function __construct( HistoryRepositoryInterface $history ) {
		$this->history = $history;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function execute( array $input = [] ): array {
		$limit = isset( $input['limit'] ) ? (int) $input['limit'] : 200;
		if ( $limit < 1 ) {
			$limit = 200;
		}
		if ( $limit > 200 ) {
			$limit = 200;
		}
		$kind = isset( $input['kind'] ) ? sanitize_key( (string) $input['kind'] ) : '';
		$page = isset( $input['page'] ) ? (int) $input['page'] : 1;
		if ( $page < 1 ) {
			$page = 1;
		}
		$all = $this->history->all();
		if ( $limit > 0 && count( $all ) > $limit ) {
			$all = array_slice( $all, 0, $limit );
		}
		if ( $kind !== '' && $kind !== 'all' ) {
			$filtered = [];
			foreach ( $all as $row ) {
				if ( isset( $row['kind'] ) && (string) $row['kind'] === $kind ) {
					$filtered[] = $row;
				}
			}
			$all = $filtered;
		}
		$total     = count( $all );
		$per_page  = isset( $input['per_page'] ) ? (int) $input['per_page'] : 8;
		if ( $per_page < 1 ) {
			$per_page = 8;
		}
		if ( $per_page > 30 ) {
			$per_page = 30;
		}
		$pages = $total > 0 ? (int) ceil( $total / $per_page ) : 1;
		if ( $page > $pages ) {
			$page = $pages;
		}
		$offset = ( $page - 1 ) * $per_page;
		$items  = array_slice( $all, $offset, $per_page );
		return ApiResponse::ok(
			[
				'count'    => $total,
				'page'     => $page,
				'per_page' => $per_page,
				'pages'    => $pages,
				'kind'     => $kind !== '' ? $kind : 'all',
				'items'    => $items,
				'last'     => $this->history->last(),
			]
		);
	}
}
