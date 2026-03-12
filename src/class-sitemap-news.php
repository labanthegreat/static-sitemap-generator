<?php
/**
 * Google News Sitemap generator.
 *
 * @package Jestart\SitemapGenerator
 */

namespace Jestart\SitemapGenerator;

defined( 'ABSPATH' ) || exit;

/**
 * Generates a Google News sitemap for recently published posts.
 *
 * Queries posts published within the last 48 hours and builds an XML sitemap
 * following the Google News sitemap protocol. Supports filtering by category
 * and tag, configurable publication name and language.
 *
 * @since 2.0.0
 *
 * @link https://developers.google.com/search/docs/crawling-indexing/sitemaps/news-sitemap
 */
class Sitemap_News {

	/**
	 * Maximum age of posts to include (in hours).
	 *
	 * @since 2.0.0
	 * @var int
	 */
	private const MAX_AGE_HOURS = 48;

	/**
	 * News sitemap XML namespace.
	 *
	 * @since 2.0.0
	 * @var string
	 */
	private const NEWS_NS = 'http://www.google.com/schemas/sitemap-news/0.9';

	/**
	 * Plugin options.
	 *
	 * @since 2.0.0
	 * @var array
	 */
	private array $options;

	/**
	 * Initialize the news sitemap generator with plugin options.
	 *
	 * @since 2.0.0
	 */
	public function __construct() {
		$this->options = get_option( 'ssg_options', array() );
	}

	/**
	 * Check whether the news sitemap feature is enabled in settings.
	 *
	 * @since 2.0.0
	 *
	 * @return bool True if the news sitemap is enabled, false otherwise.
	 */
	public function is_enabled(): bool {
		return ! empty( $this->options['news_enabled'] );
	}

	/**
	 * Get the publication name for the news sitemap.
	 *
	 * @since 2.0.0
	 *
	 * @return string The publication name.
	 */
	private function get_publication_name(): string {
		$name = $this->options['news_publication_name'] ?? '';

		if ( empty( $name ) ) {
			$name = get_bloginfo( 'name' );
		}

		/**
		 * Filter the Google News publication name.
		 *
		 * @param string $name Publication name.
		 */
		return apply_filters( 'ssg_news_publication_name', $name );
	}

	/**
	 * Get the publication language code for the news sitemap.
	 *
	 * @since 2.0.0
	 *
	 * @return string Two-letter language code (e.g., "en").
	 */
	private function get_language(): string {
		$lang = $this->options['news_language'] ?? '';

		if ( empty( $lang ) ) {
			$lang = substr( get_bloginfo( 'language' ), 0, 2 );
		}

		/**
		 * Filter the Google News publication language.
		 *
		 * @param string $lang Two-letter language code.
		 */
		return apply_filters( 'ssg_news_language', $lang );
	}

	/**
	 * Parse a comma-separated or array option into an array of term IDs.
	 *
	 * @since 2.0.0
	 *
	 * @param string $option_key The options key to parse.
	 * @return int[] Array of term IDs, or empty array.
	 */
	private function parse_term_ids( string $option_key ): array {
		$raw = $this->options[ $option_key ] ?? '';

		if ( empty( $raw ) ) {
			return array();
		}

		if ( is_array( $raw ) ) {
			return array_filter( array_map( 'absint', $raw ) );
		}

		return array_filter( array_map( 'absint', explode( ',', $raw ) ) );
	}

	/**
	 * Query recent posts eligible for the news sitemap.
	 *
	 * @since 2.0.0
	 *
	 * @return \WP_Post[] Array of post objects eligible for the news sitemap.
	 */
	private function get_recent_posts(): array {
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( self::MAX_AGE_HOURS * HOUR_IN_SECONDS ) );

		$args = array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => 1000,
			'no_found_rows'  => true,
			'date_query'     => array(
				array(
					'after'     => $cutoff,
					'inclusive' => true,
				),
			),
			'orderby'        => 'date',
			'order'          => 'DESC',
			'meta_query'     => Sitemap_Generator::get_exclusion_meta_query(),
		);

		$categories = $this->parse_term_ids( 'news_categories' );
		if ( ! empty( $categories ) ) {
			$args['category__in'] = $categories;
		}

		$tags = $this->parse_term_ids( 'news_tags' );
		if ( ! empty( $tags ) ) {
			$args['tag__in'] = $tags;
		}

		/**
		 * Filter the WP_Query arguments for the news sitemap.
		 *
		 * @param array $args Query arguments.
		 */
		$args = apply_filters( 'ssg_news_query_args', $args );

		return get_posts( $args );
	}

	/**
	 * Build the news sitemap XML document using XMLWriter.
	 *
	 * @since 2.0.0
	 *
	 * @param \WP_Post[] $posts Array of post objects.
	 * @return string Complete XML string for the news sitemap.
	 */
	private function build_xml( array $posts ): string {
		$publication_name = $this->get_publication_name();
		$language         = $this->get_language();

		$writer = new \XMLWriter();
		$writer->openMemory();
		$writer->setIndent( true );
		$writer->setIndentString( "\t" );
		$writer->startDocument( '1.0', 'UTF-8' );

		$writer->writePi( 'xml-stylesheet', 'type="text/xsl" href="' . esc_url( home_url( '/sitemap-style.xsl' ) ) . '"' );

		$writer->startElementNs( null, 'urlset', 'http://www.sitemaps.org/schemas/sitemap/0.9' );
		$writer->writeAttributeNs( 'xmlns', 'news', null, self::NEWS_NS );

		foreach ( $posts as $post ) {
			$writer->startElement( 'url' );
			$writer->writeElement( 'loc', esc_url( get_permalink( $post ) ) );

			$writer->startElement( 'news:news' );

			$writer->startElement( 'news:publication' );
			$writer->writeElement( 'news:name', $publication_name );
			$writer->writeElement( 'news:language', $language );
			$writer->endElement(); // news:publication

			$writer->writeElement( 'news:publication_date', get_the_date( 'c', $post ) );
			$writer->writeElement( 'news:title', get_the_title( $post ) );

			$writer->endElement(); // news:news
			$writer->endElement(); // url
		}

		$writer->endElement(); // urlset
		$writer->endDocument();

		return $writer->outputMemory();
	}

	/**
	 * Generate and write the news sitemap file to disk.
	 *
	 * @since 2.0.0
	 *
	 * @param Sitemap_Generator|null $generator Generator instance for file writing.
	 * @return array{url_count: int, filename: string}
	 */
	public function generate( ?Sitemap_Generator $generator = null ): array {
		$posts    = $this->get_recent_posts();
		$xml      = $this->build_xml( $posts );
		$filename = 'sitemap-news.xml';

		$generator = $generator ?? new Sitemap_Generator();
		$generator->write_file( $filename, $xml );

		return array(
			'url_count' => count( $posts ),
			'filename'  => $filename,
		);
	}

	/**
	 * Get default options for the news sitemap feature.
	 *
	 * @since 2.0.0
	 *
	 * @return array Default news sitemap options.
	 */
	public static function get_defaults(): array {
		return array(
			'news_enabled'          => false,
			'news_publication_name' => '',
			'news_language'         => '',
			'news_categories'       => '',
			'news_tags'             => '',
		);
	}
}
