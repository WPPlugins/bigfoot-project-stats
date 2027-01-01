<?php
namespace Bigfoot\ProjectStats;

defined( 'ABSPATH' ) || exit;

/** Zero-configuration entry points; do not overwrite another plugin's names. */
final class Plugin {
	private static ?Renderer $renderer = null;
	private static ?Cache $cache = null;

	/** Share the dispatch budget across rendering and the settings action. */
	public static function cache(): Cache {
		if ( null === self::$cache ) {
			self::$cache = new Cache();
		}
		return self::$cache;
	}

	public static function register(): void {
		// WordPress loads official language packs natively.
		self::$renderer = new Renderer( self::cache() );
		wp_register_style( 'ibfbps-stats', IBFBPS_URL . 'assets/stats.css', array(), IBFBPS_VERSION );
		wp_register_script(
			'ibfbps-editor',
			IBFBPS_URL . 'assets/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n', 'wp-server-side-render' ),
			IBFBPS_VERSION,
			true
		);
		wp_set_script_translations( 'ibfbps-editor', 'bigfoot-project-stats' );
		// A shortcode can appear outside a block or after the head; ensure its small local stylesheet is available.
		add_action( 'wp_enqueue_scripts', static function () {
			wp_enqueue_style( 'ibfbps-stats' );
		} );
		foreach ( array( 'card' => 'card', 'metric' => 'tile' ) as $name => $mode ) {
			if ( ! \WP_Block_Type_Registry::get_instance()->is_registered( 'bigfoot-project-stats/' . $name ) ) {
				register_block_type(
					IBFBPS_DIR . 'blocks/' . $name,
					array( 'render_callback' => static function ( $attrs ) use ( $mode ) {
						return self::$renderer->render( $mode, $attrs, true );
					} )
				);
			}
		}
		foreach ( array( 'bps_card' => 'card', 'bps_tile' => 'tile', 'bps_metric' => 'inline', 'bps_meta' => 'meta' ) as $name => $mode ) {
			if ( ! shortcode_exists( $name ) ) {
				add_shortcode( $name, static function ( $attrs ) use ( $mode ) {
					return self::$renderer->render( $mode, is_array( $attrs ) ? $attrs : array() );
				} );
			}
		}
	}
}
