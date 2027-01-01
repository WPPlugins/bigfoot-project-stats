=== Bigfoot Project Stats ===
Contributors: ibigfoot
Tags: statistics, gutenberg, downloads, metrics, themes
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.7.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Display public WordPress.org plugin and theme statistics in status cards, metric tiles and inline shortcodes.

== Description ==

Your projects. Your stats. Your site.

Bigfoot Project Stats helps project maintainers share public WordPress.org plugin and theme statistics on their own website, with a lightweight, privacy-conscious approach. No setup, API key or third-party account is required. Choose a format and a project directly in the editor or shortcode.

Settings > Bigfoot Project Stats or Getting Started in the plugin list.

* Status Card: Several selected statistics for one project. Ideal for a product overview.
* Metric Tile: One prominent statistic. Combine tiles using native WordPress layout blocks.
* Inline Metric: A value within your own sentence, without a card or tile.
* Source metadata: Place the source and retrieval time separately, for example below an inline statistic.

Open the block inserter (+), search for “Bigfoot Project Stats” and choose “Bigfoot Project Stats: Status Card” or “Bigfoot Project Stats: Metric Tile”. Select Plugin or Theme, enter only the slug from the WordPress.org project URL, then select “Apply slug”. Choose card fields or one tile metric. Use Appearance, Columns (card) or Show metric icon (tile) if desired; the native block design controls remain available as supported by your theme.

Replace the example slug with the slug of your own or any public WordPress.org project. Paste cards and tiles into a Shortcode block. For an inline value, enter the complete sentence in a normal Paragraph block as plain text; paste without formatting, or type directly. Do not use a Code block or inline code formatting. Check Preview.

Plain preserves the original appearance. Outline adds a subtle border; Soft background adds a light tint based on the text color. The selected number of columns is a maximum; cards adapt to the available space.

Shortcode examples:

* `[bps_card type="plugin" slug="hello-dolly" appearance="outline" columns="2"]`
* `[bps_card type="theme" slug="twentytwentyfive" fields="name,downloaded,version" appearance="soft" columns="2"]`
* `[bps_tile type="plugin" slug="hello-dolly" metric="downloaded" appearance="soft" show_icon="yes"]`
* `[bps_tile type="theme" slug="twentytwentyfive" metric="active_installs" appearance="outline" show_icon="yes"]`
* `[bps_metric type="plugin" slug="hello-dolly" metric="downloaded"]`
* `[bps_metric type="theme" slug="twentytwentyfive" metric="version"]`
* `[bps_meta type="plugin" slug="hello-dolly"]`
* `[bps_meta type="theme" slug="twentytwentyfive"]`

Hello Dolly has been downloaded `[bps_metric type="plugin" slug="hello-dolly" metric="downloaded"]` times.
Source metadata: `[bps_meta type="plugin" slug="hello-dolly"]`

Shortcode reference:

* type (All four formats): Required: plugin or theme.
* slug (All four formats): Required: WordPress.org slug, not a URL; at most 100 characters, alphanumeric segments separated by hyphens.
* fields (Card): Comma-separated field keys. The defaults are name, downloaded, active_installs, version, last_updated.
* metric (Tile and inline): Exactly one field key, required.
* show_meta (Card, tile and inline): yes/no (also true/false or 1/0); defaults: yes for cards and tiles, no for inline. Only optional source metadata; warnings remain visible.
* appearance (Card and tile): plain, outline or soft; default plain, including invalid values.
* columns (Card): 1, 2 or 3 maximum inner columns; default 1, including invalid values.
* show_icon (Tile): yes/no (also true/false or 1/0); default no. Decorative only; the value is unchanged.

Metric fields:

* `name -` Project name
* `downloaded -` Total downloads
* `active_installs -` Active installations
* `version -` Version
* `last_updated -` Last updated
* `added -` Available since
* `rating -` Average rating
* `num_ratings -` Number of ratings
* `requires -` Requires WordPress
* `tested -` Tested up to
* `requires_php -` Requires PHP

Data is requested when a configured project is actually rendered, including a permitted editor preview, or when an administrator explicitly uses Sync now, not on installation or activation. The cache is shared per site, project type and slug across all formats and languages. The default refresh interval is 24 hours; you can choose 48 or 72 hours in Settings. It is measured from the last successful retrieval.
Once the interval has elapsed, the next relevant render can trigger a bounded refresh. Without a relevant render or explicit manual refresh, nothing is fetched; a full-page cache may postpone WordPress rendering. There are no scheduled background requests and no catch-up requests for missed days. Changing the interval or upgrading does not clear a valid cached snapshot or fetch data immediately.
Under Settings → Bigfoot Project Stats, administrators can use Sync now to refresh one plugin or theme by slug, even when cached data is fresh. One manual request per typed slug per rolling hour is allowed. Existing request limits, cache protection and the retry waiting period of at least 15 minutes still apply. A failed request retains usable data; only a successful retrieval advances its timestamp. The automatic interval is unchanged. A full-page cache may delay the updated display.
On failed or deferred refresh, usable previous data is marked outdated (up to seven days); unavailable data is clearly marked and never given a fabricated retrieval time. The existing request limits and retry policy still apply. The source link opens WordPress.org only when followed. Downloads are not unique people; installation figures are reported rounded size classes, not exact counts. Missing data is not zero.
When no ratings have been submitted, the rating is shown as no ratings yet. For themes, the creation date represents first publication; the tested field is only available if supplied by the provider. The source metadata shortcode needs only type and slug; it does not display a metric.
The source shortcode shows the actual retrieval time for fresh data. For outdated data it shows the source and a warning with the old retrieval time. If data is unavailable, the source and a warning appear without a retrieval time. An invalid or missing project identity shows a notice without a link or data request.

The cache holds at most 128 project identities and limits remote requests to four per render request and 32 per site per fixed 60-second window; failures cause at least 15 minutes of backoff. Deactivation clears the cache but preserves the interval preference; uninstall removes both.

== External services and privacy ==

The plugin makes bounded server-side HTTPS requests to the official WordPress.org Plugins API (https://api.wordpress.org/plugins/info/1.2/) and Themes API (https://api.wordpress.org/themes/info/1.2/) only, passing the selected project slug and requested fields. WordPress.org receives ordinary technical server connection information. No visitor identifiers, telemetry, cookies, external media, external fonts or external browser scripts are used by BPS. Source links are ordinary links and only open WordPress.org if followed. See https://wordpress.org/about/privacy/ and https://wordpress.org/about/terms-of-service/. The plugin requires no API key or third-party account.

== Installation ==

1. Install Bigfoot Project Stats through Plugins > Add New, or upload the plugin ZIP.
2. Activate Bigfoot Project Stats.
3. Insert one of the two blocks or use a shortcode.

== Screenshots ==

1. Project cards displaying public statistics for WordPress.org plugins and themes.
2. Individual metric tiles with prominent values and optional icons.
3. Inline metrics integrated into regular content, with separate source information.
4. Native WordPress block editor with configurable project settings and statistic fields.
5. Refresh interval settings and manual project synchronization.
6. Responsive project cards adapting to smaller screens.

== Changelog ==

= 0.7.0 =
* First WordPress.org directory release, based on the 0.3.0 functionality. Version metadata, documentation and directory presentation updated; no new runtime features.

= 0.3.0 =
* Optional appearance presets, responsive cards, metric icons and separate source metadata; expanded getting started guide.
* Consistent source typography under ordinary theme paragraph rules and optional administrator-only Sync now for one typed project.
* Native WordPress language packs replace the bundled German runtime translations. Missing translations display the English original.

= 0.2.0 =
* Native settings and getting started page, optional 24/48/72-hour on-demand refresh and branded block titles and keywords. No configuration required.

= 0.1.0 =
* Initial GitLab MVP: WordPress.org plugin and theme statistics in project status cards, metric tiles and inline shortcodes, with shared server-side caching and English/German interfaces.

= 0.1.0-dev =
* Initial internal development candidate.
