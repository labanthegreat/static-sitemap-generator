=== Static Sitemap Generator ===
Contributors: labanthegreat
Tags: sitemap, xml sitemap, seo, google news, image sitemap
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 2.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Generate static XML sitemap files on disk instead of building them dynamically on each request.

== Description ==

Static Sitemap Generator writes XML sitemap files directly to your WordPress root directory, eliminating database queries when search engine crawlers request your sitemaps. Sitemaps follow the [sitemaps.org](https://www.sitemaps.org/protocol.html) protocol.

**Key Features:**

* Writes static `.xml` files to disk -- no database queries on crawl requests
* Sitemap index with automatic splitting at 50,000 URLs per file
* Per-post-type and per-taxonomy sitemaps
* Author archive sitemaps
* Custom URL entries with optional priority and changefreq
* Google News sitemap (posts from the last 48 hours, filterable by category/tag)
* Google Image sitemap (featured images, galleries, inline content images)
* Google Video sitemap (YouTube/Vimeo detection via oEmbed)
* Hreflang support for WPML and Polylang
* XSL stylesheet for human-readable sitemap viewing in browsers
* Optional gzip-compressed `.xml.gz` output
* Automatic regeneration on content changes with debouncing
* Scheduled regeneration via WP-Cron (hourly, daily, weekly, or disabled)
* Search engine ping (Google, Bing) on sitemap update
* Automatic `robots.txt` integration
* Per-post exclusion via meta box
* XML validation against the sitemaps.org XSD schema
* Batched queries (500 posts per batch) for low memory usage on large sites
* Full WP-CLI support

== Installation ==

1. Upload the `static-sitemap-generator` directory to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Go to **Settings > Sitemap** to configure.

On activation the plugin sets default options, schedules the cron job, and generates an initial sitemap.

== Frequently Asked Questions ==

= Where are the sitemap files stored? =

All sitemap files are written to the WordPress root directory (ABSPATH), for example `sitemap.xml`, `sitemap-post.xml`, `sitemap-tax-category.xml`, etc.

= How do I exclude a post from the sitemap? =

Edit the post and use the "Exclude from Sitemap" meta box in the post editor sidebar.

= Does it support multilingual sites? =

Yes. When WPML or Polylang is active and hreflang is enabled in settings, the plugin adds `xhtml:link` hreflang alternate entries for each translation.

= What WP-CLI commands are available? =

All commands are under the `wp sitemap` namespace:

* `wp sitemap generate [--type=<type>]` -- Generate sitemaps (all, standard, news, images, video)
* `wp sitemap status` -- Show generation status
* `wp sitemap list [--format=<format>]` -- List generated files
* `wp sitemap validate` -- Validate XML sitemaps
* `wp sitemap ping` -- Ping search engines
* `wp sitemap clean [--yes]` -- Remove all generated files

= How do I add custom URLs? =

In **Settings > Sitemap > General**, enter one URL per line in the Custom URLs textarea. Optionally append priority and change frequency separated by pipes:

`https://example.com/custom-page|0.7|weekly`

= What happens when the plugin is uninstalled? =

All generated sitemap files, plugin options, per-post metadata, transients, and cron events are removed.

== Screenshots ==

1. General tab with content type selection, taxonomy toggles, author archives, and post exclusion
2. News sitemap tab with Google News configuration, publication name, and category filters
3. Status tab with generation stats, sitemap URL, ping results, and sitemap index tree
4. General settings with priority and change frequency configuration per content type

== Changelog ==

= 2.0.0 =
* Batched post queries with configurable batch size (500) for large sites
* Automatic sitemap splitting at the 50,000 URL protocol limit
* XMLWriter-based streaming output to reduce memory usage
* Google News, Image, and Video sitemap support
* Hreflang support for WPML and Polylang
* Gzip compression option
* XSD schema validation and sitemap validator
* WP-CLI commands: generate, status, list, validate, ping, clean
* Debounced content change detection with deferred regeneration
* Custom URL support with priority and changefreq
* XSL stylesheet for human-readable sitemap viewing
* AJAX-based generate and validate from the admin settings page

= 1.0.0 =
* Initial release
* Static XML sitemap generation for posts, pages, taxonomies, and authors
* Automatic regeneration on content changes
* Search engine ping (Google, Bing)
* Robots.txt integration
* Per-post sitemap exclusion

== Upgrade Notice ==

= 2.0.0 =
Major update with Google News, Image, and Video sitemaps, WP-CLI support, batched queries for large sites, gzip compression, and XSD validation.
