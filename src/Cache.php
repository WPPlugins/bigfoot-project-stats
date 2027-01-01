<?php
namespace Bigfoot\ProjectStats;

defined( 'ABSPATH' ) || exit;

/**
 * One non-autoloaded options row per site; database CAS coordinates all workers.
 * No transient index, extra tables, cron jobs, object-cache ownership or unbounded
 * per-slug options. A lease is a short-lived claim, not a blocking mutex.
 */
final class Cache {
	const KEY = 'ibfbps_cache_v1';
	const FRESH = 86400;
	const INTERVAL_KEY = 'ibfbps_refresh_hours';
	const HOURS = array( '24', '48', '72' );

	public static function valid_hours( $value ): bool {
		return ( is_string( $value ) || is_int( $value ) ) && in_array( (string) $value, self::HOURS, true );
	}

	public static function refresh_hours(): string {
		$value = get_option( self::INTERVAL_KEY, '24' );
		return self::valid_hours( $value ) ? (string) $value : '24';
	}

	private static function freshness(): int {
		return (int) self::refresh_hours() * HOUR_IN_SECONDS;
	}
	const STALE = 604800;
	const BACKOFF = 900;
	const MANUAL_COOLDOWN = 3600;
	const LEASE = 30;
	const CAP = 128;
	const BUDGET = 4;
	const SITE_BUDGET = 32;
	private int $requests = 0;
	private Provider $provider;

	public function __construct( ?Provider $provider = null ) {
		$this->provider = $provider ?? new Provider();
	}

	private static function empty_state(): array {
		return array( 'entries' => array(), 'window' => 0, 'starts' => 0 );
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic CAS uses authoritative options row; no cached lock ownership.
	private static function read(): array {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::KEY ) );
		if ( null === $raw ) {
			return array( null, self::empty_state() );
		}
		$state = json_decode( $raw, true, 16 );
		if ( ! is_array( $state ) || ! isset( $state['entries'], $state['window'], $state['starts'] ) || ! is_array( $state['entries'] ) || count( $state['entries'] ) > self::CAP ) {
			$state = self::empty_state();
		}
		foreach ( $state['entries'] as $key => $entry ) {
			if ( ! is_array( $entry ) || ! is_string( $key ) ) {
				unset( $state['entries'][ $key ] );
				continue;
			}
			if ( isset( $entry['data'] ) ) {
				$d = $entry['data'];
				if ( ! is_array( $d ) || ! isset( $d['type'], $d['slug'], $d['fields'], $d['quality'] ) || ! is_string( $d['type'] ) || ! is_string( $d['slug'] ) || ! is_array( $d['fields'] ) || ! is_array( $d['quality'] ) || $key !== $d['type'] . ':' . $d['slug'] ) {
					unset( $state['entries'][ $key ]['data'], $state['entries'][ $key ]['fetched'] );
				}
			}
		}
		return array( $raw, $state );
	}

	private static function cas( ?string $before, array $state ): bool {
		global $wpdb;
		$state['revision'] = wp_generate_uuid4();
		$after = wp_json_encode( $state );
		if ( ! is_string( $after ) || strlen( $after ) > 262144 ) {
			return false;
		}
		if ( null === $before ) {
			$result = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::KEY, $after ) );
		} else {
			$result = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $after, self::KEY, $before ) );
		}
		if ( 1 === $result ) {
			wp_cache_delete( self::KEY, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			return true;
		}
		return false;
	}

	private static function clear_site( bool $uninstall ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", self::KEY ) );
		wp_cache_delete( self::KEY, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		if ( $uninstall ) {
			delete_option( self::INTERVAL_KEY );
		}
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

	public static function cleanup( bool $network_wide = false, bool $uninstall = false ): void {
		if ( ! is_multisite() || ! $network_wide ) {
			self::clear_site( $uninstall );
			return;
		}
		for ( $offset = 0; ; $offset += 100 ) {
			$sites = get_sites( array( 'fields' => 'ids', 'number' => 100, 'offset' => $offset ) );
			foreach ( $sites as $site ) {
				switch_to_blog( (int) $site );
				try {
					self::clear_site( $uninstall );
				} finally {
					restore_current_blog();
				}
			}
			if ( count( $sites ) < 100 ) {
				break;
			}
		}
	}

	private static function result( array $e, int $now ): array {
		$at = (int) ( $e['fetched'] ?? 0 );
		if ( $at > 0 && $at <= $now && $now - $at <= self::STALE && is_array( $e['data'] ?? null ) ) {
			return array( 'status' => $now - $at < self::freshness() ? 'fresh' : 'stale', 'fetched' => $at, 'data' => $e['data'] );
		}
		return array( 'status' => 'unavailable', 'fetched' => null, 'data' => null );
	}

	private static function prune( array &$state, int $now ): void {
		foreach ( $state['entries'] as $key => &$e ) {
			if ( (int) ( $e['lease_until'] ?? 0 ) <= $now && (int) ( $e['retry'] ?? 0 ) <= $now && (int) ( $e['manual_at'] ?? 0 ) <= $now - self::MANUAL_COOLDOWN && 'unavailable' === self::result( $e, $now )['status'] ) {
				unset( $state['entries'][ $key ] );
			} elseif ( 'unavailable' === self::result( $e, $now )['status'] ) {
				unset( $e['data'], $e['fetched'] );
			}
		}
		unset( $e );
	}

	public function get( array $id ): array {
		return $this->refresh( $id, false );
	}

	/** Only the authenticated settings POST handler invokes this entry point. */
	public function sync( array $id ): array {
		if ( ! current_user_can( 'manage_options' ) || is_network_admin() ) {
			return self::with_outcome( self::result( array(), time() ), true, 'forbidden' );
		}
		return $this->refresh( $id, true );
	}

	private static function with_outcome( array $result, bool $manual, string $outcome ): array {
		if ( $manual ) {
			$result['outcome'] = $outcome;
		}
		return $result;
	}

	private function refresh( array $id, bool $manual ): array {
		if ( Provider::identity( $id['type'] ?? null, $id['slug'] ?? null ) !== $id ) {
			return self::with_outcome( self::result( array(), time() ), $manual, 'invalid' );
		}
		$key = $id['type'] . ':' . $id['slug'];
		$owner = wp_generate_uuid4();
		for ( $attempt = 0; $attempt < 5; ++$attempt ) {
			$now = time();
			list( $raw, $state ) = self::read();
			$e = $state['entries'][ $key ] ?? array();
			$result = self::result( $e, $now );
			if ( ! $manual && 'fresh' === $result['status'] ) {
				return $result;
			}
			if ( (int) ( $e['retry'] ?? 0 ) > $now ) {
				return self::with_outcome( $result, $manual, 'backoff' );
			}
			if ( (int) ( $e['lease_until'] ?? 0 ) > $now ) {
				return self::with_outcome( $result, $manual, 'inflight' );
			}
			if ( $manual && (int) ( $e['manual_at'] ?? 0 ) > $now - self::MANUAL_COOLDOWN ) {
				return self::with_outcome( $result, true, 'cooldown' );
			}
			if ( $this->requests >= self::BUDGET ) {
				return self::with_outcome( $result, $manual, 'budget' );
			}
			self::prune( $state, $now );
			if ( ! isset( $state['entries'][ $key ] ) && count( $state['entries'] ) >= self::CAP ) {
				return self::with_outcome( $result, $manual, 'capacity' );
			}
			if ( (int) $state['window'] <= $now - 60 || (int) $state['window'] > $now ) {
				$state['window'] = $now;
				$state['starts'] = 0;
			}
			if ( (int) $state['starts'] >= self::SITE_BUDGET ) {
				return self::with_outcome( $result, $manual, 'budget' );
			}
			$e = $state['entries'][ $key ] ?? array();
			$e['owner'] = $owner;
			$e['lease_until'] = $now + self::LEASE;
			// Claim cooldown, lease and site budget together, immediately before dispatch.
			if ( $manual ) {
				$e['manual_at'] = $now;
			}
			$state['entries'][ $key ] = $e;
			++$state['starts'];
			if ( self::cas( $raw, $state ) ) {
				++$this->requests;
				$data = $this->provider->fetch( $id );
				return $this->complete( $key, $owner, $data, $manual );
			}
		}
		list( , $state ) = self::read();
		return self::with_outcome( self::result( $state['entries'][ $key ] ?? array(), time() ), $manual, 'deferred' );
	}

	private function complete( string $key, string $owner, ?array $data, bool $manual ): array {
		for ( $attempt = 0; $attempt < 5; ++$attempt ) {
			$now = time();
			list( $raw, $state ) = self::read();
			$e = $state['entries'][ $key ] ?? array();
			if ( ( $e['owner'] ?? null ) !== $owner || (int) ( $e['lease_until'] ?? 0 ) <= $now ) {
				return self::with_outcome( self::result( $e, $now ), $manual, 'deferred' );
			}
			unset( $e['owner'], $e['lease_until'] );
			if ( null !== $data ) {
				$last_manual = $e['manual_at'] ?? null;
				$e = array( 'data' => $data, 'fetched' => $now, 'retry' => 0 );
				if ( null !== $last_manual ) {
					$e['manual_at'] = $last_manual;
				}
			} else {
				$e['retry'] = $now + self::BACKOFF;
			}
			$state['entries'][ $key ] = $e;
			if ( self::cas( $raw, $state ) ) {
				return self::with_outcome( self::result( $e, $now ), $manual, null === $data ? 'failed' : 'updated' );
			}
		}
		list( , $state ) = self::read();
		return self::with_outcome( self::result( $state['entries'][ $key ] ?? array(), time() ), $manual, 'deferred' );
	}
}
