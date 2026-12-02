<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Service;

use EasyMCP\ImageStudio\Domain\Catalog\ReplicateModels;
use EasyMCP\ImageStudio\Domain\Exception\StudioException;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Repository\HttpClientInterface;
use EasyMCP\ImageStudio\Domain\Repository\SettingsRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Service\GenerateServiceInterface;

final class ReplicateGenerateService implements GenerateServiceInterface {

	private HttpClientInterface $http;
	private SettingsRepositoryInterface $settings;
	private LoggerInterface $logger;

	public function __construct(
		HttpClientInterface $http,
		SettingsRepositoryInterface $settings,
		LoggerInterface $logger
	) {
		$this->http     = $http;
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	public function slug(): string {
		return 'replicate';
	}

	public function generate( array $params ): array {
		$prompt = isset( $params['prompt'] ) ? trim( (string) $params['prompt'] ) : '';
		if ( $prompt === '' ) {
			throw new StudioException( 'Prompt is required.', 'empty_prompt' );
		}
		$model = $this->resolve_model( isset( $params['model'] ) ? (string) $params['model'] : '' );
		$from_size = ReplicateModels::parse_size( isset( $params['size'] ) ? (string) $params['size'] : '' );
		$aspect    = ReplicateModels::pick_aspect(
			$model,
			isset( $params['aspect_ratio'] ) && trim( (string) $params['aspect_ratio'] ) !== ''
				? (string) $params['aspect_ratio']
				: $from_size['aspect']
		);
		$pixels = ReplicateModels::pick_pixels(
			$model,
			isset( $params['pixels'] ) && trim( (string) $params['pixels'] ) !== ''
				? (string) $params['pixels']
				: $from_size['pixels']
		);
		$model = $this->with_schema( $model );
		$aspect = ReplicateModels::pick_aspect( $model, $aspect );
		$pixels = ReplicateModels::pick_pixels( $model, $pixels );

		$param = (string) $model['pixels_param'];
		$input = [
			'prompt'       => $prompt,
			'aspect_ratio' => $aspect,
			$param         => $pixels,
		];
		$pred = $this->create_prediction( (string) $model['slug'], $input );
		$pred = $this->wait_until_done( $pred );
		$status = isset( $pred['status'] ) ? (string) $pred['status'] : '';
		if ( $status === 'failed' ) {
			throw new StudioException( $this->prediction_error( $pred ), 'replicate_failed' );
		}
		if ( $status === 'canceled' ) {
			throw new StudioException( 'Replicate generation was canceled.', 'replicate_canceled' );
		}
		if ( $status !== 'succeeded' ) {
			throw new StudioException( 'Replicate timed out (status ' . $status . ').', 'replicate_timeout' );
		}
		$url = $this->output_url( $pred );
		if ( strpos( $url, 'data:image/' ) === 0 ) {
			$bytes = $this->bytes_from_data_url( $url );
			$mime  = $this->mime_from_data_url( $url );
			$ext   = $mime === 'image/jpeg' ? 'jpg' : ( $mime === 'image/png' ? 'png' : 'webp' );
			return $this->result( $bytes, '', $mime, $ext, $model, $aspect, $pixels, $pred );
		}
		$this->assert_trusted_url( $url );
		$bytes = $this->download_output( $url );
		$mime  = $this->mime_from_url( $url );
		$ext   = $mime === 'image/jpeg' ? 'jpg' : ( $mime === 'image/png' ? 'png' : 'webp' );
		return $this->result( $bytes, $url, $mime, $ext, $model, $aspect, $pixels, $pred );
	}

	/**
	 * @param array<string, mixed> $model
	 * @param array<string, mixed> $pred
	 * @return array{bytes:?string,url:string,mime:string,filename:string,meta:array<string,mixed>}
	 */
	private function result( string $bytes, string $url, string $mime, string $ext, array $model, string $aspect, string $pixels, array $pred ): array {
		if ( strlen( $bytes ) < 100 ) {
			throw new StudioException( 'Replicate image was empty.', 'replicate_empty' );
		}
		if ( strlen( $bytes ) > 25 * 1024 * 1024 ) {
			throw new StudioException( 'Replicate image is too large.', 'replicate_too_large' );
		}
		$cost = ReplicateModels::estimate_usd( $model, $pixels );
		$this->logger->info(
			'Replicate generate done.',
			[
				'model'  => $model['slug'],
				'aspect' => $aspect,
				'pixels' => $pixels,
				'id'     => isset( $pred['id'] ) ? (string) $pred['id'] : '',
			]
		);
		return [
			'bytes'    => $bytes,
			'url'      => $url,
			'mime'     => $mime,
			'filename' => 'replicate-' . time() . '.' . $ext,
			'meta'     => [
				'model'         => $model['slug'],
				'aspect_ratio'  => $aspect,
				'pixels'        => $pixels,
				'size'          => ReplicateModels::size_id( $aspect, $pixels ),
				'prediction_id' => isset( $pred['id'] ) ? (string) $pred['id'] : '',
				'estimated_usd' => $cost,
				'metrics'       => isset( $pred['metrics'] ) && is_array( $pred['metrics'] ) ? $pred['metrics'] : [],
			],
		];
	}

	/**
	 * @return array{ok:bool,message:string,code:string}
	 */
	public function test_connection(): array {
		$key = $this->api_key();
		if ( $key === '' ) {
			return [ 'ok' => false, 'message' => 'Invalid API Key.', 'code' => 'replicate_key_missing' ];
		}
		try {
			$res = $this->http->get(
				$this->base() . '/models/black-forest-labs/flux-schnell',
				$this->auth_headers( false ),
				20
			);
		} catch ( \Throwable $e ) {
			$this->logger->error( 'Replicate connection failed.', [ 'error' => $e->getMessage() ] );
			return [ 'ok' => false, 'message' => 'API unavailable.', 'code' => 'replicate_unavailable' ];
		}
		return $this->map_status( (int) $res['status'], $res['json'] );
	}

	/**
	 * @param array<string, mixed>|null $json
	 * @return array{ok:bool,message:string,code:string}
	 */
	private function map_status( int $status, ?array $json ): array {
		if ( $status >= 200 && $status < 300 ) {
			return [ 'ok' => true, 'message' => 'Connection successful.', 'code' => 'ok' ];
		}
		if ( $status === 401 ) {
			return [ 'ok' => false, 'message' => 'Invalid API Key.', 'code' => 'replicate_unauthorized' ];
		}
		if ( $status === 403 ) {
			return [ 'ok' => false, 'message' => 'Insufficient permissions.', 'code' => 'replicate_forbidden' ];
		}
		if ( $status === 402 ) {
			return [ 'ok' => false, 'message' => 'Billing or balance problem.', 'code' => 'replicate_payment' ];
		}
		if ( $status >= 500 ) {
			return [ 'ok' => false, 'message' => 'API unavailable.', 'code' => 'replicate_unavailable' ];
		}
		$detail = $this->api_error_text( $json );
		return [
			'ok'      => false,
			'message' => $detail !== '' ? $detail : 'API unavailable.',
			'code'    => 'replicate_http',
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function resolve_model( string $slug ): array {
		$slug  = trim( $slug );
		$model = ReplicateModels::of( $slug );
		if ( $model === null ) {
			$model = ReplicateModels::of( ReplicateModels::default_slug() );
		}
		if ( $model === null ) {
			throw new StudioException( 'Unknown Replicate model.', 'replicate_model' );
		}
		return $model;
	}

	/**
	 * @param array<string, mixed> $model
	 * @return array<string, mixed>
	 */
	private function with_schema( array $model ): array {
		$cached = get_transient( $this->schema_key( (string) $model['slug'] ) );
		if ( is_array( $cached ) ) {
			return $this->apply_schema( $model, $cached );
		}
		try {
			$res = $this->http->get(
				$this->base() . '/models/' . rawurlencode( (string) $model['owner'] ) . '/' . rawurlencode( (string) $model['name'] ),
				$this->auth_headers( false ),
				20
			);
			if ( $res['status'] >= 200 && $res['status'] < 300 && is_array( $res['json'] ) ) {
				set_transient( $this->schema_key( (string) $model['slug'] ), $res['json'], 6 * HOUR_IN_SECONDS );
				return $this->apply_schema( $model, $res['json'] );
			}
		} catch ( \Throwable $e ) {
			$this->logger->debug( 'Replicate schema skipped.', [ 'error' => $e->getMessage() ] );
		}
		return $model;
	}

	/**
	 * @param array<string, mixed> $model
	 * @param array<string, mixed> $payload
	 * @return array<string, mixed>
	 */
	private function apply_schema( array $model, array $payload ): array {
		$props = $this->input_properties( $payload );
		$aspects = $this->enum_of( $props, 'aspect_ratio' );
		if ( $aspects !== [] ) {
			$wanted = [];
			foreach ( ReplicateModels::aspect_options() as $opt ) {
				if ( in_array( $opt, $aspects, true ) ) {
					$wanted[] = $opt;
				}
			}
			if ( $wanted !== [] ) {
				$model['aspects'] = $wanted;
			}
		}
		$pix = $this->enum_of( $props, (string) $model['pixels_param'] );
		if ( $pix !== [] ) {
			$wanted = [];
			foreach ( ReplicateModels::pixel_menu() as $opt ) {
				if ( $this->enum_has( $pix, $opt ) ) {
					$wanted[] = ReplicateModels::normalize_pixels( $opt );
				}
			}
			if ( $wanted !== [] ) {
				$model['pixels'] = array_values( array_unique( $wanted ) );
			}
		}
		return $model;
	}

	/**
	 * @param array<string, mixed> $payload
	 * @return array<string, mixed>
	 */
	private function input_properties( array $payload ): array {
		$schema = null;
		if ( isset( $payload['latest_version']['openapi_schema'] ) && is_array( $payload['latest_version']['openapi_schema'] ) ) {
			$schema = $payload['latest_version']['openapi_schema'];
		}
		if ( ! is_array( $schema ) ) {
			return [];
		}
		if ( isset( $schema['components']['schemas']['Input']['properties'] ) && is_array( $schema['components']['schemas']['Input']['properties'] ) ) {
			return $schema['components']['schemas']['Input']['properties'];
		}
		return [];
	}

	/**
	 * @param array<string, mixed> $props
	 * @return string[]
	 */
	private function enum_of( array $props, string $field ): array {
		if ( ! isset( $props[ $field ] ) || ! is_array( $props[ $field ] ) ) {
			return [];
		}
		$enum = isset( $props[ $field ]['enum'] ) && is_array( $props[ $field ]['enum'] ) ? $props[ $field ]['enum'] : [];
		$out  = [];
		foreach ( $enum as $item ) {
			if ( is_scalar( $item ) ) {
				$out[] = (string) $item;
			}
		}
		return $out;
	}

	/**
	 * @param string[] $enum
	 */
	private function enum_has( array $enum, string $want ): bool {
		$want_n = ReplicateModels::normalize_pixels( $want );
		foreach ( $enum as $item ) {
			if ( ReplicateModels::normalize_pixels( (string) $item ) === $want_n || (string) $item === $want ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	private function create_prediction( string $slug, array $input ): array {
		$parts = explode( '/', $slug, 2 );
		if ( count( $parts ) !== 2 ) {
			throw new StudioException( 'Invalid Replicate model id.', 'replicate_model' );
		}
		$url = $this->base() . '/models/' . rawurlencode( $parts[0] ) . '/' . rawurlencode( $parts[1] ) . '/predictions';
		$this->logger->debug(
			'Replicate prediction.',
			[
				'model'  => $slug,
				'aspect' => isset( $input['aspect_ratio'] ) ? $input['aspect_ratio'] : '',
			]
		);
		$headers = $this->auth_headers( true );
		$headers['Prefer'] = 'wait=60';
		$res     = $this->http->post_json( $url, $headers, [ 'input' => $input ], 70 );
		$this->throw_http( $res );
		if ( ! is_array( $res['json'] ) ) {
			throw new StudioException( 'Replicate returned an empty prediction.', 'replicate_empty' );
		}
		return $res['json'];
	}

	/**
	 * @param array<string, mixed> $pred
	 * @return array<string, mixed>
	 */
	private function wait_until_done( array $pred ): array {
		$status = isset( $pred['status'] ) ? (string) $pred['status'] : '';
		if ( in_array( $status, [ 'succeeded', 'failed', 'canceled' ], true ) ) {
			return $pred;
		}
		$id  = isset( $pred['id'] ) ? (string) $pred['id'] : '';
		$get = '';
		if ( isset( $pred['urls']['get'] ) ) {
			$get = (string) $pred['urls']['get'];
		}
		if ( $get === '' && $id !== '' ) {
			$get = $this->base() . '/predictions/' . rawurlencode( $id );
		}
		if ( $get === '' ) {
			throw new StudioException( 'Replicate prediction has no status URL.', 'replicate_empty' );
		}
		$this->assert_api_url( $get );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 360 );
		}
		$deadline = time() + 300;
		$delay    = 2;
		while ( time() < $deadline ) {
			sleep( $delay );
			try {
				$res = $this->http->get( $get, $this->auth_headers( false ), 30 );
			} catch ( \Throwable $e ) {
				$this->logger->debug( 'Replicate poll retry.', [ 'error' => $e->getMessage() ] );
				$delay = min( 8, $delay + 1 );
				continue;
			}
			if ( $res['status'] < 200 || $res['status'] >= 300 || ! is_array( $res['json'] ) ) {
				$delay = min( 8, $delay + 1 );
				continue;
			}
			$pred   = $res['json'];
			$status = isset( $pred['status'] ) ? (string) $pred['status'] : '';
			if ( in_array( $status, [ 'succeeded', 'failed', 'canceled' ], true ) ) {
				return $pred;
			}
			$delay = 2;
		}
		return $pred;
	}

	/**
	 * @param array<string, mixed> $pred
	 */
	private function output_url( array $pred ): string {
		$url = $this->find_file_url( isset( $pred['output'] ) ? $pred['output'] : null, 0 );
		if ( $url === '' ) {
			throw new StudioException( 'Replicate returned no image URL.', 'replicate_empty' );
		}
		return $url;
	}

	/**
	 * @param mixed $node
	 */
	private function find_file_url( $node, int $depth ): string {
		if ( $depth > 8 || $node === null ) {
			return '';
		}
		if ( is_string( $node ) ) {
			$node = trim( $node );
			if ( $node === '' ) {
				return '';
			}
			if ( strpos( $node, 'data:image/' ) === 0 ) {
				return $node;
			}
			if ( preg_match( '#https://[^\s\'"<>\\\\]+#', $node, $m ) ) {
				return rtrim( $m[0], '.,);]' );
			}
			$decoded = json_decode( $node, true );
			if ( is_array( $decoded ) ) {
				return $this->find_file_url( $decoded, $depth + 1 );
			}
			return '';
		}
		if ( ! is_array( $node ) ) {
			return '';
		}
		foreach ( [ 'url', 'href', 'uri', 'src' ] as $key ) {
			if ( isset( $node[ $key ] ) ) {
				$found = $this->find_file_url( $node[ $key ], $depth + 1 );
				if ( $found !== '' ) {
					return $found;
				}
			}
		}
		foreach ( $node as $value ) {
			$found = $this->find_file_url( $value, $depth + 1 );
			if ( $found !== '' ) {
				return $found;
			}
		}
		return '';
	}

	/**
	 * @param array{status:int,body:string,json:?array} $res
	 */
	private function throw_http( array $res ): void {
		$status = (int) $res['status'];
		if ( $status >= 200 && $status < 300 ) {
			return;
		}
		$map = $this->map_status( $status, $res['json'] );
		if ( $status === 400 ) {
			$detail = $this->api_error_text( $res['json'] );
			throw new StudioException( $detail !== '' ? $detail : 'Invalid Replicate parameters.', 'replicate_bad_request' );
		}
		if ( $status === 404 ) {
			throw new StudioException( 'Replicate model or endpoint not found.', 'replicate_not_found' );
		}
		if ( $status === 429 ) {
			throw new StudioException( 'Replicate rate limit. Try again later.', 'replicate_rate_limit' );
		}
		throw new StudioException( $map['message'], $map['code'] );
	}

	/**
	 * @param array<string, mixed> $pred
	 */
	private function prediction_error( array $pred ): string {
		if ( isset( $pred['error'] ) && is_string( $pred['error'] ) && $pred['error'] !== '' ) {
			return (string) $pred['error'];
		}
		return 'Replicate generation failed.';
	}

	/**
	 * @param array<string, mixed>|null $json
	 */
	private function api_error_text( ?array $json ): string {
		if ( $json === null ) {
			return '';
		}
		if ( isset( $json['detail'] ) && is_string( $json['detail'] ) ) {
			return $json['detail'];
		}
		if ( isset( $json['title'] ) && is_string( $json['title'] ) ) {
			return $json['title'];
		}
		if ( isset( $json['error'] ) && is_string( $json['error'] ) ) {
			return $json['error'];
		}
		return '';
	}

	private function download_output( string $url ): string {
		$host = strtolower( rtrim( (string) wp_parse_url( $url, PHP_URL_HOST ), '.' ) );
		$api  = $host === 'api.replicate.com' || $this->host_matches( $host, 'api.replicate.com' );
		try {
			return $this->http->download( $url, $api ? $this->auth_headers( false ) : [], 120 );
		} catch ( StudioException $e ) {
			if ( $api ) {
				return $this->http->download( $url, [], 120 );
			}
			try {
				return $this->http->download( $url, $this->auth_headers( false ), 120 );
			} catch ( StudioException $e2 ) {
				throw $e;
			}
		}
	}

	private function assert_trusted_url( string $url ): void {
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		$host   = strtolower( rtrim( (string) wp_parse_url( $url, PHP_URL_HOST ), '.' ) );
		if ( $scheme !== 'https' || $host === '' ) {
			throw new StudioException( 'Replicate image URL must be HTTPS.', 'replicate_ssrf' );
		}
		$roots = [
			'replicate.delivery',
			'replicate.com',
			'replicate.cloud',
			'fly.dev',
			'storage.googleapis.com',
			'googleapis.com',
			'googleusercontent.com',
			'cloudflarestorage.com',
			'r2.dev',
			'amazonaws.com',
			'cloudfront.net',
		];
		$ok = false;
		foreach ( $roots as $root ) {
			if ( $this->host_matches( $host, $root ) ) {
				$ok = true;
				break;
			}
		}
		if ( ! $ok && function_exists( 'wp_http_validate_url' ) && wp_http_validate_url( $url ) ) {
			$ok = true;
		}
		if ( ! $ok ) {
			throw new StudioException( 'Replicate returned an untrusted image host (' . $host . ').', 'replicate_ssrf' );
		}
		$this->logger->debug( 'Replicate output host.', [ 'host' => $host ] );
	}

	private function host_matches( string $host, string $root ): bool {
		if ( $host === $root ) {
			return true;
		}
		$suffix = '.' . $root;
		$len    = strlen( $suffix );
		return strlen( $host ) >= $len && substr( $host, -$len ) === $suffix;
	}

	private function bytes_from_data_url( string $url ): string {
		$parts = explode( ',', $url, 2 );
		if ( count( $parts ) !== 2 || $parts[1] === '' ) {
			throw new StudioException( 'Replicate data URL was empty.', 'replicate_empty' );
		}
		$bytes = base64_decode( $parts[1], true );
		if ( $bytes === false || $bytes === '' ) {
			throw new StudioException( 'Could not decode Replicate image.', 'replicate_empty' );
		}
		return $bytes;
	}

	private function mime_from_data_url( string $url ): string {
		$head = strtolower( (string) strtok( $url, ';' ) );
		if ( strpos( $head, 'image/jpeg' ) !== false ) {
			return 'image/jpeg';
		}
		if ( strpos( $head, 'image/png' ) !== false ) {
			return 'image/png';
		}
		if ( strpos( $head, 'image/gif' ) !== false ) {
			return 'image/gif';
		}
		return 'image/webp';
	}

	private function assert_api_url( string $url ): void {
		$host   = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		if ( $scheme !== 'https' || $host !== 'api.replicate.com' ) {
			$base_host = strtolower( (string) wp_parse_url( $this->base(), PHP_URL_HOST ) );
			if ( $scheme !== 'https' || $host === '' || $host !== $base_host ) {
				throw new StudioException( 'Untrusted Replicate status URL.', 'replicate_ssrf' );
			}
		}
	}

	private function mime_from_url( string $url ): string {
		$path = strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		if ( substr( $path, -4 ) === '.png' ) {
			return 'image/png';
		}
		if ( substr( $path, -4 ) === '.jpg' || substr( $path, -5 ) === '.jpeg' ) {
			return 'image/jpeg';
		}
		if ( substr( $path, -4 ) === '.gif' ) {
			return 'image/gif';
		}
		return 'image/webp';
	}

	/**
	 * @return array<string, string>
	 */
	private function auth_headers( bool $json ): array {
		$key = $this->api_key();
		if ( $key === '' ) {
			throw new StudioException( 'Replicate API key is missing.', 'replicate_key_missing' );
		}
		$headers = [ 'Authorization' => 'Bearer ' . $key ];
		if ( $json ) {
			$headers['Content-Type'] = 'application/json';
		}
		return $headers;
	}

	private function api_key(): string {
		return $this->settings->credential( 'replicate', 'api_key' );
	}

	private function base(): string {
		$endpoint = $this->settings->credential( 'replicate', 'endpoint' );
		if ( $endpoint === '' ) {
			$endpoint = 'https://api.replicate.com/v1';
		}
		return rtrim( $endpoint, '/' );
	}

	private function schema_key( string $slug ): string {
		return 'emis_replicate_schema_' . md5( $slug );
	}
}
