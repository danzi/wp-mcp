<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Service;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Repository\HttpClientInterface;
use EasyMCP\ImageStudio\Domain\Repository\SettingsRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Service\PickServiceInterface;

final class UnsplashPickService implements PickServiceInterface {

	private HttpClientInterface $http;
	private SettingsRepositoryInterface $settings;
	private LoggerInterface $logger;

	public function __construct( HttpClientInterface $http, SettingsRepositoryInterface $settings, LoggerInterface $logger ) {
		$this->http     = $http;
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	public function slug(): string {
		return 'unsplash';
	}

	public function search( array $params ): array {
		$query = isset( $params['query'] ) ? trim( (string) $params['query'] ) : '';
		if ( $query === '' ) {
			throw new StudioException( 'Search words are required.', 'empty_query' );
		}
		$key = $this->settings->credential( 'unsplash', 'access_key' );
		if ( $key === '' ) {
			throw new StudioException( 'Unsplash access key is missing. Set it in Image Studio settings.', 'unsplash_key_missing' );
		}
		$limit = isset( $params['per_page'] ) ? (int) $params['per_page'] : 15;
		if ( $limit < 1 ) {
			$limit = 15;
		}
		if ( $limit > 30 ) {
			$limit = 30;
		}
		$orientation = isset( $params['orientation'] ) ? sanitize_key( (string) $params['orientation'] ) : 'landscape';
		if ( ! in_array( $orientation, [ 'landscape', 'portrait', 'squarish' ], true ) ) {
			$orientation = 'landscape';
		}
		$url = 'https://api.unsplash.com/search/photos?query=' . rawurlencode( $query )
			. '&per_page=' . $limit
			. '&orientation=' . rawurlencode( $orientation );
		$this->logger->debug( 'Unsplash search.', [ 'query' => $query, 'orientation' => $orientation ] );
		$res = $this->http->get(
			$url,
			[ 'Authorization' => 'Client-ID ' . $key ],
			25
		);
		if ( $res['status'] < 200 || $res['status'] >= 300 ) {
			throw new StudioException( 'Unsplash HTTP ' . $res['status'], 'unsplash_http' );
		}
		$results = isset( $res['json']['results'] ) && is_array( $res['json']['results'] ) ? $res['json']['results'] : [];
		$items   = [];
		foreach ( $results as $photo ) {
			if ( ! is_array( $photo ) ) {
				continue;
			}
			$urls = isset( $photo['urls'] ) && is_array( $photo['urls'] ) ? $photo['urls'] : [];
			$file = isset( $urls['regular'] ) ? (string) $urls['regular'] : ( isset( $urls['full'] ) ? (string) $urls['full'] : '' );
			if ( $file === '' ) {
				continue;
			}
			$user = isset( $photo['user']['name'] ) ? (string) $photo['user']['name'] : '';
			$items[] = [
				'id'      => isset( $photo['id'] ) ? (string) $photo['id'] : $file,
				'title'   => isset( $photo['alt_description'] ) ? (string) $photo['alt_description'] : ( isset( $photo['description'] ) ? (string) $photo['description'] : '' ),
				'thumb'   => isset( $urls['small'] ) ? (string) $urls['small'] : $file,
				'url'     => $file,
				'credit'  => $user !== '' ? ( 'Unsplash / ' . $user ) : 'Unsplash',
				'source'  => 'unsplash',
			];
		}
		$this->logger->debug( 'Unsplash hits.', [ 'count' => count( $items ) ] );
		return $items;
	}
}
