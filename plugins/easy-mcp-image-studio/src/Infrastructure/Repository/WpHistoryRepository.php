<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure\Repository;

use EasyMCP\ImageStudio\Domain\Repository\HistoryRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Repository\SettingsRepositoryInterface;

final class WpHistoryRepository implements HistoryRepositoryInterface {

	private const OPTION      = 'emis_history';
	private const LAST_OPTION = 'emis_last';

	private SettingsRepositoryInterface $settings;

	public function __construct( SettingsRepositoryInterface $settings ) {
		$this->settings = $settings;
	}

	public function push( array $entry ): void {
		$list = $this->all();
		$item = [
			'id'         => (string) time() . '-' . substr( md5( wp_json_encode( $entry ) ?: '' ), 0, 8 ),
			'kind'       => isset( $entry['kind'] ) ? sanitize_key( (string) $entry['kind'] ) : '',
			'service'    => isset( $entry['service'] ) ? sanitize_key( (string) $entry['service'] ) : '',
			'params'     => isset( $entry['params'] ) && is_array( $entry['params'] ) ? $entry['params'] : [],
			'result'     => isset( $entry['result'] ) && is_array( $entry['result'] ) ? $entry['result'] : [],
			'api'        => isset( $entry['api'] ) && is_array( $entry['api'] ) ? $entry['api'] : null,
			'created_at' => gmdate( 'c' ),
		];
		array_unshift( $list, $item );
		$limit = $this->cap();
		$list  = array_slice( $list, 0, $limit );
		update_option( self::OPTION, $list, false );
	}

	public function remember( string $kind, string $service, array $params, array $result ): void {
		$kind = sanitize_key( $kind );
		if ( $kind === '' ) {
			return;
		}
		$all = $this->last();
		$all[ $kind ] = [
			'kind'       => $kind,
			'service'    => sanitize_key( $service ),
			'params'     => $params,
			'result'     => $result,
			'created_at' => gmdate( 'c' ),
		];
		update_option( self::LAST_OPTION, $all, false );
	}

	public function last(): array {
		$stored = get_option( self::LAST_OPTION, [] );
		if ( ! is_array( $stored ) ) {
			return [];
		}
		$out = [];
		foreach ( $stored as $kind => $row ) {
			if ( is_array( $row ) ) {
				$out[ sanitize_key( (string) $kind ) ] = $row;
			}
		}
		return $out;
	}

	public function list( int $limit = 20 ): array {
		$out = $this->all();
		if ( $limit > 0 ) {
			$out = array_slice( $out, 0, $limit );
		}
		return $out;
	}

	public function all(): array {
		$stored = get_option( self::OPTION, [] );
		if ( ! is_array( $stored ) ) {
			return [];
		}
		$out = [];
		foreach ( $stored as $row ) {
			if ( is_array( $row ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	public function delete_ids( array $ids ): int {
		$want = [];
		foreach ( $ids as $id ) {
			$key = sanitize_text_field( (string) $id );
			if ( $key !== '' ) {
				$want[ $key ] = true;
			}
		}
		if ( $want === [] ) {
			return 0;
		}
		$kept    = [];
		$deleted = 0;
		foreach ( $this->all() as $row ) {
			$id = isset( $row['id'] ) ? (string) $row['id'] : '';
			if ( $id !== '' && isset( $want[ $id ] ) ) {
				$deleted++;
				continue;
			}
			$kept[] = $row;
		}
		update_option( self::OPTION, $kept, false );
		return $deleted;
	}

	public function clear(): void {
		update_option( self::OPTION, [], false );
		update_option( self::LAST_OPTION, [], false );
	}

	private function cap(): int {
		$cfg = $this->settings->get();
		$n   = isset( $cfg['history_limit'] ) ? (int) $cfg['history_limit'] : 50;
		if ( $n < 10 ) {
			return 10;
		}
		if ( $n > 200 ) {
			return 200;
		}
		return $n;
	}
}
