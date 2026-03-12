<?php
/**
 * Robots.txt integration manager.
 *
 * @package Jestart\SitemapGenerator
 */

namespace Jestart\SitemapGenerator;

defined( 'ABSPATH' ) || exit;

/**
 * Manages sitemap URL injection into WordPress virtual robots.txt.
 *
 * Automatically appends sitemap directives for the main sitemap index and
 * any enabled specialty sitemaps (news, images, video) to the robots.txt
 * output, ensuring sitemaps are discoverable by search engine crawlers.
 *
 * @since 1.0.0
 */
class Robots_Manager {

	/**
	 * Specialty sitemap option keys and their corresponding filenames.
	 *
	 * @since 2.0.0
	 * @var array<string, string>
	 */
	private const SPECIALTY_SITEMAPS = array(
		'news_enabled'   => 'sitemap-news.xml',
		'images_enabled' => 'sitemap-images.xml',
		'video_enabled'  => 'sitemap-video.xml',
	);

	/**
	 * Register the robots.txt filter hook.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function init(): void {
		add_filter( 'robots_txt', array( $this, 'add_sitemap_to_robots' ), 10, 2 );
	}

	/**
	 * Add sitemap URL(s) to the robots.txt output.
	 *
	 * @since 1.0.0
	 *
	 * @param string $output The current robots.txt output content.
	 * @param bool   $public Whether the site is public (blog_public option).
	 * @return string Modified robots.txt output with sitemap directives appended.
	 */
	public function add_sitemap_to_robots( string $output, bool $public ): string {
		if ( ! $public ) {
			return $output;
		}

		$sitemap_url = home_url( '/sitemap.xml' );

		if ( str_contains( $output, $sitemap_url ) ) {
			return $output;
		}

		$lines   = array();
		$lines[] = 'Sitemap: ' . esc_url( $sitemap_url );

		$options = get_option( 'ssg_options', array() );

		foreach ( self::SPECIALTY_SITEMAPS as $option_key => $filename ) {
			if ( empty( $options[ $option_key ] ) ) {
				continue;
			}
			$url = home_url( '/' . $filename );
			if ( ! str_contains( $output, $url ) ) {
				$lines[] = 'Sitemap: ' . esc_url( $url );
			}
		}

		/**
		 * Filter the sitemap lines added to robots.txt.
		 *
		 * @param string[] $lines   Sitemap directive lines.
		 * @param array    $options Plugin options.
		 */
		$lines = apply_filters( 'ssg_robots_sitemap_lines', $lines, $options );

		if ( ! empty( $lines ) ) {
			$output = rtrim( $output ) . "\n\n" . implode( "\n", $lines ) . "\n";
		}

		return $output;
	}

	/**
	 * Get all generated sitemap URLs.
	 *
	 * @since 1.0.0
	 *
	 * @return string[] Array of fully-qualified sitemap URLs.
	 */
	public function get_sitemap_urls(): array {
		$urls = array( home_url( '/sitemap.xml' ) );

		$meta = get_option( 'ssg_last_generated', array() );

		if ( ! empty( $meta['files'] ) ) {
			foreach ( $meta['files'] as $file ) {
				if ( 'sitemap.xml' === $file ) {
					continue;
				}
				$urls[] = home_url( '/' . $file );
			}
		}

		return $urls;
	}
}
