<?php
/**
 * Uninstall handler for Static Sitemap Generator.
 *
 * Removes all plugin data from the database and filesystem when the plugin
 * is deleted through the WordPress admin.
 *
 * @package Jestart\SitemapGenerator
 * @since   2.0.0
 */

// Exit if not called by WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/*
 * 1. Remove generated sitemap files from ABSPATH.
 *
 * First try to remove files tracked in the ssg_last_generated option,
 * then also remove any known filenames that may exist on disk.
 */
$ssg_meta  = get_option( 'ssg_last_generated', array() );
$ssg_files = isset( $ssg_meta['files'] ) ? (array) $ssg_meta['files'] : array();

// Known static filenames that may exist even if not tracked.
$ssg_extra_files = array(
	'sitemap.xml',
	'sitemap-style.xsl',
	'sitemap-news.xml',
	'sitemap-images.xml',
	'sitemap-video.xml',
	'sitemap-custom.xml',
	'sitemap-authors.xml',
);

$ssg_files = array_unique( array_merge( $ssg_files, $ssg_extra_files ) );

foreach ( $ssg_files as $ssg_file ) {
	$ssg_path = ABSPATH . $ssg_file;

	if ( file_exists( $ssg_path ) ) {
		wp_delete_file( $ssg_path );
	}

	// Also remove gzip-compressed variants.
	$ssg_gz_path = $ssg_path . '.gz';
	if ( file_exists( $ssg_gz_path ) ) {
		wp_delete_file( $ssg_gz_path );
	}
}

// Remove any split sitemap files (e.g. sitemap-post-2.xml, sitemap-page-3.xml).
$ssg_sitemap_glob = glob( ABSPATH . 'sitemap-*.xml' );
if ( is_array( $ssg_sitemap_glob ) ) {
	foreach ( $ssg_sitemap_glob as $ssg_glob_file ) {
		wp_delete_file( $ssg_glob_file );

		// Also remove gzip variants of split files.
		if ( file_exists( $ssg_glob_file . '.gz' ) ) {
			wp_delete_file( $ssg_glob_file . '.gz' );
		}
	}
}

/*
 * 2. Remove plugin options from wp_options.
 */
delete_option( 'ssg_options' );
delete_option( 'ssg_last_generated' );
delete_option( 'ssg_last_ping' );
delete_option( 'ssg_validation_results' );
delete_option( 'ssg_crawl_indexed' );
delete_option( 'ssg_crawl_crawled' );
delete_option( 'ssg_crawl_date' );

/*
 * 3. Remove per-post meta data.
 */
delete_metadata( 'post', 0, '_ssg_exclude_sitemap', '', true );

/*
 * 4. Remove transients.
 */
delete_transient( 'ssg_regeneration_pending' );

// Remove oEmbed cache transients (pattern: ssg_oembed_<md5>).
global $wpdb;
$wpdb->query(
	"DELETE FROM {$wpdb->options}
	 WHERE option_name LIKE '_transient_ssg_oembed_%'
	    OR option_name LIKE '_transient_timeout_ssg_oembed_%'"
);

/*
 * 5. Remove scheduled cron events.
 */
$ssg_cron_hooks = array( 'ssg_auto_regenerate', 'ssg_deferred_regenerate' );

foreach ( $ssg_cron_hooks as $ssg_hook ) {
	$ssg_timestamp = wp_next_scheduled( $ssg_hook );
	if ( $ssg_timestamp ) {
		wp_unschedule_event( $ssg_timestamp, $ssg_hook );
	}
}
