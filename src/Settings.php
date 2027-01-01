<?php
namespace Bigfoot\ProjectStats;

defined( 'ABSPATH' ) || exit;

/** One optional site preference, explicit project refresh and local usage examples. */
final class Settings {
	const PAGE = 'ibfbps-settings';
	const GROUP = 'ibfbps_settings';
	const SYNC = 'ibfbps_sync';

	public static function boot(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_init', array( self::class, 'register' ) );
		add_action( 'admin_post_' . self::SYNC, array( self::class, 'sync' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( IBFBPS_DIR . 'bigfoot-project-stats.php' ), array( self::class, 'links' ) );
	}

	public static function menu(): void {
		add_options_page( __( 'Bigfoot Project Stats', 'bigfoot-project-stats' ), __( 'Bigfoot Project Stats', 'bigfoot-project-stats' ), 'manage_options', self::PAGE, array( self::class, 'render' ) );
	}

	public static function register(): void {
		register_setting( self::GROUP, Cache::INTERVAL_KEY, array( 'type' => 'string', 'sanitize_callback' => array( self::class, 'sanitize' ) ) );
	}

	public static function sanitize( $value ) {
		if ( Cache::valid_hours( $value ) ) {
			return (string) $value;
		}
		add_settings_error( Cache::INTERVAL_KEY, 'ibfbps_invalid_interval', __( 'Choose a refresh interval of 24, 48 or 72 hours.', 'bigfoot-project-stats' ) );
		return get_option( Cache::INTERVAL_KEY );
	}

	public static function links( array $links ): array {
		if ( current_user_can( 'manage_options' ) && ! is_network_admin() ) {
			$links[] = '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE . '#ibfbps-getting-started' ) ) . '">' . esc_html__( 'Getting Started', 'bigfoot-project-stats' ) . '</a>';
		}
		return $links;
	}

	/** Authenticated, action-bound POST only; no anonymous or REST/AJAX endpoint. */
	public static function sync(): void {
		if ( ! current_user_can( 'manage_options' ) || is_network_admin() ) {
			wp_die( esc_html__( 'You are not allowed to manage these settings.', 'bigfoot-project-stats' ), '', array( 'response' => 403 ) );
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? wp_unslash( $_SERVER['REQUEST_METHOD'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate exact request method below.
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'Use the Sync now form to refresh a project.', 'bigfoot-project-stats' ), '', array( 'response' => 405 ) );
		}
		$nonce = isset( $_POST['ibfbps_sync_nonce'] ) && is_string( $_POST['ibfbps_sync_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ibfbps_sync_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::SYNC ) ) {
			wp_die( esc_html__( 'The security check failed. Reload the settings page and try again.', 'bigfoot-project-stats' ), '', array( 'response' => 403 ) );
		}
		// Validate the original strings; sanitizing a URL or markup into a slug would accept invalid input.
		$id = Provider::identity(
			isset( $_POST['ibfbps_type'] ) && is_string( $_POST['ibfbps_type'] ) ? wp_unslash( $_POST['ibfbps_type'] ) : null, // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strict Provider allowlist.
			isset( $_POST['ibfbps_slug'] ) && is_string( $_POST['ibfbps_slug'] ) ? wp_unslash( $_POST['ibfbps_slug'] ) : null // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strict Provider allowlist.
		);
		if ( null === $id ) {
			wp_die( esc_html__( 'Select a project type and valid slug.', 'bigfoot-project-stats' ), '', array( 'response' => 400 ) );
		}
		$result = Plugin::cache()->sync( $id );
		$args = array(
			'ibfbps_type' => $id['type'],
			'ibfbps_slug' => $id['slug'],
			'ibfbps_result' => $result['outcome'],
			'ibfbps_at' => (string) ( $result['fetched'] ?? 0 ),
		);
		// Sign the read-only result for this user/session; a forged GET cannot claim success.
		$args['ibfbps_receipt'] = wp_create_nonce( self::receipt_action( $args ) );
		wp_safe_redirect( add_query_arg( $args, admin_url( 'options-general.php?page=' . self::PAGE ) ) . '#ibfbps-sync', 303 );
		exit;
	}

	private static function receipt_action( array $args ): string {
		return 'ibfbps_sync_result:' . hash( 'sha256', wp_json_encode( $args ) );
	}

	private static function messages(): array {
		return array(
			'updated' => __( 'Project data refreshed successfully.', 'bigfoot-project-stats' ),
			'failed' => __( 'The refresh failed. Any usable previous data is retained.', 'bigfoot-project-stats' ),
			'cooldown' => __( 'This project can be manually refreshed only once per hour. Try again later.', 'bigfoot-project-stats' ),
			'backoff' => __( 'A previous request failed. The retry waiting period is still active.', 'bigfoot-project-stats' ),
			'inflight' => __( 'A refresh is already in progress. Try again later.', 'bigfoot-project-stats' ),
			'budget' => __( 'The request limit has been reached. Try again later.', 'bigfoot-project-stats' ),
			'capacity' => __( 'The cache capacity has been reached. Try again later.', 'bigfoot-project-stats' ),
			'deferred' => __( 'The refresh could not be confirmed. Any usable cached data remains available.', 'bigfoot-project-stats' ),
		);
	}

	private static function receipt(): ?array {
		$args = array();
		foreach ( array( 'ibfbps_type', 'ibfbps_slug', 'ibfbps_result', 'ibfbps_at' ) as $key ) {
			if ( ! isset( $_GET[ $key ] ) || ! is_string( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only signed receipt; verification below.
				return null;
			}
			$args[ $key ] = wp_unslash( $_GET[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate exact signed fields below.
			if ( strlen( $args[ $key ] ) > 100 ) {
				return null;
			}
		}
		$id = Provider::identity( $args['ibfbps_type'], $args['ibfbps_slug'] );
		if ( null === $id || $id['type'] !== $args['ibfbps_type'] || $id['slug'] !== $args['ibfbps_slug'] || ! isset( self::messages()[ $args['ibfbps_result'] ] ) || ! preg_match( '/\A[0-9]{1,10}\z/D', $args['ibfbps_at'] ) || (int) $args['ibfbps_at'] > time() ) {
			return null;
		}
		$nonce = isset( $_GET['ibfbps_receipt'] ) && is_string( $_GET['ibfbps_receipt'] ) ? sanitize_text_field( wp_unslash( $_GET['ibfbps_receipt'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only signed receipt.
		return wp_verify_nonce( $nonce, self::receipt_action( $args ) ) ? $args : null;
	}

	private static function sync_form(): void {
		$result = self::receipt();
		?>
		<h2 id="ibfbps-sync"><?php echo esc_html__( 'Manual project refresh', 'bigfoot-project-stats' ); ?></h2>
		<p id="ibfbps-sync-help"><?php echo esc_html__( 'Refresh one public WordPress.org project now, even when its cache is fresh. Each project type and slug allows one manual request per hour. Existing request limits and retry waiting periods still apply. The automatic interval is unchanged; a full-page cache may delay the updated display.', 'bigfoot-project-stats' ); ?></p>
		<?php if ( null !== $result ) : ?>
			<div class="notice <?php echo 'updated' === $result['ibfbps_result'] ? 'notice-success' : 'notice-warning'; ?>" role="status">
				<p><strong><?php echo esc_html( ( 'plugin' === $result['ibfbps_type'] ? __( 'Plugin', 'bigfoot-project-stats' ) : __( 'Theme', 'bigfoot-project-stats' ) ) . ': ' . $result['ibfbps_slug'] ); ?></strong><br>
					<?php echo esc_html( self::messages()[ $result['ibfbps_result'] ] ); ?><br>
					<?php if ( (int) $result['ibfbps_at'] > 0 ) : ?>
						<?php
						/* translators: %s: localized date and time of last successful data retrieval at the time of this action. */
						echo esc_html( sprintf( __( 'Last successful retrieval at the time of this action: %s', 'bigfoot-project-stats' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $result['ibfbps_at'] ) ) );
						?>
					<?php else : ?>
						<?php echo esc_html__( 'No usable previous retrieval at the time of this action.', 'bigfoot-project-stats' ); ?>
					<?php endif; ?>
				</p>
			</div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" aria-describedby="ibfbps-sync-help">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::SYNC ); ?>">
			<?php wp_nonce_field( self::SYNC, 'ibfbps_sync_nonce', false ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ibfbps-sync-type"><?php echo esc_html__( 'Project type', 'bigfoot-project-stats' ); ?></label></th>
					<td><select id="ibfbps-sync-type" name="ibfbps_type">
						<option value="plugin" <?php selected( $result['ibfbps_type'] ?? 'plugin', 'plugin' ); ?>><?php echo esc_html__( 'Plugin', 'bigfoot-project-stats' ); ?></option>
						<option value="theme" <?php selected( $result['ibfbps_type'] ?? 'plugin', 'theme' ); ?>><?php echo esc_html__( 'Theme', 'bigfoot-project-stats' ); ?></option>
					</select></td>
				</tr>
				<tr>
					<th scope="row"><label for="ibfbps-sync-slug"><?php echo esc_html__( 'WordPress.org slug', 'bigfoot-project-stats' ); ?></label></th>
					<td><input type="text" id="ibfbps-sync-slug" name="ibfbps_slug" value="<?php echo esc_attr( $result['ibfbps_slug'] ?? '' ); ?>" maxlength="100" required aria-describedby="ibfbps-sync-slug-help" class="regular-text">
						<p class="description" id="ibfbps-sync-slug-help"><?php echo esc_html__( 'Enter only the project slug, not a URL.', 'bigfoot-project-stats' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Sync now', 'bigfoot-project-stats' ), 'secondary', 'ibfbps-sync-submit' ); ?>
		</form>
		<?php
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) || is_network_admin() ) {
			wp_die( esc_html__( 'You are not allowed to manage these settings.', 'bigfoot-project-stats' ), '', array( 'response' => 403 ) );
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Bigfoot Project Stats', 'bigfoot-project-stats' ); ?></h1>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ibfbps-refresh-hours"><?php echo esc_html__( 'Refresh interval', 'bigfoot-project-stats' ); ?></label></th>
						<td>
							<select id="ibfbps-refresh-hours" name="<?php echo esc_attr( Cache::INTERVAL_KEY ); ?>" aria-describedby="ibfbps-refresh-description">
								<option value="24" <?php selected( Cache::refresh_hours(), '24' ); ?>><?php echo esc_html__( '24 hours (recommended)', 'bigfoot-project-stats' ); ?></option>
								<option value="48" <?php selected( Cache::refresh_hours(), '48' ); ?>><?php echo esc_html__( '48 hours', 'bigfoot-project-stats' ); ?></option>
								<option value="72" <?php selected( Cache::refresh_hours(), '72' ); ?>><?php echo esc_html__( '72 hours', 'bigfoot-project-stats' ); ?></option>
							</select>
							<p id="ibfbps-refresh-description" class="description"><?php echo esc_html__( 'Each site shares one cache per project type and slug across all display formats and languages. Data is refreshed on demand after the selected interval, not on a schedule. Changing this setting does not clear the cache or fetch data.', 'bigfoot-project-stats' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<?php self::sync_form(); ?>
			<h2 id="ibfbps-getting-started"><?php echo esc_html__( 'Bigfoot Project Stats: Getting Started', 'bigfoot-project-stats' ); ?></h2>
			<h3><?php echo esc_html__( 'Choose how to show your statistics.', 'bigfoot-project-stats' ); ?></h3>
			<p><?php echo esc_html__( 'Show public WordPress.org plugin and theme statistics on your site. No setup, API key or third-party account is required. Choose a format and a project directly in the editor or shortcode.', 'bigfoot-project-stats' ); ?></p>
			<ul class="ul-disc">
			<li><strong><?php echo esc_html__( 'Status Card', 'bigfoot-project-stats' ); ?>:</strong> <?php echo esc_html__( 'Several selected statistics for one project. Ideal for a product overview.', 'bigfoot-project-stats' ); ?></li>
			<li><strong><?php echo esc_html__( 'Metric Tile', 'bigfoot-project-stats' ); ?>:</strong> <?php echo esc_html__( 'One prominent statistic. Combine tiles using native WordPress layout blocks.', 'bigfoot-project-stats' ); ?></li>
			<li><strong><?php echo esc_html__( 'Inline Metric', 'bigfoot-project-stats' ); ?>:</strong> <?php echo esc_html__( 'A value within your own sentence, without a card or tile.', 'bigfoot-project-stats' ); ?></li>
			<li><strong><?php echo esc_html__( 'Source metadata', 'bigfoot-project-stats' ); ?>:</strong> <?php echo esc_html__( 'Place the source and retrieval time separately, for example below an inline statistic.', 'bigfoot-project-stats' ); ?></li>
			</ul>
			<p><?php echo esc_html__( 'Open the block inserter (+), search for “Bigfoot Project Stats” and choose “Bigfoot Project Stats: Status Card” or “Bigfoot Project Stats: Metric Tile”. Select Plugin or Theme, enter only the slug from the WordPress.org project URL, then select “Apply slug”. Choose card fields or one tile metric. Use Appearance, Columns (card) or Show metric icon (tile) if desired; the native block design controls remain available as supported by your theme.', 'bigfoot-project-stats' ); ?></p>
			<p><?php echo esc_html__( 'Replace the example slug with the slug of your own or any public WordPress.org project. Paste cards and tiles into a Shortcode block. For an inline value, enter the complete sentence in a normal Paragraph block as plain text; paste without formatting, or type directly. Do not use a Code block or inline code formatting. Check Preview.', 'bigfoot-project-stats' ); ?></p>
			<p><?php echo esc_html__( 'Plain preserves the original appearance. Outline adds a subtle border; Soft background adds a light tint based on the text color. The selected number of columns is a maximum; cards adapt to the available space.', 'bigfoot-project-stats' ); ?></p>
			<h3><?php echo esc_html__( 'Shortcode examples', 'bigfoot-project-stats' ); ?></h3>
			<p><code style="overflow-wrap:anywhere;white-space:normal">[bps_card type="plugin" slug="hello-dolly" appearance="outline" columns="2"]</code></p>
			<p><code style="overflow-wrap:anywhere;white-space:normal">[bps_card type="theme" slug="twentytwentyfive" fields="name,downloaded,version" appearance="soft" columns="2"]</code></p>
			<p><code style="overflow-wrap:anywhere;white-space:normal">[bps_tile type="plugin" slug="hello-dolly" metric="downloaded" appearance="soft" show_icon="yes"]</code></p>
			<p><code style="overflow-wrap:anywhere;white-space:normal">[bps_tile type="theme" slug="twentytwentyfive" metric="active_installs" appearance="outline" show_icon="yes"]</code></p>
			<p><code style="overflow-wrap:anywhere;white-space:normal">[bps_metric type="plugin" slug="hello-dolly" metric="downloaded"]</code></p>
			<p><code style="overflow-wrap:anywhere;white-space:normal">[bps_metric type="theme" slug="twentytwentyfive" metric="version"]</code></p>
			<p><code style="overflow-wrap:anywhere;white-space:normal">[bps_meta type="plugin" slug="hello-dolly"]</code></p>
			<p><code style="overflow-wrap:anywhere;white-space:normal">[bps_meta type="theme" slug="twentytwentyfive"]</code></p>
			<h3><?php echo esc_html__( 'Inline value with separate source', 'bigfoot-project-stats' ); ?></h3>
			<p><code style="overflow-wrap:anywhere;white-space:normal"><?php
				/* translators: %s: literal inline metric shortcode; do not translate it. */
				echo esc_html( sprintf( __( 'Hello Dolly has been downloaded %s times.', 'bigfoot-project-stats' ), '[bps_metric type="plugin" slug="hello-dolly" metric="downloaded"]' ) );
			?></code></p>
			<p><code style="overflow-wrap:anywhere;white-space:normal">[bps_meta type="plugin" slug="hello-dolly"]</code></p>
			<h3><?php echo esc_html__( 'Shortcode reference', 'bigfoot-project-stats' ); ?></h3>
			<dl style="overflow-wrap:anywhere">
				<dt><code style="overflow-wrap:anywhere;white-space:normal">type</code> (<?php echo esc_html__( 'All four formats', 'bigfoot-project-stats' ); ?>)</dt><dd><?php echo esc_html__( 'Required: plugin or theme.', 'bigfoot-project-stats' ); ?></dd>
				<dt><code style="overflow-wrap:anywhere;white-space:normal">slug</code> (<?php echo esc_html__( 'All four formats', 'bigfoot-project-stats' ); ?>)</dt><dd><?php echo esc_html__( 'Required: WordPress.org slug, not a URL; at most 100 characters, alphanumeric segments separated by hyphens.', 'bigfoot-project-stats' ); ?></dd>
				<dt><code style="overflow-wrap:anywhere;white-space:normal">fields</code> (<?php echo esc_html__( 'Card', 'bigfoot-project-stats' ); ?>)</dt><dd><?php echo esc_html__( 'Comma-separated field keys. The defaults are name, downloaded, active_installs, version, last_updated.', 'bigfoot-project-stats' ); ?></dd>
				<dt><code style="overflow-wrap:anywhere;white-space:normal">metric</code> (<?php echo esc_html__( 'Tile and inline', 'bigfoot-project-stats' ); ?>)</dt><dd><?php echo esc_html__( 'Exactly one field key, required.', 'bigfoot-project-stats' ); ?></dd>
				<dt><code style="overflow-wrap:anywhere;white-space:normal">show_meta</code> (<?php echo esc_html__( 'Card, tile and inline', 'bigfoot-project-stats' ); ?>)</dt><dd><?php echo esc_html__( 'yes/no (also true/false or 1/0); defaults: yes for cards and tiles, no for inline. Only optional source metadata; warnings remain visible.', 'bigfoot-project-stats' ); ?></dd>
				<dt><code style="overflow-wrap:anywhere;white-space:normal">appearance</code> (<?php echo esc_html__( 'Card and tile', 'bigfoot-project-stats' ); ?>)</dt><dd><?php echo esc_html__( 'plain, outline or soft; default plain, including invalid values.', 'bigfoot-project-stats' ); ?></dd>
				<dt><code style="overflow-wrap:anywhere;white-space:normal">columns</code> (<?php echo esc_html__( 'Card', 'bigfoot-project-stats' ); ?>)</dt><dd><?php echo esc_html__( '1, 2 or 3 maximum inner columns; default 1, including invalid values.', 'bigfoot-project-stats' ); ?></dd>
				<dt><code style="overflow-wrap:anywhere;white-space:normal">show_icon</code> (<?php echo esc_html__( 'Tile', 'bigfoot-project-stats' ); ?>)</dt><dd><?php echo esc_html__( 'yes/no (also true/false or 1/0); default no. Decorative only; the value is unchanged.', 'bigfoot-project-stats' ); ?></dd>
			</dl>
			<h3><?php echo esc_html__( 'Metric fields', 'bigfoot-project-stats' ); ?></h3>
			<ul class="ul-disc">
			<?php foreach ( Renderer::labels() as $field => $label ) : ?>
			<li><code style="overflow-wrap:anywhere;white-space:normal"><?php echo esc_html( $field ); ?></code>: <?php echo esc_html( $label ); ?></li>
			<?php endforeach; ?>
			</ul>
			<h3><?php echo esc_html__( 'Good to know', 'bigfoot-project-stats' ); ?></h3>
			<p><?php echo esc_html__( 'Data is requested when a configured project is actually rendered, including a permitted editor preview, or when an administrator explicitly uses Sync now, not on installation or activation. The cache is shared per site, project type and slug across all formats and languages. The default refresh interval is 24 hours; you can choose 48 or 72 hours in Settings. It is measured from the last successful retrieval.', 'bigfoot-project-stats' ); ?></p>
			<p><?php echo esc_html__( 'Once the interval has elapsed, the next relevant render can trigger a bounded refresh. Without a relevant render or explicit manual refresh, nothing is fetched; a full-page cache may postpone WordPress rendering. There are no scheduled background requests and no catch-up requests for missed days. Changing the interval or upgrading does not clear a valid cached snapshot or fetch data immediately.', 'bigfoot-project-stats' ); ?></p>
			<p><?php echo esc_html__( 'On failed or deferred refresh, usable previous data is marked outdated (up to seven days); unavailable data is clearly marked and never given a fabricated retrieval time. The existing request limits and retry policy still apply. The source link opens WordPress.org only when followed. Downloads are not unique people; installation figures are reported rounded size classes, not exact counts. Missing data is not zero.', 'bigfoot-project-stats' ); ?></p>
			<p><?php echo esc_html__( 'When no ratings have been submitted, the rating is shown as no ratings yet. For themes, the creation date represents first publication; the tested field is only available if supplied by the provider. The source metadata shortcode needs only type and slug; it does not display a metric.', 'bigfoot-project-stats' ); ?></p>
			<p><?php echo esc_html__( 'The source shortcode shows the actual retrieval time for fresh data. For outdated data it shows the source and a warning with the old retrieval time. If data is unavailable, the source and a warning appear without a retrieval time. An invalid or missing project identity shows a notice without a link or data request.', 'bigfoot-project-stats' ); ?></p>
			<p><a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php echo esc_html__( 'Back to plugins', 'bigfoot-project-stats' ); ?></a></p>
		</div>
		<?php
	}
}
