<?php
namespace Bigfoot\ProjectStats;

defined( 'ABSPATH' ) || exit;

/** One render contract for native blocks and shortcodes. */
final class Renderer {
	private Cache $cache;

	public function __construct( Cache $cache ) {
		$this->cache = $cache;
	}

	public static function labels(): array {
		return array(
			'name' => __( 'Project name', 'bigfoot-project-stats' ),
			'downloaded' => __( 'Total downloads', 'bigfoot-project-stats' ),
			'active_installs' => __( 'Active installations', 'bigfoot-project-stats' ),
			'version' => __( 'Version', 'bigfoot-project-stats' ),
			'last_updated' => __( 'Last updated', 'bigfoot-project-stats' ),
			'added' => __( 'Available since', 'bigfoot-project-stats' ),
			'rating' => __( 'Average rating', 'bigfoot-project-stats' ),
			'num_ratings' => __( 'Number of ratings', 'bigfoot-project-stats' ),
			'requires' => __( 'Requires WordPress', 'bigfoot-project-stats' ),
			'tested' => __( 'Tested up to', 'bigfoot-project-stats' ),
			'requires_php' => __( 'Requires PHP', 'bigfoot-project-stats' ),
		);
	}

	private static function date( string $value ): string {
		$zone = new \DateTimeZone( 'UTC' );
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, $zone );
		return $date ? wp_date( get_option( 'date_format' ), $date->getTimestamp(), $zone ) : __( 'Not available', 'bigfoot-project-stats' );
	}

	private static function value( array $data, string $field ): string {
		$value = $data['fields'][ $field ] ?? null;
		if ( null === $value ) {
			return 'invalid' === ( $data['quality'][ $field ] ?? '' ) ? __( 'Invalid data', 'bigfoot-project-stats' ) : __( 'Not available', 'bigfoot-project-stats' );
		}
		switch ( $field ) {
			case 'downloaded':
			case 'num_ratings':
				return number_format_i18n( $value );
			case 'active_installs':
				// Display the reported lower bound, never an exact count.
				return 0 === $value ? __( 'Fewer than 10', 'bigfoot-project-stats' ) : number_format_i18n( $value ) . '+';
			case 'rating':
				if ( 0 === $value && 0 === ( $data['fields']['num_ratings'] ?? null ) ) {
					return __( 'No ratings yet', 'bigfoot-project-stats' );
				}
				/* translators: %s: Average score, on a five-point scale. */
				return sprintf( __( '%s out of 5', 'bigfoot-project-stats' ), number_format_i18n( $value / 20, 1 ) );
			case 'last_updated':
			case 'added':
				return self::date( $value );
			default:
				return (string) $value;
		}
	}

	private static function timestamp( int $time ): string {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}

	private static function status( array $result ): string {
		if ( 'stale' === $result['status'] ) {
			/* translators: %s: Actual retrieval date and time. */
			return sprintf( __( 'Outdated data (retrieved %s)', 'bigfoot-project-stats' ), self::timestamp( $result['fetched'] ) );
		}
		return '';
	}

	private static function meta( array $id, array $result, bool $include_time = true ): string {
		/* translators: %s: Actual retrieval date and time. */
		$retrieved = $include_time && ! empty( $result['fetched'] ) ? ' · ' . esc_html( sprintf( __( 'Retrieved %s', 'bigfoot-project-stats' ), self::timestamp( $result['fetched'] ) ) ) : '';
		$type = 'plugin' === $id['type'] ? __( 'Plugin', 'bigfoot-project-stats' ) : __( 'Theme', 'bigfoot-project-stats' );
		/* translators: 1: Project type, 2: WordPress.org slug. */
		$label = sprintf( __( 'Source: WordPress.org (%1$s: %2$s)', 'bigfoot-project-stats' ), $type, $id['slug'] );
		return '<a href="' . esc_url( Provider::source( $id ) ) . '" aria-label="' . esc_attr( $label ) . '">' . esc_html( __( 'Source: WordPress.org', 'bigfoot-project-stats' ) ) . '</a>' . $retrieved;
	}

	private static function presentation( string $mode, array $attrs ): string {
		$appearance = $attrs['appearance'] ?? null;
		$classes = in_array( $appearance, array( 'outline', 'soft' ), true ) ? ' ibfbps-appearance-' . $appearance : '';
		$columns = $attrs['columns'] ?? null;
		if ( 'card' === $mode && in_array( $columns, array( 2, 3, '2', '3' ), true ) ) {
			$classes .= ' ibfbps-columns-' . $columns;
		}
		return $classes;
	}

	/** Fixed local decorative SVGs; no attribute or path is accepted from a caller. */
	private static function icon( string $metric ): string {
		$paths = array(
			'name' => 'M4 4h16v16H4z M8 8h8 M8 12h8 M8 16h5',
			'downloaded' => 'M12 3v12 M6 10l6 6 6-6 M4 17v4h16v-4',
			'active_installs' => 'M4 7l8-4 8 4v10l-8 4-8-4z M4 7l8 4 8-4 M12 11v10',
			'version' => 'M3 3h8l10 10-8 8L3 11z M7 7h1',
			'last_updated' => 'M4 5h16v16H4z M4 10h16 M8 3v4 M16 3v4 M8 15h8',
			'added' => 'M4 5h16v16H4z M4 10h16 M8 3v4 M16 3v4 M12 12v6 M9 15h6',
			'rating' => 'M12 3l2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9z',
			'num_ratings' => 'M8 3L6 21 M18 3l-2 18 M3 9h18 M3 15h18',
			'requires' => 'M4 6h16v12H4z M8 12l3 3 5-6',
			'tested' => 'M4 6h16v12H4z M8 12l3 3 5-6',
			'requires_php' => 'M9 6l-6 6 6 6 M15 6l6 6-6 6 M14 4l-4 16',
		);
		if ( ! isset( $paths[ $metric ] ) ) {
			return '';
		}
		return '<svg class="ibfbps-icon" aria-hidden="true" focusable="false" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="' . esc_attr( $paths[ $metric ] ) . '"/></svg> ';
	}

	private function render_source( array $attrs ): string {
		$id = Provider::identity( $attrs['type'] ?? null, $attrs['slug'] ?? null );
		if ( null === $id ) {
			return '<span class="ibfbps-source">' . esc_html( __( 'Select a project type and valid slug.', 'bigfoot-project-stats' ) ) . '</span>';
		}
		$result = $this->cache->get( $id );
		$out = '<span class="ibfbps-source"><span class="ibfbps-meta">' . self::meta( $id, $result, 'fresh' === $result['status'] ) . '</span>';
		$warning = null === $result['data'] ? __( 'Data not available', 'bigfoot-project-stats' ) : self::status( $result );
		if ( '' !== $warning ) {
			$out .= ' <span class="ibfbps-status">(' . esc_html( $warning ) . ')</span>';
		}
		return $out . '</span>';
	}

	private static function enabled( $value, bool $default ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			if ( in_array( strtolower( $value ), array( 'yes', 'true', '1' ), true ) ) {
				return true;
			}
			if ( in_array( strtolower( $value ), array( 'no', 'false', '0' ), true ) ) {
				return false;
			}
		}
		return $default;
	}

	private static function fields( $raw ): array {
		if ( null === $raw ) {
			return Provider::DEFAULT_FIELDS;
		}
		if ( is_string( $raw ) && strlen( $raw ) <= 256 ) {
			$raw = array_map( 'trim', explode( ',', $raw ) );
		}
		if ( ! is_array( $raw ) || count( $raw ) > 32 ) {
			return array();
		}
		return array_values( array_unique( array_filter( $raw, static function ( $field ) {
			return is_string( $field ) && in_array( $field, Provider::FIELDS, true );
		} ) ) );
	}

	public function render( string $mode, array $attrs, bool $block = false ): string {
		if ( 'meta' === $mode ) {
			return $this->render_source( $attrs );
		}
		$inline = 'inline' === $mode;
		$card = 'card' === $mode;
		$classes = 'ibfbps-' . ( $card ? 'card' : ( $inline ? 'inline' : 'tile' ) );
		if ( ! $inline ) {
			$classes .= self::presentation( $mode, $attrs );
		}
		$wrapper = $block ? get_block_wrapper_attributes( array( 'class' => $classes ) ) : 'class="' . esc_attr( $classes ) . '"';
		$tag = $inline ? 'span' : 'div';
		$id = Provider::identity( $attrs['type'] ?? null, $attrs['slug'] ?? null );
		$metric = $attrs['metric'] ?? null;
		$fields = $card ? self::fields( $attrs['fields'] ?? null ) : ( is_string( $metric ) && in_array( $metric, Provider::FIELDS, true ) ? array( $metric ) : array() );
		if ( null === $id || empty( $fields ) ) {
			return '<' . $tag . ' ' . $wrapper . '>' . esc_html( __( 'Select a project type, valid slug and metric.', 'bigfoot-project-stats' ) ) . '</' . $tag . '>';
		}
		$show_meta = self::enabled( $attrs['show_meta'] ?? null, ! $inline );
		$result = $this->cache->get( $id );
		$data = $result['data'];
		$labels = self::labels();
		$out = '<' . $tag . ' ' . $wrapper . '>';
		if ( null === $data ) {
			$out .= esc_html( __( 'Data not available', 'bigfoot-project-stats' ) );
		} elseif ( $inline ) {
			$out .= esc_html( self::value( $data, $metric ) );
		} elseif ( $card ) {
			if ( in_array( 'name', $fields, true ) ) {
				$out .= '<p class="ibfbps-project-name"><strong>' . esc_html( self::value( $data, 'name' ) ) . '</strong></p>';
			}
			$rows = array_diff( $fields, array( 'name' ) );
			if ( $rows ) {
				$out .= '<dl class="ibfbps-metrics">';
				foreach ( $rows as $field ) {
					$out .= '<div><dt>' . esc_html( $labels[ $field ] ) . '</dt><dd>' . esc_html( self::value( $data, $field ) ) . '</dd></div>';
				}
				$out .= '</dl>';
			}
		} else {
			$icon = self::enabled( $attrs['show_icon'] ?? null, false ) ? self::icon( $metric ) : '';
			$out .= '<dl class="ibfbps-metrics"><div><dt>' . $icon . esc_html( $labels[ $metric ] ) . '</dt><dd>' . esc_html( self::value( $data, $metric ) ) . '</dd></div></dl>';
		}
		$warning = self::status( $result );
		if ( '' !== $warning ) {
			$out .= ' <' . ( $inline ? 'span' : 'p' ) . ' class="ibfbps-status">(' . esc_html( $warning ) . ')</' . ( $inline ? 'span' : 'p' ) . '>';
		}
		if ( $show_meta ) {
			$out .= ' <' . ( $inline ? 'span' : 'p' ) . ' class="ibfbps-meta">' . self::meta( $id, $result ) . '</' . ( $inline ? 'span' : 'p' ) . '>';
		}
		return $out . '</' . $tag . '>';
	}
}
