<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Service;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Repository\HttpClientInterface;
use EasyMCP\ImageStudio\Domain\Service\PickServiceInterface;

final class WikimediaPickService implements PickServiceInterface {

	private HttpClientInterface $http;
	private LoggerInterface $logger;

	public function __construct( HttpClientInterface $http, LoggerInterface $logger ) {
		$this->http   = $http;
		$this->logger = $logger;
	}

	public function slug(): string {
		return 'wikimedia';
	}

	public function search( array $params ): array {
		$query = isset( $params['query'] ) ? trim( (string) $params['query'] ) : '';
		if ( $query === '' ) {
			throw new StudioException( 'Search words are required.', 'empty_query' );
		}
		$limit = isset( $params['per_page'] ) ? (int) $params['per_page'] : 12;
		if ( $limit < 1 ) {
			$limit = 12;
		}
		if ( $limit > 24 ) {
			$limit = 24;
		}
		$search = $query . ' photograph -pdf -djvu -svg';
		$url    = 'https://commons.wikimedia.org/w/api.php?action=query&generator=search&gsrsearch='
			. rawurlencode( $search )
			. '&gsrnamespace=6&gsrlimit=' . $limit
			. '&prop=imageinfo&iiprop=url|mime|extmetadata&iiurlwidth=400&format=json';
		$this->logger->debug( 'Wikimedia search.', [ 'query' => $query, 'limit' => $limit ] );
		$res = $this->http->get(
			$url,
			[ 'User-Agent' => 'EasyMCP-Image-Studio/1.0 (WordPress plugin)' ],
			25
		);
		if ( $res['status'] < 200 || $res['status'] >= 300 ) {
			throw new StudioException( 'Wikimedia HTTP ' . $res['status'], 'wikimedia_http' );
		}
		$pages = isset( $res['json']['query']['pages'] ) && is_array( $res['json']['query']['pages'] )
			? $res['json']['query']['pages']
			: [];
		$items = [];
		foreach ( $pages as $page ) {
			if ( ! is_array( $page ) ) {
				continue;
			}
			$info = isset( $page['imageinfo'][0] ) && is_array( $page['imageinfo'][0] ) ? $page['imageinfo'][0] : null;
			if ( $info === null ) {
				continue;
			}
			$mime = isset( $info['mime'] ) ? (string) $info['mime'] : '';
			$file = isset( $info['url'] ) ? (string) $info['url'] : '';
			if ( ! preg_match( '#^image/(jpeg|png|webp|gif)$#i', $mime ) && ! preg_match( '/\.(jpe?g|png|webp|gif)(\?|$)/i', $file ) ) {
				continue;
			}
			$items[] = [
				'id'      => isset( $page['pageid'] ) ? (string) $page['pageid'] : $file,
				'title'   => isset( $page['title'] ) ? (string) $page['title'] : '',
				'thumb'   => isset( $info['thumburl'] ) ? (string) $info['thumburl'] : $file,
				'url'     => $file,
				'credit'  => 'Wikimedia Commons',
				'source'  => 'wikimedia',
			];
		}
		$this->logger->debug( 'Wikimedia hits.', [ 'count' => count( $items ) ] );
		return $items;
	}
}
