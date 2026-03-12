<?php
/**
 * Main plugin class.
 *
 * @package Jestart\SitemapGenerator
 */

namespace Jestart\SitemapGenerator;

use Jestart\SitemapGenerator\Admin\Settings_Page;
use Jestart\SitemapGenerator\Traits\Singleton;

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin entry point and service container.
 *
 * Replaces the procedural bootstrap in the main plugin file with a
 * singleton class that orchestrates component initialization.
 *
 * @since 2.1.0
 */
class Plugin {

	use Singleton;

	/**
	 * Initialize the plugin components.
	 *
	 * Hooks into 'plugins_loaded' to bootstrap all services.
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'plugins_loaded', array( $this, 'bootstrap' ) );
	}

	/**
	 * Bootstrap all plugin services on 'plugins_loaded'.
	 *
	 * Instantiates and initializes the ping handler, robots.txt manager,
	 * AJAX handler, and admin settings page.
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	public function bootstrap(): void {
		// Initialize search engine ping and cron scheduling.
		$ping = new Sitemap_Ping();
		$ping->init();

		// Initialize robots.txt integration.
		$robots = new Robots_Manager();
		$robots->init();

		// Initialize centralized AJAX handler.
		$ajax = Ajax_Handler::instance();
		$ajax->init();

		// Initialize admin settings page.
		if ( is_admin() ) {
			$settings = new Settings_Page();
			$settings->init();
		}
	}

	/**
	 * Handle plugin activation tasks.
	 *
	 * Sets default options if not already present, schedules cron for
	 * automatic regeneration, and generates an initial sitemap.
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	public static function activate(): void {
		$generator = new Sitemap_Generator();

		// Set default options if not present.
		if ( false === get_option( 'ssg_options' ) ) {
			update_option( 'ssg_options', $generator->get_defaults(), false );
		}

		// Schedule cron.
		$ping = new Sitemap_Ping();
		$ping->schedule_regeneration();

		// Generate sitemap on activation.
		$generator->generate();
	}

	/**
	 * Handle plugin deactivation tasks.
	 *
	 * Removes all scheduled cron events for sitemap regeneration.
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		$ping = new Sitemap_Ping();
		$ping->unschedule();
	}

	/**
	 * Handle plugin uninstall cleanup.
	 *
	 * Removes all generated sitemap files, plugin options, per-post metadata,
	 * and scheduled cron events to leave no traces in the database.
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	public static function uninstall(): void {
		// Remove generated files.
		$generator = new Sitemap_Generator();
		$generator->cleanup();

		// Remove options.
		delete_option( 'ssg_options' );
		delete_option( 'ssg_last_generated' );
		delete_option( 'ssg_last_ping' );
		delete_option( 'ssg_validation_results' );

		// Remove per-post meta.
		delete_metadata( 'post', 0, '_ssg_exclude_sitemap', '', true );

		// Remove cron.
		$ping = new Sitemap_Ping();
		$ping->unschedule();
	}

	/**
	 * Add a "Settings" link on the Plugins page.
	 *
	 * @since 2.1.0
	 *
	 * @param array $links Existing plugin action links.
	 * @return array Modified array of plugin action links with Settings prepended.
	 */
	public static function plugin_action_links( array $links ): array {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'options-general.php?page=static-sitemap-generator' ) ),
			esc_html__( 'Settings', 'static-sitemap-generator' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}
}
