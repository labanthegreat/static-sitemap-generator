<?php
/**
 * Singleton trait.
 *
 * @package Jestart\SitemapGenerator\Traits
 */

namespace Jestart\SitemapGenerator\Traits;

/**
 * Provides a thread-safe singleton pattern for service classes.
 *
 * @since 2.1.0
 */
trait Singleton {

	/**
	 * The single instance of the class.
	 *
	 * @since 2.1.0
	 * @var static|null
	 */
	private static ?self $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @since 2.1.0
	 *
	 * @return static
	 */
	public static function instance(): static {
		if ( null === static::$instance ) {
			static::$instance = new static();
		}

		return static::$instance;
	}

	/**
	 * Prevent cloning.
	 *
	 * @since 2.1.0
	 */
	private function __clone() {}

	/**
	 * Prevent unserialization.
	 *
	 * @since 2.1.0
	 *
	 * @throws \RuntimeException Always.
	 */
	public function __wakeup(): void {
		throw new \RuntimeException( 'Cannot unserialize a singleton.' );
	}
}
