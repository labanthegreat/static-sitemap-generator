<?php
/**
 * Search engine ping and cron scheduling.
 *
 * @package Jestart\SitemapGenerator
 */

namespace Jestart\SitemapGenerator;

defined( 'ABSPATH' ) || exit;

/**
 * Handles pinging search engines and scheduling automatic sitemap regeneration.
 *
 * Registers WordPress hooks for content change detection, manages WP-Cron
 * scheduling for periodic regeneration, and sends ping notifications to
 * Google and Bing when sitemaps are updated.
 *
 * @since 1.0.0
 */
class Sitemap_Ping {

	/**
	 * Cron hook name for automatic regeneration.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public const CRON_HOOK = 'ssg_auto_regenerate';

	/**
	 * Hook name for deferred regeneration after content changes.
	 *
	 * @since 2.0.0
	 * @var string
	 */
	private const DEFERRED_HOOK = 'ssg_deferred_regenerate';

	/**
	 * Debounce interval in seconds for content change detection.
	 *
	 * @since 2.0.0
	 * @var int
	 */
	private const DEBOUNCE_SECONDS = 30;

	/**
	 * Register WordPress hooks for content change detection and cron handling.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function init(): void {
		$content_hooks = array(
			'publish_post',
			'save_post',
			'delete_post',
			'created_term',
			'edited_term',
			'delete_term',
		);

		foreach ( $content_hooks as $hook ) {
			add_action( $hook, array( $this, 'on_content_change' ) );
		}

		add_action( self::CRON_HOOK, array( $this, 'handle_scheduled_regeneration' ) );
		add_action( self::DEFERRED_HOOK, array( $this, 'handle_scheduled_regeneration' ) );

		$this->schedule_regeneration();
	}

	/**
	 * Handle content changes by scheduling a deferred regeneration.
	 *
	 * Uses a transient-based debounce mechanism to prevent excessive regeneration.
	 *
	 * @since 1.0.0
	 *
	 * @param int $object_id Post or term ID that was changed.
	 * @return void
	 */
	public function on_content_change( int $object_id = 0 ): void {
		if ( get_transient( 'ssg_regeneration_pending' ) ) {
			return;
		}

		set_transient( 'ssg_regeneration_pending', 1, self::DEBOUNCE_SECONDS );

		if ( ! wp_next_scheduled( self::DEFERRED_HOOK ) ) {
			wp_schedule_single_event( time() + 10, self::DEFERRED_HOOK );
		}
	}

	/**
	 * Run scheduled regeneration and optionally ping search engines.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_scheduled_regeneration(): void {
		$generator = new Sitemap_Generator();
		$result    = $generator->generate();

		$options = get_option( 'ssg_options', array() );

		if ( ! empty( $options['ping_engines'] ) && $result['url_count'] > 0 ) {
			$this->ping_search_engines();
		}
	}

	/**
	 * Ping search engines about the updated sitemap.
	 *
	 * @since 1.0.0
	 *
	 * @return array{google: int|false, bing: int|false}
	 */
	public function ping_search_engines(): array {
		$sitemap_url = home_url( '/sitemap.xml' );

		$endpoints = array(
			'google' => 'https://www.google.com/ping?sitemap=' . rawurlencode( $sitemap_url ),
			'bing'   => 'https://www.bing.com/ping?sitemap=' . rawurlencode( $sitemap_url ),
		);

		/**
		 * Filter the search engine ping endpoints.
		 *
		 * @param array  $endpoints   Associative array of engine => URL.
		 * @param string $sitemap_url The sitemap URL.
		 */
		$endpoints = apply_filters( 'ssg_ping_endpoints', $endpoints, $sitemap_url );

		$results = array();

		foreach ( $endpoints as $engine => $url ) {
			$response = wp_remote_get( $url, array(
				'timeout'   => 10,
				'sslverify' => true,
			) );

			if ( is_wp_error( $response ) ) {
				$results[ $engine ] = false;

				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					/* translators: 1: search engine name, 2: error message */
					error_log( sprintf(
						'[Static Sitemap Generator] Failed to ping %1$s: %2$s',
						sanitize_text_field( $engine ),
						$response->get_error_message()
					) );
				}
			} else {
				$results[ $engine ] = wp_remote_retrieve_response_code( $response );
			}
		}

		update_option( 'ssg_last_ping', array(
			'time'    => time(),
			'results' => $results,
		), false );

		/**
		 * Fires after search engines have been pinged.
		 *
		 * @param array $results Ping results keyed by engine name.
		 */
		do_action( 'ssg_after_ping', $results );

		return $results;
	}

	/**
	 * Schedule automatic regeneration via WP-Cron.
	 *
	 * @since 1.0.0
	 *
	 * @param string|null $recurrence Cron recurrence interval ('hourly', 'daily', 'weekly', 'none').
	 * @return void
	 */
	public function schedule_regeneration( ?string $recurrence = null ): void {
		if ( null === $recurrence ) {
			$options    = get_option( 'ssg_options', array() );
			$recurrence = $options['auto_regenerate'] ?? 'daily';
		}

		add_filter( 'cron_schedules', array( $this, 'add_cron_schedules' ) );

		if ( 'none' === $recurrence ) {
			$this->unschedule();
			return;
		}

		$next = wp_next_scheduled( self::CRON_HOOK );

		if ( $next ) {
			$crons = _get_cron_array();
			if ( is_array( $crons ) ) {
				foreach ( $crons as $timestamp => $hooks ) {
					if ( ! isset( $hooks[ self::CRON_HOOK ] ) ) {
						continue;
					}
					foreach ( $hooks[ self::CRON_HOOK ] as $data ) {
						if ( $data['schedule'] === $recurrence ) {
							return; // Already correctly scheduled.
						}
					}
				}
			}

			wp_unschedule_event( $next, self::CRON_HOOK );
		}

		wp_schedule_event( time(), $recurrence, self::CRON_HOOK );
	}

	/**
	 * Remove the scheduled cron event for automatic regeneration.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function unschedule(): void {
		$next = wp_next_scheduled( self::CRON_HOOK );
		if ( $next ) {
			wp_unschedule_event( $next, self::CRON_HOOK );
		}
	}

	/**
	 * Add custom cron schedules to WordPress.
	 *
	 * @since 1.0.0
	 *
	 * @param array $schedules Existing registered cron schedules.
	 * @return array Modified schedules array with the weekly schedule added.
	 */
	public function add_cron_schedules( array $schedules ): array {
		if ( ! isset( $schedules['weekly'] ) ) {
			$schedules['weekly'] = array(
				'interval' => WEEK_IN_SECONDS,
				'display'  => __( 'Once Weekly', 'static-sitemap-generator' ),
			);
		}

		return $schedules;
	}
}
