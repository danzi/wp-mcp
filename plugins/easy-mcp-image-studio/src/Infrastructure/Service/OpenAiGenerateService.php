<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Service;

use EasyMCP\ImageStudio\Domain\Catalog\ServiceCatalog;
use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Repository\HttpClientInterface;
use EasyMCP\ImageStudio\Domain\Repository\SettingsRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Service\GenerateServiceInterface;

final class OpenAiGenerateService implements GenerateServiceInterface {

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
		return 'openai';
	}

	public function generate( array $params ): array {
		$prompt = isset( $params['prompt'] ) ? trim( (string) $params['prompt'] ) : '';
		if ( $prompt === '' ) {
			throw new StudioException( 'Prompt is required.', 'empty_prompt' );
		}
		$key = $this->settings->credential( 'openai', 'api_key' );
		if ( $key === '' ) {
			throw new StudioException( 'OpenAI API key is missing.', 'openai_key_missing' );
		}
		$endpoint = $this->settings->credential( 'openai', 'endpoint' );
		if ( $endpoint === '' ) {
			$endpoint = 'https://api.openai.com/v1';
		}
		$model = $this->catalog->resolve_model(
			'openai',
			isset( $params['model'] ) ? (string) $params['model'] : ''
		);
		$size = isset( $params['size'] ) && trim( (string) $params['size'] ) !== ''
			? trim( (string) $params['size'] )
			: $this->catalog->default_size( 'openai' );
		if ( strpos( $size, '@' ) !== false || strpos( $size, ':' ) !== false ) {
			$size = '1024x1024';
		}
		$url  = rtrim( $endpoint, '/' ) . '/images/generations';
		$body = [
			'model'  => $model,
			'prompt' => $prompt,
			'n'      => 1,
			'size'   => $size,
		];
		$this->logger->debug( 'OpenAI generate.', [ 'model' => $model, 'size' => $size ] );
		$res = $this->http->post_json(
			$url,
			[ 'Authorization' => 'Bearer ' . $key ],
			$body,
			180
		);
		if ( $res['status'] < 200 || $res['status'] >= 300 ) {
			$msg = $this->error_message( $res['json'] );
			throw new StudioException( 'OpenAI HTTP ' . $res['status'] . ( $msg !== '' ? ': ' . $msg : '' ), 'openai_http' );
		}
		return $this->from_payload( $res['json'], $model, $size );
	}

	/**
	 * @param array<string, mixed>|null $json
	 * @return array{bytes:?string,url:string,mime:string,filename:string,meta:array<string,mixed>}
	 */
	private function from_payload( ?array $json, string $model, string $size ): array {
		$entry = isset( $json['data'][0] ) && is_array( $json['data'][0] ) ? $json['data'][0] : null;
		if ( $entry === null ) {
			throw new StudioException( 'OpenAI returned no image data.', 'openai_empty' );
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
				throw new StudioException( 'Could not decode OpenAI image.', 'openai_b64' );
			}
			return [
				'bytes'    => $bytes,
				'url'      => '',
				'mime'     => 'image/png',
				'filename' => 'openai-' . time() . '.png',
				'meta'     => [
					'model'          => $model,
					'size'           => $size,
					'revised_prompt' => isset( $entry['revised_prompt'] ) ? (string) $entry['revised_prompt'] : '',
				],
			];
		}
		$remote = isset( $entry['url'] ) ? (string) $entry['url'] : '';
		if ( $remote === '' ) {
			throw new StudioException( 'OpenAI returned neither URL nor image bytes.', 'openai_empty' );
		}
		$bytes = $this->http->download( $remote, [], 120 );
		return [
			'bytes'    => $bytes,
			'url'      => $remote,
			'mime'     => 'image/png',
			'filename' => 'openai-' . time() . '.png',
			'meta'     => [
				'model'          => $model,
				'size'           => $size,
				'revised_prompt' => isset( $entry['revised_prompt'] ) ? (string) $entry['revised_prompt'] : '',
			],
		];
	}

	/**
	 * @param array<string, mixed>|null $json
	 */
	private function error_message( ?array $json ): string {
		if ( $json === null ) {
			return '';
		}
		if ( isset( $json['error']['message'] ) ) {
			return (string) $json['error']['message'];
		}
		if ( isset( $json['error'] ) && is_string( $json['error'] ) ) {
			return $json['error'];
		}
		return '';
	}
}
