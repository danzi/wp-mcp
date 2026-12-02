<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Service;

use EasyMCP\ImageStudio\Domain\Catalog\ServiceCatalog;
use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Repository\HttpClientInterface;
use EasyMCP\ImageStudio\Domain\Repository\SettingsRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Service\GenerateServiceInterface;

final class GrokGenerateService implements GenerateServiceInterface {

	private HttpClientInterface $http;
	private SettingsRepositoryInterface $settings;
	private ServiceCatalog $catalog;
	private LoggerInterface $logger;

	public function __construct(
		HttpClientInterface $http,
		SettingsRepositoryInterface $settings,
		ServiceCatalog $catalog,
		LoggerInterface $logger
	) {
		$this->http     = $http;
		$this->settings = $settings;
		$this->catalog  = $catalog;
		$this->logger   = $logger;
	}

	public function slug(): string {
		return 'grok';
	}

	public function generate( array $params ): array {
		$prompt = isset( $params['prompt'] ) ? trim( (string) $params['prompt'] ) : '';
		if ( $prompt === '' ) {
			throw new StudioException( 'Prompt is required.', 'empty_prompt' );
		}
		$key = $this->settings->credential( 'grok', 'api_key' );
		if ( $key === '' ) {
			throw new StudioException( 'Grok API key is missing.', 'grok_key_missing' );
		}
		$endpoint = $this->settings->credential( 'grok', 'endpoint' );
		if ( $endpoint === '' ) {
			$endpoint = 'https://api.x.ai/v1';
		}
		$model = $this->catalog->resolve_model(
			'grok',
			isset( $params['model'] ) ? (string) $params['model'] : ''
		);
		$size_id = isset( $params['size'] ) && trim( (string) $params['size'] ) !== ''
			? trim( (string) $params['size'] )
			: $this->catalog->default_size( 'grok' );
		$geo        = $this->parse_geo( $size_id, $params );
		$aspect     = $geo['aspect'];
		$resolution = $geo['resolution'];
		$size_id    = $aspect . '@' . $resolution;
		$url        = rtrim( $endpoint, '/' ) . '/images/generations';
		$body       = [
			'model'        => $model,
			'prompt'       => $prompt,
			'n'            => 1,
			'aspect_ratio' => $aspect,
			'resolution'   => $resolution,
		];
		$this->logger->debug( 'Grok generate.', [ 'model' => $model, 'aspect' => $aspect, 'resolution' => $resolution ] );
		$res = $this->http->post_json(
			$url,
			[ 'Authorization' => 'Bearer ' . $key ],
			$body,
			180
		);
		if ( $res['status'] < 200 || $res['status'] >= 300 ) {
			$msg = '';
			if ( isset( $res['json']['error']['message'] ) ) {
				$msg = (string) $res['json']['error']['message'];
			} elseif ( isset( $res['json']['error'] ) && is_string( $res['json']['error'] ) ) {
				$msg = (string) $res['json']['error'];
			}
			throw new StudioException( 'Grok HTTP ' . $res['status'] . ( $msg !== '' ? ': ' . $msg : '' ), 'grok_http' );
		}
		$entry = isset( $res['json']['data'][0] ) && is_array( $res['json']['data'][0] ) ? $res['json']['data'][0] : null;
		if ( $entry === null ) {
			throw new StudioException( 'Grok returned no image data.', 'grok_empty' );
		}
		$b64 = '';
		if ( isset( $entry['b64_json'] ) && is_string( $entry['b64_json'] ) ) {
			$b64 = $entry['b64_json'];
		} elseif ( isset( $entry['b64'] ) && is_string( $entry['b64'] ) ) {
			$b64 = $entry['b64'];
		}
		if ( $b64 !== '' ) {
			$bytes = base64_decode( $b64, true );
			if ( $bytes === false || $bytes === '' ) {
				throw new StudioException( 'Could not decode Grok image.', 'grok_b64' );
			}
			return [
				'bytes'    => $bytes,
				'url'      => '',
				'mime'     => 'image/jpeg',
				'filename' => 'grok-' . time() . '.jpg',
				'meta'     => [
					'model'      => $model,
					'size'       => $size_id,
					'aspect'     => $aspect,
					'resolution' => $resolution,
				],
			];
		}
		$remote = isset( $entry['url'] ) ? (string) $entry['url'] : '';
		if ( $remote === '' ) {
			throw new StudioException( 'Grok returned neither URL nor image bytes.', 'grok_empty' );
		}
		$bytes = $this->http->download( $remote, [], 120 );
		return [
			'bytes'    => $bytes,
			'url'      => $remote,
			'mime'     => 'image/jpeg',
			'filename' => 'grok-' . time() . '.jpg',
			'meta'     => [
				'model'      => $model,
				'size'       => $size_id,
				'aspect'     => $aspect,
				'resolution' => $resolution,
			],
		];
	}

	/**
	 * @param array<string, mixed> $params
	 * @return array{aspect:string,resolution:string}
	 */
	private function parse_geo( string $size_id, array $params ): array {
		if ( preg_match( '/^(\d+:\d+)@(1k|2k)$/i', $size_id, $m ) ) {
			return [ 'aspect' => $m[1], 'resolution' => strtolower( $m[2] ) ];
		}
		$card = $this->catalog->size_of( 'grok', $size_id );
		$aspect = '1:1';
		if ( $card && $card['aspect'] !== '' ) {
			$aspect = (string) $card['aspect'];
		} elseif ( preg_match( '/^\d+:\d+$/', $size_id ) ) {
			$aspect = $size_id;
		}
		$res = '1k';
		if ( isset( $params['pixels'] ) && trim( (string) $params['pixels'] ) !== '' ) {
			$raw = strtolower( trim( (string) $params['pixels'] ) );
			if ( $raw === '2' || $raw === '2k' ) {
				$res = '2k';
			}
		} elseif ( $card && $card['resolution'] !== '' ) {
			$res = (string) $card['resolution'];
		}
		return [ 'aspect' => $aspect, 'resolution' => $res ];
	}
}
