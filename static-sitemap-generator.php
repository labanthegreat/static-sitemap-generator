<?php
/**
 * Plugin Name: Static Sitemap Generator
 * Plugin URI:  https://labanthegreat.com/plugins/static-sitemap-generator
 * Description: Generate static XML sitemaps for improved crawl efficiency and reduced server load.
 * Version:     2.0.0
 * Author:      Laban The Great
 * Author URI:  https://labanthegreat.com
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: static-sitemap-generator
 * Domain Path: /languages
 * Requires at least: 6.0
 * Tested up to: 6.7
 * Requires PHP: 8.0
 */

defined( 'ABSPATH' ) || exit;

// Plugin constants.
define( 'SSG_VERSION', '2.0.0' );
define( 'SSG_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SSG_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SSG_PLUGIN_FILE', __FILE__ );

// Load the autoloader.
require_once SSG_PLUGIN_DIR . 'src/class-autoloader.php';

$ssg_autoloader = new Jestart\SitemapGenerator\Autoloader( SSG_PLUGIN_DIR );
$ssg_autoloader->register();

// Boot the plugin.
$ssg_plugin = Jestart\SitemapGenerator\Plugin::instance();
$ssg_plugin->init();

// Lifecycle hooks.
register_activation_hook( __FILE__, array( Jestart\SitemapGenerator\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Jestart\SitemapGenerator\Plugin::class, 'deactivate' ) );

// Plugin action links.
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	array( Jestart\SitemapGenerator\Plugin::class, 'plugin_action_links' )
);

// Load WP-CLI commands when available.
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once SSG_PLUGIN_DIR . 'src/class-ssg-cli.php';
}
