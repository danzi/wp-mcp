<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Http;

use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Repository\HttpClientInterface;

final class WpHttpClient implements HttpClientInterface {

	/**
	 * @param array<string, string> $headers
	 * @return array{status:int,body:string,json:?array}
	 */
	public function get( string $url, array $headers = [], int $timeout = 30 ): array {
		$res = wp_remote_get(
			$url,
			[
				'timeout' => $timeout,
				'headers' => $headers,
			]
		);
		return $this->unwrap( $res );
	}

	/**
	 * @param array<string, string> $headers
	 * @param array<string, mixed>  $body
	 * @return array{status:int,body:string,json:?array}
	 */
	public function post_json( string $url, array $headers, array $body, int $timeout = 120 ): array {
		$headers['Content-Type'] = 'application/json';
		$payload                   = wp_json_encode( $body );
		$res                       = wp_remote_post(
			$url,
			[
				'timeout' => $timeout,
				'headers' => $headers,
				'body'    => is_string( $payload ) ? $payload : '{}',
			]
		);
		return $this->unwrap( $res );
	}

	/**
	 * @param array<string, string> $headers
	 */
	public function download( string $url, array $headers = [], int $timeout = 120 ): string {
		$res = wp_remote_get(
			$url,
			[
				'timeout'     => $timeout,
				'headers'     => $headers,
				'redirection' => 5,
			]
		);
		$out = $this->unwrap( $res );
		if ( $out['status'] < 200 || $out['status'] >= 300 || $out['body'] === '' ) {
			$host = (string) wp_parse_url( $url, PHP_URL_HOST );
			$hint = trim( preg_replace( '/\s+/', ' ', substr( $out['body'], 0, 120 ) ) );
			throw new StudioException(
				'Image download failed HTTP ' . $out['status'] . ( $host !== '' ? ' from ' . $host : '' ) . ( $hint !== '' ? ': ' . $hint : '' ),
				'download_failed'
			);
		}
		return $out['body'];
	}

	/**
	 * @param array|\WP_Error $res
	 * @return array{status:int,body:string,json:?array}
	 */
	private function unwrap( $res ): array {
		if ( is_wp_error( $res ) ) {
			throw new StudioException( $res->get_error_message(), 'http_failed' );
		}
		$status = (int) wp_remote_retrieve_response_code( $res );
		$body   = (string) wp_remote_retrieve_body( $res );
		$json   = json_decode( $body, true );
		return [
			'status' => $status,
			'body'   => $body,
			'json'   => is_array( $json ) ? $json : null,
		];
	}
}
