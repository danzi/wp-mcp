<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Domain\Catalog;

use EasyMCP\ImageStudio\Domain\Pipeline\ChannelConfig;

/**
 * Single source of pick/generate services, credential fields, and size cards.
 */
final class ServiceCatalog {

	/**
	 * @return array<string, mixed>
	 */
	public function all(): array {
		return [
			'pick'     => array_values( $this->pick_services() ),
			'generate' => array_values( $this->generate_providers() ),
			'defaults' => $this->defaults(),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function defaults(): array {
		return [
			'pick_service'       => 'wikimedia',
			'pick_per_page'      => 12,
			'pick_orientation'   => 'landscape',
			'generate_provider'  => 'openai',
			'generate_model'     => 'gpt-image-2.6-flare',
			'generate_size'      => '1024x1024',
			'generate_aspect'    => '1:1',
			'generate_pixels'    => '1',
			'save_to_media'      => true,
			'pick_strip_meta'    => true,
			'pick_unify'         => true,
			'generate_strip_meta'=> true,
			'generate_unify'     => true,
			'library_strip_meta' => true,
			'library_unify'      => true,
			'strip_meta'         => true,
			'unify'              => true,
			'pipelines'          => [
				'pick'      => ChannelConfig::channel_defaults( 'pick' ),
				'generate'  => ChannelConfig::channel_defaults( 'generate' ),
				'library'   => ChannelConfig::channel_defaults( 'library' ),
			],
			'unify_crop'         => true,
			'unify_rotate'       => true,
			'unify_resize'       => true,
			'unify_color'        => true,
			'unify_grain'        => true,
			'unify_highlights'   => true,
			'crop_min'           => 2.0,
			'crop_max'           => 4.0,
			'rotate_min'         => 0.3,
			'rotate_max'         => 0.8,
			'resize_min'         => 1480,
			'resize_max'         => 1680,
			'jpeg_min'           => 86,
			'jpeg_max'           => 91,
			'grain_min'          => 1.0,
			'grain_max'          => 2.5,
			'color_amount'       => 6,
			'highlights_amount'  => 5,
			'history_limit'      => 50,
			// Caption stroke engine (Imagick): native up to threshold, then chosen thick method.
			'stroke_native_max'   => 11,
			'stroke_thick_method' => 'native', // native | morphology | ring
		];
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public function pick_services(): array {
		return [
			'wikimedia' => [
				'slug'        => 'wikimedia',
				'label'       => 'Wikimedia Commons',
				'price_label' => 'free',
				'kind'        => 'pick',
				'needs_key'   => false,
				'credentials' => [],
				'fields'      => [
					[ 'key' => 'query', 'label' => 'Search words', 'type' => 'text', 'required' => true ],
					[ 'key' => 'per_page', 'label' => 'Count', 'type' => 'integer', 'default' => 12, 'min' => 1, 'max' => 24 ],
				],
			],
			'unsplash'  => [
				'slug'        => 'unsplash',
				'label'       => 'Unsplash',
				'price_label' => 'free',
				'kind'        => 'pick',
				'needs_key'   => true,
				'credentials' => [
					[
						'key'   => 'access_key',
						'label' => 'Access Key (Client-ID)',
						'env'   => 'EMIS_UNSPLASH_ACCESS_KEY',
					],
				],
				'fields'      => [
					[ 'key' => 'query', 'label' => 'Search words', 'type' => 'text', 'required' => true ],
					[ 'key' => 'per_page', 'label' => 'Count', 'type' => 'integer', 'default' => 15, 'min' => 1, 'max' => 30 ],
					[
						'key'     => 'orientation',
						'label'   => 'Orientation',
						'type'    => 'select',
						'default' => 'landscape',
						'options' => [ 'landscape', 'portrait', 'squarish' ],
					],
				],
			],
		];
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public function generate_providers(): array {
		$openai_sizes = [
			$this->size_card( '1024x1024', 'Square', 1, 1, '1024 × 1024', '1:1', '1024 × 1024', 1024, 1024 ),
			$this->size_card( '1536x1024', 'Landscape', 3, 2, '1536 × 1024', '3:2', '1536 × 1024', 1536, 1024 ),
			$this->size_card( '1024x1536', 'Portrait', 2, 3, '1024 × 1536', '2:3', '1024 × 1536', 1024, 1536 ),
			$this->size_card( '1792x1024', 'Wide 16:9', 16, 9, '1792 × 1024', '16:9', '1792 × 1024', 1792, 1024 ),
			$this->size_card( '1024x1792', 'Tall 9:16', 9, 16, '1024 × 1792', '9:16', '1024 × 1792', 1024, 1792 ),
		];
		$grok_sizes = [];
		foreach (
			[
				[ '1:1', 'Square', 1, 1 ],
				[ '16:9', 'Wide', 16, 9 ],
				[ '9:16', 'Tall', 9, 16 ],
				[ '4:3', 'Photo', 4, 3 ],
				[ '3:4', 'Photo tall', 3, 4 ],
			] as $row
		) {
			$dim1k = $this->grok_dimensions( $row[0], '1k' );
			$dim2k = $this->grok_dimensions( $row[0], '2k' );
			$grok_sizes[] = $this->size_card(
				$row[0],
				$row[1],
				$row[2],
				$row[3],
				$row[0] . ' · 1k ' . $dim1k['label'] . ' / 2k ' . $dim2k['label'],
				$row[0],
				$dim1k['label'],
				$dim1k['width'],
				$dim1k['height']
			);
		}
		$openai_models = [
			$this->model( 'gpt-image-2.6-flare', 'GPT Image 2.6 Flare', 2, true ),
			$this->model( 'gpt-image-2.6-sunburst', 'GPT Image 2.6 Sunburst', 5, false ),
		];
		$grok_models = [
			array_merge( $this->model( 'grok-imagine-image', 'Grok Imagine Image', 2, true ), [ 'pixel_chips' => [ '1', '2' ] ] ),
			array_merge( $this->model( 'grok-imagine-image-2.0', 'Grok Imagine Image 2.0', 2, false ), [ 'pixel_chips' => [ '1', '2' ] ] ),
		];
		$replicate_models = $this->replicate_models();

		return [
			'openai' => [
				'slug'        => 'openai',
				'label'       => 'OpenAI Images',
				'kind'        => 'generate',
				'geometry'    => 'size',
				'endpoint'    => 'https://api.openai.com/v1',
				'needs_key'   => true,
				'credentials' => [
					[ 'key' => 'api_key', 'label' => 'API key', 'env' => 'EMIS_OPENAI_API_KEY' ],
					[ 'key' => 'endpoint', 'label' => 'Endpoint', 'env' => 'EMIS_OPENAI_ENDPOINT', 'default' => 'https://api.openai.com/v1' ],
				],
				'models'      => $openai_models,
				'sizes'       => $openai_sizes,
				'accepts'     => [
					'size_param'   => 'size',
					'size_format'  => 'WIDTHxHEIGHT',
					'size_example' => '1024x1536',
					'size_ids'     => $this->ids_of( $openai_sizes ),
					'model_ids'    => $this->slugs_of( $openai_models ),
					'dimensions'   => $this->openai_dimension_map( $openai_sizes ),
					'notes'        => 'Pass sizes[].id as size. Portrait closest to 2:3 is 1024x1536. sizes[].width/height and accepts.dimensions are exact pixels.',
				],
				'fields'      => [
					[ 'key' => 'prompt', 'label' => 'Prompt', 'type' => 'textarea', 'required' => true ],
					[ 'key' => 'model', 'label' => 'Model', 'type' => 'model' ],
					[ 'key' => 'size', 'label' => 'Size', 'type' => 'size' ],
				],
			],
			'grok'   => [
				'slug'        => 'grok',
				'label'       => 'Grok Images (xAI)',
				'kind'        => 'generate',
				'geometry'    => 'aspect',
				'endpoint'    => 'https://api.x.ai/v1',
				'needs_key'   => true,
				'credentials' => [
					[ 'key' => 'api_key', 'label' => 'API key', 'env' => 'EMIS_GROK_API_KEY' ],
					[ 'key' => 'endpoint', 'label' => 'Endpoint', 'env' => 'EMIS_GROK_ENDPOINT', 'default' => 'https://api.x.ai/v1' ],
				],
				'models'      => $grok_models,
				'sizes'       => $grok_sizes,
				'pixel_chips' => [ '1', '2' ],
				'accepts'     => [
					'size_param'   => 'size',
					'size_format'  => 'aspect@1k|2k',
					'size_example' => '3:4@1k',
					'size_ids'     => [ '1:1@1k', '1:1@2k', '16:9@1k', '16:9@2k', '9:16@1k', '9:16@2k', '4:3@1k', '4:3@2k', '3:4@1k', '3:4@2k' ],
					'pixels_k'     => [ '1k', '2k' ],
					'model_ids'    => $this->slugs_of( $grok_models ),
					'dimensions'   => $this->grok_dimension_map(),
					'notes'        => 'Cards are aspect only. Pick 1k or 2k separately. Size still aspect@1k, e.g. 3:4@1k. No 2:3; closest vertical is 3:4. dimensions maps each size_id to real width×height (1k long≈1024, 2k long≈2048).',
				],
				'fields'      => [
					[ 'key' => 'prompt', 'label' => 'Prompt', 'type' => 'textarea', 'required' => true ],
					[ 'key' => 'model', 'label' => 'Model', 'type' => 'model' ],
					[ 'key' => 'size', 'label' => 'Size', 'type' => 'size' ],
				],
			],
			'replicate' => [
				'slug'        => 'replicate',
				'label'       => 'Replicate',
				'kind'        => 'generate',
				'geometry'    => 'aspect_pixels',
				'endpoint'    => 'https://api.replicate.com/v1',
				'needs_key'   => true,
				'has_test'    => true,
				'credentials' => [
					[ 'key' => 'api_key', 'label' => 'Replicate API Key', 'env' => 'EMIS_REPLICATE_API_KEY' ],
					[ 'key' => 'endpoint', 'label' => 'Replicate API Endpoint', 'env' => 'EMIS_REPLICATE_ENDPOINT', 'default' => 'https://api.replicate.com/v1' ],
				],
				'models'      => $replicate_models,
				'sizes'       => $this->replicate_size_cards( ReplicateModels::of( ReplicateModels::default_slug() ) ),
				'aspects'     => ReplicateModels::aspect_options(),
				'pixels'      => ReplicateModels::pixel_menu(),
				'accepts'     => [
					'size_param'      => 'size',
					'size_format'     => 'aspect@megapixels',
					'size_example'    => '2:3@1',
					'aspects'         => ReplicateModels::aspect_options(),
					'pixels'          => ReplicateModels::pixel_menu(),
					'pixels_by_model' => $this->replicate_pixels_by_model( $replicate_models ),
					'dimensions_by_model' => $this->replicate_dimensions_by_model( $replicate_models ),
					'model_ids'       => $this->slugs_of( $replicate_models ),
					'notes'           => 'MCP size is aspect@MP, e.g. 2:3@1. Optional aspect_ratio + pixels override size. Klein: 0.25–2. Schnell: 0.25 and 1 only. dimensions_by_model maps aspect@MP → real width×height (approx, ×16 grid).',
				],
				'fields'      => [
					[ 'key' => 'prompt', 'label' => 'Prompt', 'type' => 'textarea', 'required' => true ],
					[ 'key' => 'model', 'label' => 'Model', 'type' => 'model' ],
					[ 'key' => 'size', 'label' => 'Size', 'type' => 'size' ],
				],
			],
		];
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function replicate_models(): array {
		$out = [];
		foreach ( ReplicateModels::all() as $model ) {
			$dim_map = ReplicateModels::dimension_map( $model );
			$out[] = [
				'slug'                 => $model['slug'],
				'label'                => $model['label'],
				'price_label'          => $model['price_label'],
				'rate_cents'           => 0,
				'is_default'           => ! empty( $model['is_default'] ),
				'pixels_param'         => $model['pixels_param'],
				'aspects'              => $model['aspects'],
				'pixels'               => $model['pixels'],
				'price_mode'           => $model['price_mode'],
				'price_usd_per_mp'     => $model['price_usd_per_mp'],
				'price_usd_per_image'  => $model['price_usd_per_image'],
				'sizes'                => $this->replicate_size_cards( $model ),
				'dimensions'           => $dim_map,
				'accepts'              => [
					'size_format'  => 'aspect@megapixels',
					'size_example' => ReplicateModels::size_id( (string) $model['default_aspect'], (string) $model['default_pixels'] ),
					'aspects'      => $model['aspects'],
					'pixels'       => $model['pixels'],
					'pixels_param' => $model['pixels_param'],
					'dimensions'   => $dim_map,
				],
			];
		}
		return $out;
	}

	/**
	 * @param array<string, mixed>|null $model
	 * @return array<int, array<string, mixed>>
	 */
	private function replicate_size_cards( ?array $model ): array {
		$out = [];
		foreach ( ReplicateModels::size_cards( $model ) as $card ) {
			$out[] = $this->size_card(
				(string) $card['id'],
				(string) $card['label'],
				(int) $card['ratio_w'],
				(int) $card['ratio_h'],
				(string) $card['caption'],
				(string) $card['aspect'],
				(string) $card['resolution'],
				isset( $card['width'] ) ? (int) $card['width'] : null,
				isset( $card['height'] ) ? (int) $card['height'] : null
			);
		}
		return $out;
	}

	/**
	 * @return array<string, array{width:int,height:int,label:string,tier:string}>
	 */
	private function grok_dimension_map(): array {
		$aspects = [ '1:1', '16:9', '9:16', '4:3', '3:4' ];
		$out     = [];
		foreach ( $aspects as $aspect ) {
			foreach ( [ '1k', '2k' ] as $tier ) {
				$dim = $this->grok_dimensions( $aspect, $tier );
				$key = $aspect . '@' . $tier;
				$out[ $key ] = [
					'width'  => $dim['width'],
					'height' => $dim['height'],
					'label'  => $dim['label'],
					'tier'   => $tier,
				];
			}
		}
		return $out;
	}

	/**
	 * @param array<int, array<string, mixed>> $sizes
	 * @return array<string, array{width:int,height:int,label:string}>
	 */
	private function openai_dimension_map( array $sizes ): array {
		$out = [];
		foreach ( $sizes as $card ) {
			if ( empty( $card['id'] ) ) {
				continue;
			}
			$w = isset( $card['width'] ) ? (int) $card['width'] : 0;
			$h = isset( $card['height'] ) ? (int) $card['height'] : 0;
			if ( $w < 1 || $h < 1 ) {
				continue;
			}
			$out[ (string) $card['id'] ] = [
				'width'  => $w,
				'height' => $h,
				'label'  => $w . ' × ' . $h,
			];
		}
		return $out;
	}

	/**
	 * @param array<int, array<string, mixed>> $models
	 * @return array<string, array<string, array{width:int,height:int,label:string,megapixels:string}>>
	 */
	private function replicate_dimensions_by_model( array $models ): array {
		$out = [];
		foreach ( $models as $model ) {
			if ( empty( $model['slug'] ) ) {
				continue;
			}
			$slug = (string) $model['slug'];
			$meta = ReplicateModels::of( $slug );
			$out[ $slug ] = ReplicateModels::dimension_map( $meta !== null ? $meta : $model );
		}
		return $out;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function pick( string $slug ): ?array {
		$list = $this->pick_services();
		return isset( $list[ $slug ] ) ? $list[ $slug ] : null;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function generate( string $slug ): ?array {
		$list = $this->generate_providers();
		return isset( $list[ $slug ] ) ? $list[ $slug ] : null;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function size_of( string $provider, string $id ): ?array {
		$gen = $this->generate( $provider );
		if ( $gen === null ) {
			return null;
		}
		foreach ( $gen['sizes'] as $card ) {
			if ( (string) $card['id'] === $id ) {
				return $card;
			}
		}
		return null;
	}

	public function resolve_model( string $provider, string $slug ): string {
		$slug = trim( $slug );
		$alias = [
			'gpt-image-1'              => 'gpt-image-2.6-flare',
			'gpt-image-1.0'            => 'gpt-image-2.6-flare',
			'gpt-image-1-mini'         => 'gpt-image-2.6-flare',
			'gpt-image-1.5'            => 'gpt-image-2.6-flare',
			'dall-e-3'                 => 'gpt-image-2.6-flare',
			'gpt-image-2'              => 'gpt-image-2.6-flare',
			'gpt-image-2.5-flare'      => 'gpt-image-2.6-flare',
			'gpt-image-2.5-sunburst'   => 'gpt-image-2.6-sunburst',
		];
		if ( isset( $alias[ $slug ] ) ) {
			$slug = $alias[ $slug ];
		}
		$gen = $this->generate( $provider );
		if ( $gen === null ) {
			return $slug;
		}
		foreach ( $gen['models'] as $model ) {
			if ( (string) $model['slug'] === $slug ) {
				return $slug;
			}
		}
		return $this->default_model( $provider );
	}

	public function default_model( string $provider ): string {
		$gen = $this->generate( $provider );
		if ( $gen === null ) {
			return '';
		}
		foreach ( $gen['models'] as $model ) {
			if ( ! empty( $model['is_default'] ) ) {
				return (string) $model['slug'];
			}
		}
		return isset( $gen['models'][0]['slug'] ) ? (string) $gen['models'][0]['slug'] : '';
	}

	public function default_size( string $provider ): string {
		$gen = $this->generate( $provider );
		if ( $gen === null ) {
			return '';
		}
		if ( isset( $gen['geometry'] ) && $gen['geometry'] === 'aspect_pixels' ) {
			return '1:1@1';
		}
		if ( isset( $gen['geometry'] ) && $gen['geometry'] === 'aspect' ) {
			return '1:1@1k';
		}
		if ( empty( $gen['sizes'][0]['id'] ) ) {
			return '';
		}
		return (string) $gen['sizes'][0]['id'];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function model( string $slug, string $label, int $rate_cents, bool $is_default ): array {
		$price = $rate_cents > 0 ? ( '~' . $rate_cents . '¢/img' ) : 'free';
		return [
			'slug'        => $slug,
			'label'       => $label,
			'price_label' => $price,
			'rate_cents'  => $rate_cents,
			'is_default'  => $is_default,
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	/**
	 * @param array<int, array<string, mixed>> $models
	 * @return array<string, string[]>
	 */
	private function replicate_pixels_by_model( array $models ): array {
		$out = [];
		foreach ( $models as $model ) {
			if ( empty( $model['slug'] ) ) {
				continue;
			}
			$out[ (string) $model['slug'] ] = isset( $model['pixels'] ) && is_array( $model['pixels'] )
				? array_values( $model['pixels'] )
				: ReplicateModels::pixel_menu();
		}
		return $out;
	}

	/**
	 * @param array<int, array<string, mixed>> $rows
	 * @return string[]
	 */
	private function ids_of( array $rows ): array {
		$out = [];
		foreach ( $rows as $row ) {
			if ( isset( $row['id'] ) ) {
				$out[] = (string) $row['id'];
			}
		}
		return $out;
	}

	/**
	 * @param array<int, array<string, mixed>> $rows
	 * @return string[]
	 */
	private function slugs_of( array $rows ): array {
		$out = [];
		foreach ( $rows as $row ) {
			if ( isset( $row['slug'] ) ) {
				$out[] = (string) $row['slug'];
			}
		}
		return $out;
	}

	/**
	 * @return array{id:string,label:string,caption:string,ratio_w:int,ratio_h:int,aspect:string,resolution:string,width:?int,height:?int}
	 */
	private function size_card( string $id, string $label, int $w, int $h, string $caption, string $aspect = '', string $resolution = '', ?int $width = null, ?int $height = null ): array {
		$aspect_s = $aspect !== '' ? $aspect : ( $w . ':' . $h );
		// Derive numeric pixels from caption/id when not passed (OpenAI WIDTHxHEIGHT).
		if ( $width === null || $height === null ) {
			$parsed = $this->parse_pixel_pair( $resolution !== '' ? $resolution : $caption );
			if ( $parsed === null ) {
				$parsed = $this->parse_pixel_pair( $id );
			}
			if ( $parsed !== null ) {
				$width  = $parsed['width'];
				$height = $parsed['height'];
				if ( $resolution === '' ) {
					$resolution = $parsed['width'] . ' × ' . $parsed['height'];
				}
			}
		}
		return [
			'id'         => $id,
			'label'      => $label,
			'caption'    => $caption,
			'ratio_w'    => $w,
			'ratio_h'    => $h,
			'aspect'     => $aspect_s,
			'resolution' => $resolution,
			'width'      => $width,
			'height'     => $height,
		];
	}

	/**
	 * Grok 1k ≈ long side 1024, 2k ≈ long side 2048 (API uses semantic tiers; square is exact).
	 *
	 * @return array{width:int,height:int,label:string}
	 */
	private function grok_dimensions( string $aspect, string $tier ): array {
		$tier  = strtolower( trim( $tier ) );
		$long  = ( $tier === '2k' ) ? 2048 : 1024;
		$parts = explode( ':', $aspect, 2 );
		$rw    = max( 1.0, (float) ( $parts[0] ?? 1 ) );
		$rh    = max( 1.0, (float) ( $parts[1] ?? 1 ) );
		if ( $rw >= $rh ) {
			$w = $long;
			$h = (int) round( $long * $rh / $rw );
		} else {
			$h = $long;
			$w = (int) round( $long * $rw / $rh );
		}
		$w = max( 2, $w - ( $w % 2 ) );
		$h = max( 2, $h - ( $h % 2 ) );
		return [
			'width'  => $w,
			'height' => $h,
			'label'  => $w . ' × ' . $h,
		];
	}

	/**
	 * @return array{width:int,height:int}|null
	 */
	private function parse_pixel_pair( string $raw ): ?array {
		$raw = trim( $raw );
		if ( preg_match( '/^(\d+)\s*[x×]\s*(\d+)$/ui', $raw, $m ) ) {
			return [
				'width'  => (int) $m[1],
				'height' => (int) $m[2],
			];
		}
		return null;
	}
}
