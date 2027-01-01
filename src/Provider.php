<?php
namespace Bigfoot\ProjectStats;

defined( 'ABSPATH' ) || exit;

/**
 * Fixed WordPress.org transport and provider-specific normalization.
 * No URL, headers or API options are accepted from the consumer.
 */
final class Provider {
	const FIELDS = array( 'name', 'downloaded', 'active_installs', 'version', 'last_updated', 'added', 'rating', 'num_ratings', 'requires', 'tested', 'requires_php' );
	const DEFAULT_FIELDS = array( 'name', 'downloaded', 'active_installs', 'version', 'last_updated' );

	public static function identity( $type, $slug ): ?array {
		if ( ! is_string( $type ) || ! is_string( $slug ) || strlen( $slug ) > 100 || strlen( $type ) > 10 ) {
			return null;
		}
		$type = strtolower( trim( $type ) );
		$slug = strtolower( trim( $slug ) );
		if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) || ! preg_match( '/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D', $slug ) ) {
			return null;
		}
		return array( 'type' => $type, 'slug' => $slug );
	}

	public static function source( array $id ): string {
		return 'https://wordpress.org/' . ( 'theme' === $id['type'] ? 'themes/' : 'plugins/' ) . $id['slug'] . '/';
	}

	public function fetch( array $id ): ?array {
		if ( self::identity( $id['type'] ?? null, $id['slug'] ?? null ) !== $id ) {
			return null;
		}
		$theme = 'theme' === $id['type'];
		$fields = array_fill_keys( array_merge( self::FIELDS, array( 'slug', 'creation_time' ) ), 1 );
		// Avoid unused potentially large descriptions, media and version lists.
		foreach ( array( 'sections', 'description', 'short_description', 'screenshots', 'banners', 'icons', 'versions', 'ratings', 'tags', 'reviews', 'downloadlink', 'contributors', 'homepage', 'author', 'author_profile', 'compatibility', 'template', 'parent', 'preview_url', 'screenshot_url' ) as $field ) {
			$fields[ $field ] = 0;
		}
		$query = http_build_query( array( 'action' => $theme ? 'theme_information' : 'plugin_information', 'request' => array( 'slug' => $id['slug'], 'fields' => $fields ) ), '', '&', PHP_QUERY_RFC3986 );
		$url = 'https://api.wordpress.org/' . ( $theme ? 'themes' : 'plugins' ) . '/info/1.2/?' . $query;
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout' => 3,
				'redirection' => 0,
				'limit_response_size' => 131072,
				'user-agent' => 'Bigfoot Project Stats/' . IBFBPS_VERSION,
				'headers' => array( 'Accept' => 'application/json' ),
				'sslverify' => true,
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$body = wp_remote_retrieve_body( $response );
		if ( ! is_string( $body ) || strlen( $body ) >= 131072 ) {
			return null;
		}
		$data = json_decode( $body, true, 16, JSON_BIGINT_AS_STRING );
		return is_array( $data ) ? self::normalize( $id, $data ) : null;
	}

	private static function integer( $value, int $max = PHP_INT_MAX ): ?int {
		if ( is_string( $value ) && preg_match( '/\A(?:0|[1-9][0-9]*)\z/D', $value ) ) {
			$value = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0, 'max_range' => $max ) ) );
		}
		return is_int( $value ) && $value >= 0 && $value <= $max ? $value : null;
	}

	/** WordPress.org reports rounded buckets, not exact counts. */
	private static function bucket( $value, string $type ): ?int {
		$max = 'theme' === $type ? 3000000 : 10000000;
		$n = self::integer( $value, $max );
		if ( null === $n || 0 === $n ) {
			return $n;
		}
		return preg_match( '/\A[1-9]0+\z/D', (string) $n ) ? $n : null;
	}

	/** Normalize date-only semantics; provider timestamps are GMT. */
	private static function date( $value, string $type, string $field ): ?string {
		if ( ! is_string( $value ) || strlen( $value ) > 40 || ! preg_match( '/\A(\d{4})-(\d{2})-(\d{2})(.*)\z/D', $value, $parts ) ) {
			return null;
		}
		if ( ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
			return null;
		}
		$tail = $parts[4];
		if ( 'theme' === $type && 'added' === $field ) {
			if ( ! preg_match( '/\A (?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]\z/D', $tail ) ) {
				return null;
			}
		} elseif ( 'plugin' === $type && 'last_updated' === $field && '' !== $tail ) {
			if ( ! preg_match( '/\A (?:0?[1-9]|1[0-2]):[0-5][0-9] ?(?:am|pm) GMT\z/iD', $tail ) && ! preg_match( '/\A (?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])? GMT\z/D', $tail ) ) {
				return null;
			}
		} elseif ( '' !== $tail ) {
			return null;
		}
		return substr( $value, 0, 10 );
	}

	private static function text( $value, string $field ): ?string {
		if ( ! is_string( $value ) || '' === trim( $value ) || strlen( $value ) > ( 'name' === $field ? 400 : 64 ) ) {
			return null;
		}
		if ( 'name' === $field ) {
			$value = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			// Entity decoding can turn an apparently non-empty name into whitespace.
			// Keep valid Unicode names, but require at least one visible non-space character.
			if ( 0 !== preg_match( '/[<>\x00-\x1f\x7f]/u', $value ) || 1 !== preg_match( '/[^\p{Z}\p{Cf}\s]/u', $value ) ) {
				return null;
			}
			return trim( $value );
		}
		return preg_match( '/\A[0-9A-Za-z][0-9A-Za-z._+\- ]{0,63}\z/D', $value ) ? $value : null;
	}

	/**
	 * All fields have a state; unavailable is never silently cast to zero.
	 * A malformed entire response or mismatched identity cannot replace LKG.
	 */
	public static function normalize( array $id, array $raw ): ?array {
		if ( ! isset( $raw['slug'] ) || $raw['slug'] !== $id['slug'] || array_key_exists( 'error', $raw ) || ! empty( $raw['closed'] ) || isset( $raw['status'] ) && in_array( $raw['status'], array( 'closed', 'disabled', 'suspended' ), true ) ) {
			return null;
		}
		$fields = array();
		$quality = array();
		foreach ( self::FIELDS as $field ) {
			$source = 'theme' === $id['type'] && 'added' === $field ? 'creation_time' : $field;
			if ( ! array_key_exists( $source, $raw ) || null === $raw[ $source ] ) {
				$fields[ $field ] = null;
				$quality[ $field ] = 'missing';
				continue;
			}
			$v = $raw[ $source ];
			switch ( $field ) {
				case 'downloaded':
				case 'num_ratings':
					$v = self::integer( $v );
					break;
				case 'active_installs':
					$v = self::bucket( $v, $id['type'] );
					break;
				case 'rating':
					$v = self::integer( $v, 100 );
					break;
				case 'last_updated':
				case 'added':
					$v = self::date( $v, $id['type'], $field );
					break;
				default:
					$v = self::text( $v, $field );
			}
			$fields[ $field ] = $v;
			$quality[ $field ] = null === $v ? 'invalid' : 'valid';
		}
		// A zero score with an unknown count cannot be identified as a genuine review.
		if ( 0 === $fields['num_ratings'] && null !== $fields['rating'] && 0 !== $fields['rating'] ) {
			$fields['rating'] = null;
			$quality['rating'] = 'invalid';
		} elseif ( 0 === $fields['rating'] && null === $fields['num_ratings'] ) {
			$fields['rating'] = null;
			$quality['rating'] = 'missing';
		}
		// Only the FINAL normalized snapshot may be published to the cache.
		// Cross-field normalization can invalidate the last usable field.
		if ( ! in_array( 'valid', $quality, true ) ) {
			return null;
		}
		return array( 'type' => $id['type'], 'slug' => $id['slug'], 'fields' => $fields, 'quality' => $quality );
	}
}
