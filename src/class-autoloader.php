<?php
/**
 * PSR-4 Autoloader.
 *
 * @package Jestart\SitemapGenerator
 */

namespace Jestart\SitemapGenerator;

defined( 'ABSPATH' ) || exit;

/**
 * Custom PSR-4 autoloader for the Static Sitemap Generator plugin.
 *
 * Maps namespaces to directories within the plugin:
 * - Jestart\SitemapGenerator\Admin\  => admin/
 * - Jestart\SitemapGenerator\Traits\ => src/traits/
 * - Jestart\SitemapGenerator\        => src/
 *
 * @since 2.1.0
 */
class Autoloader {

	/**
	 * Namespace prefix for this plugin.
	 *
	 * @since 2.1.0
	 * @var string
	 */
	private const NAMESPACE_PREFIX = 'Jestart\\SitemapGenerator\\';

	/**
	 * Sub-namespace to directory mappings relative to the plugin root.
	 *
	 * Order matters: more specific namespaces must come first.
	 *
	 * @since 2.1.0
	 * @var array<string, string>
	 */
	private const NAMESPACE_MAP = array(
		'Jestart\\SitemapGenerator\\Admin\\'  => 'admin/',
		'Jestart\\SitemapGenerator\\Traits\\' => 'src/traits/',
		'Jestart\\SitemapGenerator\\'         => 'src/',
	);

	/**
	 * Plugin root directory path with trailing slash.
	 *
	 * @since 2.1.0
	 * @var string
	 */
	private string $plugin_dir;

	/**
	 * Initialize the autoloader with the plugin directory.
	 *
	 * @since 2.1.0
	 *
	 * @param string $plugin_dir Plugin root directory path.
	 */
	public function __construct( string $plugin_dir ) {
		$this->plugin_dir = trailingslashit( $plugin_dir );
	}

	/**
	 * Register the autoloader with the SPL autoload stack.
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	public function register(): void {
		spl_autoload_register( array( $this, 'autoload' ) );
	}

	/**
	 * Autoload a class by its fully-qualified name.
	 *
	 * Converts the namespace to a file path, prepends the `class-` prefix,
	 * and requires the file if it exists.
	 *
	 * @since 2.1.0
	 *
	 * @param string $class Fully-qualified class name.
	 * @return void
	 */
	public function autoload( string $class ): void {
		// Bail if the class is not in our namespace.
		if ( ! str_starts_with( $class, self::NAMESPACE_PREFIX ) ) {
			return;
		}

		foreach ( self::NAMESPACE_MAP as $namespace => $directory ) {
			if ( ! str_starts_with( $class, $namespace ) ) {
				continue;
			}

			$relative_class = substr( $class, strlen( $namespace ) );
			$file           = $this->class_to_file( $relative_class );
			$filepath       = $this->plugin_dir . $directory . $file;

			if ( file_exists( $filepath ) ) {
				require_once $filepath;
			}

			return;
		}
	}

	/**
	 * Convert a class name to a WordPress-style filename.
	 *
	 * Converts `CamelCase` and underscored class names to lowercase hyphenated
	 * filenames with a `class-` prefix.
	 *
	 * @since 2.1.0
	 *
	 * @param string $class_name The relative class name (without namespace).
	 * @return string The filename (e.g., 'class-sitemap-generator.php').
	 */
	private function class_to_file( string $class_name ): string {
		// Insert hyphen between camelCase boundaries (e.g., AjaxHandler -> Ajax-Handler).
		$file = preg_replace( '/([a-z])([A-Z])/', '$1-$2', $class_name );

		// Lowercase and replace underscores with hyphens.
		$file = strtolower( $file );
		$file = str_replace( '_', '-', $file );

		return 'class-' . $file . '.php';
	}
}
