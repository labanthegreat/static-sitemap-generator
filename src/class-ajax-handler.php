<?php
/**
 * Centralized AJAX handler.
 *
 * @package Jestart\SitemapGenerator
 */

namespace Jestart\SitemapGenerator;

use Jestart\SitemapGenerator\Traits\Singleton;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and routes all AJAX actions for the plugin.
 *
 * Centralizes AJAX handler registration that was previously spread
 * across the Settings_Page class, providing a single point of entry
 * for all admin AJAX operations.
 *
 * @since 2.1.0
 */
class Ajax_Handler {

	use Singleton;

	/**
	 * Register all AJAX hooks.
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'wp_ajax_ssg_generate_now', array( $this, 'handle_generate' ) );
		add_action( 'wp_ajax_ssg_validate_now', array( $this, 'handle_validate' ) );
		add_action( 'wp_ajax_ssg_preview_sitemap', array( $this, 'handle_preview' ) );
		add_action( 'wp_ajax_ssg_search_posts', array( $this, 'handle_search_posts' ) );
	}

	/**
	 * AJAX handler for the "Generate Now" button.
	 *
	 * Generates all sitemaps, optionally pings search engines, and returns
	 * the results as a JSON response. Requires 'manage_options' capability.
	 *
	 * @since 2.1.0
	 *
	 * @return void Sends a JSON response and terminates.
	 */
	public function handle_generate(): void {
		check_ajax_referer( 'ssg_generate_now', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(
				'message' => __( 'You do not have permission to perform this action.', 'static-sitemap-generator' ),
			), 403 );
		}

		$generator = new Sitemap_Generator();
		$result    = $generator->generate();

		$options = get_option( 'ssg_options', array() );
		if ( ! empty( $options['ping_engines'] ) ) {
			$ping = new Sitemap_Ping();
			$ping->ping_search_engines();
		}

		wp_send_json_success( array(
			'message'    => sprintf(
				/* translators: 1: URL count, 2: file count */
				__( 'Generated %1$d URLs across %2$d sitemap files.', 'static-sitemap-generator' ),
				$result['url_count'],
				$result['file_count']
			),
			'url_count'  => $result['url_count'],
			'file_count' => $result['file_count'],
			'files'      => $result['files'],
			'time'       => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
		) );
	}

	/**
	 * AJAX handler for the "Validate Sitemaps" button.
	 *
	 * Runs the full validation suite and returns errors, warnings, and
	 * URL statistics as a JSON response. Requires 'manage_options' capability.
	 *
	 * @since 2.1.0
	 *
	 * @return void Sends a JSON response and terminates.
	 */
	public function handle_validate(): void {
		check_ajax_referer( 'ssg_generate_now', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(
				'message' => __( 'You do not have permission to perform this action.', 'static-sitemap-generator' ),
			), 403 );
		}

		$validator = new Sitemap_Validator();
		$results   = $validator->validate_all();

		wp_send_json_success( array(
			'valid'       => $results['valid'],
			'errors'      => $results['errors'],
			'warnings'    => $results['warnings'],
			'total_urls'  => $results['total_urls'] ?? 0,
			'unique_urls' => $results['unique_urls'] ?? 0,
		) );
	}

	/**
	 * AJAX handler for sitemap XML preview.
	 *
	 * Reads a sitemap file from disk and returns its content (truncated
	 * to 100KB) as a JSON response. Requires 'manage_options' capability.
	 *
	 * @since 2.1.0
	 *
	 * @return void Sends a JSON response and terminates.
	 */
	public function handle_preview(): void {
		check_ajax_referer( 'ssg_generate_now', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(
				'message' => __( 'You do not have permission to perform this action.', 'static-sitemap-generator' ),
			), 403 );
		}

		$file = sanitize_file_name( $_POST['file'] ?? '' );
		$path = ABSPATH . $file;

		if ( empty( $file ) || ! file_exists( $path ) ) {
			wp_send_json_error( array(
				'message' => __( 'File not found.', 'static-sitemap-generator' ),
			) );
		}

		// Validate file size before reading to prevent memory issues.
		$filesize = filesize( $path );
		if ( false === $filesize || $filesize > 5 * 1024 * 1024 ) {
			wp_send_json_error( array(
				'message' => __( 'File too large to preview.', 'static-sitemap-generator' ),
			) );
		}

		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! $wp_filesystem ) {
			WP_Filesystem();
		}

		$content = $wp_filesystem ? $wp_filesystem->get_contents( $path ) : false;
		if ( false === $content ) {
			wp_send_json_error( array(
				'message' => __( 'Could not read file.', 'static-sitemap-generator' ),
			) );
		}

		// Limit preview to first 100KB.
		$truncated = false;
		if ( strlen( $content ) > 102400 ) {
			$content   = substr( $content, 0, 102400 ) . "\n\n... [truncated] ...";
			$truncated = true;
		}

		wp_send_json_success( array(
			'content'   => $content,
			'file'      => $file,
			'truncated' => $truncated,
		) );
	}

	/**
	 * AJAX handler for post search autocomplete.
	 *
	 * Searches published posts matching the query string and returns
	 * matching results with ID, title, and post type as JSON.
	 *
	 * @since 2.1.0
	 *
	 * @return void Sends a JSON response and terminates.
	 */
	public function handle_search_posts(): void {
		check_ajax_referer( 'ssg_generate_now', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error();
		}

		$search = sanitize_text_field( $_POST['search'] ?? '' );

		if ( strlen( $search ) < 2 ) {
			wp_send_json_success( array( 'results' => array() ) );
		}

		$posts = get_posts( array(
			'post_type'      => 'any',
			'post_status'    => 'publish',
			's'              => $search,
			'posts_per_page' => 10,
			'no_found_rows'  => true,
		) );

		$results = array();
		foreach ( $posts as $post ) {
			$results[] = array(
				'id'    => $post->ID,
				'title' => $post->post_title . ' (#' . $post->ID . ')',
				'type'  => get_post_type_object( $post->post_type )->labels->singular_name,
			);
		}

		wp_send_json_success( array( 'results' => $results ) );
	}
}
