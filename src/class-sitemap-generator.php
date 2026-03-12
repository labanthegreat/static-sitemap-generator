<?php
/**
 * Core sitemap generator.
 *
 * @package Jestart\SitemapGenerator
 */

namespace Jestart\SitemapGenerator;

defined( 'ABSPATH' ) || exit;

/**
 * Generates static XML sitemap files following the sitemaps.org protocol.
 *
 * Handles building urlset and sitemapindex documents, splitting large sitemaps,
 * XSL stylesheet generation, hreflang integration, custom URL inclusion,
 * and file writing via the WordPress Filesystem API.
 *
 * @since 1.0.0
 */
class Sitemap_Generator {

	/**
	 * Maximum URLs per sitemap file per sitemaps.org protocol.
	 *
	 * @since 1.0.0
	 * @var int
	 */
	private const MAX_URLS_PER_SITEMAP = 50000;

	/**
	 * Maximum uncompressed file size per sitemaps.org protocol (50 MB).
	 *
	 * @since 2.0.0
	 * @var int
	 */
	private const MAX_FILE_SIZE = 52428800;

	/**
	 * Batch size for paginated post queries.
	 *
	 * @since 2.0.0
	 * @var int
	 */
	private const QUERY_BATCH_SIZE = 500;

	/**
	 * Plugin options.
	 *
	 * @since 1.0.0
	 * @var array
	 */
	private array $options;

	/**
	 * Output directory for sitemap files.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private string $output_dir;

	/**
	 * Site URL.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private string $site_url;

	/**
	 * Initialize the generator with plugin options and output configuration.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->options    = wp_parse_args( get_option( 'ssg_options', array() ), $this->get_defaults() );
		$this->output_dir = ABSPATH;
		$this->site_url   = trailingslashit( home_url() );
	}

	/**
	 * Return default option values for the plugin.
	 *
	 * @since 1.0.0
	 *
	 * @return array Default options including post types, taxonomies, priorities,
	 *               change frequencies, and feature flags.
	 */
	public function get_defaults(): array {
		return array(
			'post_types'       => array( 'post', 'page' ),
			'taxonomies'       => array( 'category', 'post_tag' ),
			'excluded_posts'   => '',
			'include_authors'  => true,
			'priority'         => array(
				'post'    => '0.8',
				'page'    => '0.6',
				'archive' => '0.4',
				'author'  => '0.3',
			),
			'changefreq'       => array(
				'post'    => 'weekly',
				'page'    => 'monthly',
				'archive' => 'weekly',
				'author'  => 'monthly',
			),
			'auto_regenerate'  => 'daily',
			'ping_engines'     => true,
			'enable_xsl'       => true,
			'enable_hreflang'  => false,
			'custom_urls'      => '',
			'news_enabled'     => false,
			'news_publication_name' => '',
			'news_language'    => '',
			'news_categories'  => '',
			'news_tags'        => '',
			'images_enabled'   => false,
			'video_enabled'    => false,
			'gzip_enabled'     => false,
		);
	}

	/**
	 * Generate all sitemap files and the sitemap index.
	 *
	 * Orchestrates the full sitemap generation process: builds per-post-type sitemaps,
	 * taxonomy sitemaps, author sitemaps, custom URL sitemaps, and specialty sitemaps
	 * (news, images, video). Creates an XSL stylesheet if enabled and writes the
	 * sitemap index as the final step.
	 *
	 * @since 1.0.0
	 *
	 * @return array{url_count: int, file_count: int, files: string[]} Generation results
	 *         containing the total URL count, file count, and list of generated filenames.
	 */
	public function generate(): array {
		$sitemaps  = array();
		$url_count = 0;

		if ( ! empty( $this->options['enable_xsl'] ) ) {
			$this->generate_xsl_stylesheet();
		}

		foreach ( $this->get_included_post_types() as $post_type ) {
			$result     = $this->generate_post_type_sitemaps( $post_type );
			$sitemaps   = array_merge( $sitemaps, $result['files'] );
			$url_count += $result['url_count'];
		}

		foreach ( $this->get_included_taxonomies() as $taxonomy ) {
			$result     = $this->generate_taxonomy_sitemaps( $taxonomy );
			$sitemaps   = array_merge( $sitemaps, $result['files'] );
			$url_count += $result['url_count'];
		}

		if ( ! empty( $this->options['include_authors'] ) ) {
			$urls = $this->get_author_urls();
			if ( ! empty( $urls ) ) {
				$filename = 'sitemap-authors.xml';
				$this->write_urlset_file( $filename, $urls );
				$sitemaps[]  = $filename;
				$url_count  += count( $urls );
			}
		}

		$custom_urls = $this->get_custom_urls();
		if ( ! empty( $custom_urls ) ) {
			$filename = 'sitemap-custom.xml';
			$this->write_urlset_file( $filename, $custom_urls );
			$sitemaps[]  = $filename;
			$url_count  += count( $custom_urls );
		}

		$specialty_generators = array(
			'news_enabled'   => Sitemap_News::class,
			'images_enabled' => Sitemap_Images::class,
			'video_enabled'  => Sitemap_Video::class,
		);

		foreach ( $specialty_generators as $option_key => $class_name ) {
			if ( empty( $this->options[ $option_key ] ) ) {
				continue;
			}
			$specialty = new $class_name();
			$result    = $specialty->generate( $this );
			if ( $result['url_count'] > 0 ) {
				$sitemaps[]  = $result['filename'];
				$url_count  += $result['url_count'];
			}
		}

		$index_xml = $this->build_index( $sitemaps );
		$this->write_file( 'sitemap.xml', $index_xml );

		$file_list   = array_merge( $sitemaps, array( 'sitemap.xml' ) );

		update_option( 'ssg_last_generated', array(
			'time'      => time(),
			'url_count' => $url_count,
			'files'     => $file_list,
		), false );

		return array(
			'url_count'  => $url_count,
			'file_count' => count( $file_list ),
			'files'      => $file_list,
		);
	}

	/**
	 * Generate sitemaps for a post type using batched queries.
	 *
	 * Queries posts in batches to avoid memory exhaustion on large sites,
	 * and splits output files at MAX_URLS_PER_SITEMAP.
	 *
	 * @since 2.0.0
	 *
	 * @param string $post_type Post type slug.
	 * @return array{url_count: int, files: string[]}
	 */
	private function generate_post_type_sitemaps( string $post_type ): array {
		$excluded    = $this->get_excluded_post_ids();
		$priority    = $this->options['priority'][ $post_type ] ?? $this->options['priority']['post'];
		$changefreq  = $this->options['changefreq'][ $post_type ] ?? $this->options['changefreq']['post'];
		$has_hreflang = ! empty( $this->options['enable_hreflang'] ) && $this->is_multilingual_active();

		$files      = array();
		$url_count  = 0;
		$buffer     = array();
		$file_index = 0;

		// Add homepage for the 'page' post type.
		if ( 'page' === $post_type ) {
			$front_page_id = (int) get_option( 'page_on_front' );
			if ( 0 === $front_page_id || 'posts' === get_option( 'show_on_front' ) ) {
				$buffer[] = array(
					'loc'        => home_url( '/' ),
					'lastmod'    => wp_date( 'c' ),
					'changefreq' => 'daily',
					'priority'   => '1.0',
				);
			}
		}

		$page = 1;

		do {
			$args = $this->build_post_query_args( $post_type, $excluded, $page );

			/** This filter is documented in Sitemap_Generator::generate_post_type_sitemaps */
			$args = apply_filters( 'ssg_post_type_query_args', $args, $post_type );

			$post_ids   = get_posts( $args );
			$found_rows = count( $post_ids );

			foreach ( $post_ids as $post_id ) {
				$entry = array(
					'loc'        => get_permalink( $post_id ),
					'lastmod'    => get_post_modified_time( 'c', true, $post_id ),
					'changefreq' => $changefreq,
					'priority'   => $priority,
				);

				if ( $has_hreflang ) {
					$entry['hreflang'] = $this->get_hreflang_entries( $post_id );
				}

				$buffer[] = $entry;

				if ( count( $buffer ) >= self::MAX_URLS_PER_SITEMAP ) {
					$filename = $this->get_split_filename( "sitemap-{$post_type}", $file_index );
					$this->write_urlset_file( $filename, $buffer );
					$files[]    = $filename;
					$url_count += count( $buffer );
					$buffer     = array();
					++$file_index;
				}
			}

			++$page;

			// Free memory between batches.
			wp_cache_flush_group( 'posts' );

		} while ( $found_rows >= self::QUERY_BATCH_SIZE );

		// Write remaining buffer.
		if ( ! empty( $buffer ) ) {
			/** @var array $buffer */
			$buffer = apply_filters( 'ssg_post_type_urls', $buffer, $post_type );

			$filename = $this->get_split_filename( "sitemap-{$post_type}", $file_index );
			$this->write_urlset_file( $filename, $buffer );
			$files[]    = $filename;
			$url_count += count( $buffer );
		}

		return array(
			'url_count' => $url_count,
			'files'     => $files,
		);
	}

	/**
	 * Generate sitemaps for a taxonomy, splitting at the URL limit.
	 *
	 * @since 2.0.0
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @return array{url_count: int, files: string[]}
	 */
	private function generate_taxonomy_sitemaps( string $taxonomy ): array {
		$urls = $this->get_taxonomy_urls( $taxonomy );
		if ( empty( $urls ) ) {
			return array( 'url_count' => 0, 'files' => array() );
		}

		$files     = array();
		$url_count = 0;
		$chunks    = array_chunk( $urls, self::MAX_URLS_PER_SITEMAP );

		foreach ( $chunks as $index => $chunk ) {
			$filename = $this->get_split_filename( "sitemap-tax-{$taxonomy}", $index, count( $chunks ) > 1 );
			$this->write_urlset_file( $filename, $chunk );
			$files[]    = $filename;
			$url_count += count( $chunk );
		}

		return array(
			'url_count' => $url_count,
			'files'     => $files,
		);
	}

	/**
	 * Build a split filename with an optional numeric suffix.
	 *
	 * @since 2.0.0
	 *
	 * @param string $base       Base filename without extension (e.g., 'sitemap-post').
	 * @param int    $index      Zero-based chunk index.
	 * @param bool   $force_suffix Whether to force the numeric suffix even for single chunks.
	 * @return string Filename with .xml extension.
	 */
	private function get_split_filename( string $base, int $index, bool $force_suffix = false ): string {
		if ( 0 === $index && ! $force_suffix ) {
			return "{$base}.xml";
		}

		$suffix = $index + 1;
		return "{$base}-{$suffix}.xml";
	}

	/**
	 * Build standard post query arguments with the exclusion meta_query.
	 *
	 * @since 2.0.0
	 *
	 * @param string $post_type Post type slug.
	 * @param int[]  $excluded  Excluded post IDs.
	 * @param int    $page      Pagination page number.
	 * @return array WP_Query compatible arguments.
	 */
	private function build_post_query_args( string $post_type, array $excluded, int $page = 1 ): array {
		$args = array(
			'post_type'              => $post_type,
			'post_status'            => 'publish',
			'posts_per_page'         => self::QUERY_BATCH_SIZE,
			'paged'                  => $page,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'orderby'                => 'modified',
			'order'                  => 'DESC',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => self::get_exclusion_meta_query(),
		);

		if ( ! empty( $excluded ) ) {
			$args['post__not_in'] = $excluded;
		}

		return $args;
	}

	/**
	 * Get the reusable meta_query for excluding posts from the sitemap.
	 *
	 * @since 2.0.0
	 *
	 * @return array Meta query array compatible with WP_Query.
	 */
	public static function get_exclusion_meta_query(): array {
		return array(
			'relation' => 'OR',
			array(
				'key'     => '_ssg_exclude_sitemap',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => '_ssg_exclude_sitemap',
				'value'   => '1',
				'compare' => '!=',
			),
		);
	}

	/**
	 * Write a urlset XML file using XMLWriter for streaming output.
	 *
	 * @since 2.0.0
	 *
	 * @param string $filename File name relative to the output directory.
	 * @param array  $urls     Array of URL entry arrays.
	 * @return bool True on success.
	 */
	public function write_urlset_file( string $filename, array $urls ): bool {
		$xml = $this->build_urlset_streaming( $urls );
		return $this->write_file( $filename, $xml );
	}

	/**
	 * Build a urlset XML document using XMLWriter for memory-efficient output.
	 *
	 * @since 2.0.0
	 *
	 * @param array $urls Array of URL entry arrays.
	 * @return string Complete XML string.
	 */
	private function build_urlset_streaming( array $urls ): string {
		$has_hreflang = ! empty( $this->options['enable_hreflang'] ) && $this->is_multilingual_active();
		$xsl_enabled  = ! empty( $this->options['enable_xsl'] );

		$writer = new \XMLWriter();
		$writer->openMemory();
		$writer->setIndent( true );
		$writer->setIndentString( "\t" );
		$writer->startDocument( '1.0', 'UTF-8' );

		if ( $xsl_enabled ) {
			$writer->writePi( 'xml-stylesheet', 'type="text/xsl" href="' . $this->site_url . 'sitemap-style.xsl"' );
		}

		$writer->startElementNs( null, 'urlset', 'http://www.sitemaps.org/schemas/sitemap/0.9' );

		if ( $has_hreflang ) {
			$writer->writeAttributeNs( 'xmlns', 'xhtml', null, 'http://www.w3.org/1999/xhtml' );
		}

		foreach ( $urls as $entry ) {
			$writer->startElement( 'url' );

			$writer->writeElement( 'loc', esc_url( $entry['loc'] ) );

			if ( ! empty( $entry['lastmod'] ) ) {
				$writer->writeElement( 'lastmod', $entry['lastmod'] );
			}
			if ( ! empty( $entry['changefreq'] ) ) {
				$writer->writeElement( 'changefreq', $entry['changefreq'] );
			}
			if ( ! empty( $entry['priority'] ) ) {
				$writer->writeElement( 'priority', $entry['priority'] );
			}

			if ( $has_hreflang && ! empty( $entry['hreflang'] ) ) {
				foreach ( $entry['hreflang'] as $hreflang_entry ) {
					$writer->startElement( 'xhtml:link' );
					$writer->writeAttribute( 'rel', 'alternate' );
					$writer->writeAttribute( 'hreflang', $hreflang_entry['lang'] );
					$writer->writeAttribute( 'href', esc_url( $hreflang_entry['href'] ) );
					$writer->endElement();
				}
			}

			$writer->endElement(); // url

			// Periodically flush to reduce peak memory.
			if ( $writer->flush( false ) === false ) {
				break;
			}
		}

		$writer->endElement(); // urlset
		$writer->endDocument();

		return $writer->outputMemory();
	}

	/**
	 * Build a urlset XML document from an array of URL entries.
	 *
	 * Provided for backward compatibility and filter support.
	 *
	 * @since 1.0.0
	 *
	 * @param array $urls Array of associative arrays with keys: loc, lastmod, changefreq,
	 *                    priority, and optionally hreflang.
	 * @return string Complete XML string for the urlset document.
	 */
	public function build_urlset( array $urls ): string {
		return $this->build_urlset_streaming( $urls );
	}

	/**
	 * Build a sitemapindex XML document referencing all sub-sitemaps.
	 *
	 * @since 1.0.0
	 *
	 * @param array $sitemap_files Array of sitemap filenames relative to the output directory.
	 * @return string Complete XML string for the sitemapindex document.
	 */
	public function build_index( array $sitemap_files ): string {
		$xsl_enabled = ! empty( $this->options['enable_xsl'] );

		$writer = new \XMLWriter();
		$writer->openMemory();
		$writer->setIndent( true );
		$writer->setIndentString( "\t" );
		$writer->startDocument( '1.0', 'UTF-8' );

		if ( $xsl_enabled ) {
			$writer->writePi( 'xml-stylesheet', 'type="text/xsl" href="' . $this->site_url . 'sitemap-style.xsl"' );
		}

		$writer->startElementNs( null, 'sitemapindex', 'http://www.sitemaps.org/schemas/sitemap/0.9' );

		$now = wp_date( 'c' );

		foreach ( $sitemap_files as $filename ) {
			$writer->startElement( 'sitemap' );
			$writer->writeElement( 'loc', esc_url( $this->site_url . $filename ) );

			$filepath = $this->output_dir . $filename;
			if ( file_exists( $filepath ) ) {
				$writer->writeElement( 'lastmod', wp_date( 'c', filemtime( $filepath ) ) );
			} else {
				$writer->writeElement( 'lastmod', $now );
			}

			$writer->endElement(); // sitemap
		}

		$writer->endElement(); // sitemapindex
		$writer->endDocument();

		return $writer->outputMemory();
	}

	/**
	 * Write content to a file in the output directory.
	 *
	 * Uses the WordPress Filesystem API with a direct file fallback.
	 *
	 * @since 1.0.0
	 *
	 * @param string $filename File name relative to the output directory.
	 * @param string $content  The content to write (typically XML).
	 * @return bool True on successful write, false on failure.
	 */
	public function write_file( string $filename, string $content ): bool {
		$filepath = $this->output_dir . sanitize_file_name( $filename );

		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! $wp_filesystem ) {
			WP_Filesystem();
		}

		if ( $wp_filesystem && $wp_filesystem->put_contents( $filepath, $content, FS_CHMOD_FILE ) ) {
			$this->maybe_write_gzip( $filepath, $content, $wp_filesystem );
			return true;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$written = (bool) file_put_contents( $filepath, $content );

		if ( $written ) {
			$this->maybe_write_gzip( $filepath, $content, null );
		}

		return $written;
	}

	/**
	 * Optionally write a gzip-compressed version of a file.
	 *
	 * @since 2.1.0
	 *
	 * @param string                $filepath       Absolute path to the original file.
	 * @param string                $content        File content to compress.
	 * @param \WP_Filesystem_Base|null $wp_filesystem Filesystem instance or null.
	 * @return void
	 */
	private function maybe_write_gzip( string $filepath, string $content, ?\WP_Filesystem_Base $wp_filesystem ): void {
		if ( empty( $this->options['gzip_enabled'] ) || ! function_exists( 'gzencode' ) ) {
			return;
		}

		$gz_content = gzencode( $content, 9 );
		if ( false === $gz_content ) {
			return;
		}

		$gz_path = $filepath . '.gz';
		if ( $wp_filesystem ) {
			$wp_filesystem->put_contents( $gz_path, $gz_content, FS_CHMOD_FILE );
		} else {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $gz_path, $gz_content );
		}
	}

	/**
	 * Get the list of post types to include in the sitemap.
	 *
	 * @since 1.0.0
	 *
	 * @return string[] Array of validated post type slugs.
	 */
	private function get_included_post_types(): array {
		$configured = $this->options['post_types'] ?? array( 'post', 'page' );
		$valid      = array_filter( $configured, 'post_type_exists' );

		/**
		 * Filter the post types included in the sitemap.
		 *
		 * @param array $valid Validated post type slugs.
		 */
		return apply_filters( 'ssg_included_post_types', array_values( $valid ) );
	}

	/**
	 * Get the list of taxonomies to include in the sitemap.
	 *
	 * @since 1.0.0
	 *
	 * @return string[] Array of validated taxonomy slugs.
	 */
	private function get_included_taxonomies(): array {
		$configured = $this->options['taxonomies'] ?? array( 'category', 'post_tag' );
		$valid      = array_filter( $configured, 'taxonomy_exists' );

		/**
		 * Filter the taxonomies included in the sitemap.
		 *
		 * @param array $valid Validated taxonomy slugs.
		 */
		return apply_filters( 'ssg_included_taxonomies', array_values( $valid ) );
	}

	/**
	 * Get the list of post IDs excluded from the sitemap.
	 *
	 * @since 1.0.0
	 *
	 * @return int[] Array of excluded post IDs.
	 */
	private function get_excluded_post_ids(): array {
		$raw = $this->options['excluded_posts'] ?? '';
		if ( empty( $raw ) ) {
			return array();
		}

		return array_filter( array_map( 'absint', explode( ',', $raw ) ) );
	}

	/**
	 * Get URL entries for a given taxonomy.
	 *
	 * @since 1.0.0
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @return array Array of URL entry arrays.
	 */
	private function get_taxonomy_urls( string $taxonomy ): array {
		$priority   = $this->options['priority']['archive'] ?? '0.4';
		$changefreq = $this->options['changefreq']['archive'] ?? 'weekly';

		$terms = get_terms( array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => true,
			'fields'     => 'all',
		) );

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}

		$urls = array();

		foreach ( $terms as $term ) {
			$link = get_term_link( $term );
			if ( is_wp_error( $link ) ) {
				continue;
			}

			$urls[] = array(
				'loc'        => $link,
				'lastmod'    => wp_date( 'c' ),
				'changefreq' => $changefreq,
				'priority'   => $priority,
			);
		}

		/**
		 * Filter URLs for a taxonomy sitemap.
		 *
		 * @param array  $urls     URL entries.
		 * @param string $taxonomy Taxonomy slug.
		 */
		return apply_filters( 'ssg_taxonomy_urls', $urls, $taxonomy );
	}

	/**
	 * Get URL entries for author archive pages.
	 *
	 * @since 1.0.0
	 *
	 * @return array Array of URL entry arrays.
	 */
	private function get_author_urls(): array {
		$priority   = $this->options['priority']['author'] ?? '0.3';
		$changefreq = $this->options['changefreq']['author'] ?? 'monthly';

		$authors = get_users( array(
			'has_published_posts' => true,
			'fields'             => array( 'ID' ),
		) );

		if ( empty( $authors ) ) {
			return array();
		}

		$urls = array();

		foreach ( $authors as $author ) {
			$urls[] = array(
				'loc'        => get_author_posts_url( $author->ID ),
				'lastmod'    => wp_date( 'c' ),
				'changefreq' => $changefreq,
				'priority'   => $priority,
			);
		}

		/**
		 * Filter URLs for the author sitemap.
		 *
		 * @param array $urls URL entries.
		 */
		return apply_filters( 'ssg_author_urls', $urls );
	}

	/**
	 * Get custom URL entries from the plugin settings.
	 *
	 * @since 2.0.0
	 *
	 * @return array Array of URL entry arrays.
	 */
	private function get_custom_urls(): array {
		$raw = $this->options['custom_urls'] ?? '';

		if ( empty( $raw ) ) {
			return array();
		}

		$lines = array_filter( array_map( 'trim', explode( "\n", $raw ) ) );
		$urls  = array();

		foreach ( $lines as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			$url   = $parts[0] ?? '';

			if ( empty( $url ) || ! wp_http_validate_url( $url ) ) {
				continue;
			}

			$urls[] = array(
				'loc'        => $url,
				'lastmod'    => wp_date( 'c' ),
				'changefreq' => $parts[2] ?? 'monthly',
				'priority'   => $parts[1] ?? '0.5',
			);
		}

		/**
		 * Filter custom URL entries.
		 *
		 * @param array $urls Custom URL entries.
		 */
		return apply_filters( 'ssg_custom_urls', $urls );
	}

	/**
	 * Get hreflang entries for a post.
	 *
	 * @since 2.0.0
	 *
	 * @param int $post_id Post ID to get translations for.
	 * @return array Array of hreflang entries with 'lang' and 'href' keys.
	 */
	private function get_hreflang_entries( int $post_id ): array {
		$entries = array();

		if ( function_exists( 'icl_get_languages' ) ) {
			$languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => true ) );

			if ( is_array( $languages ) ) {
				foreach ( $languages as $lang_code => $lang_data ) {
					$translated_id = apply_filters( 'wpml_object_id', $post_id, get_post_type( $post_id ), false, $lang_code );

					if ( $translated_id && 'publish' === get_post_status( $translated_id ) ) {
						$entries[] = array(
							'lang' => $lang_code,
							'href' => get_permalink( $translated_id ),
						);
					}
				}
			}
		} elseif ( function_exists( 'pll_get_post_translations' ) ) {
			$translations = pll_get_post_translations( $post_id );

			foreach ( $translations as $lang => $translated_id ) {
				if ( $translated_id && 'publish' === get_post_status( $translated_id ) ) {
					$entries[] = array(
						'lang' => $lang,
						'href' => get_permalink( $translated_id ),
					);
				}
			}
		}

		/**
		 * Filter hreflang entries for a post.
		 *
		 * @param array $entries Hreflang entries.
		 * @param int   $post_id Post ID.
		 */
		return apply_filters( 'ssg_hreflang_entries', $entries, $post_id );
	}

	/**
	 * Check if a supported multilingual plugin is active.
	 *
	 * @since 2.0.0
	 *
	 * @return bool True if WPML or Polylang is active.
	 */
	private function is_multilingual_active(): bool {
		return defined( 'ICL_SITEPRESS_VERSION' ) || function_exists( 'pll_languages_list' );
	}

	/**
	 * Generate the XSL stylesheet for human-readable sitemap viewing.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function generate_xsl_stylesheet(): void {
		$xsl = '<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="2.0"
	xmlns:html="http://www.w3.org/TR/REC-html40"
	xmlns:sitemap="http://www.sitemaps.org/schemas/sitemap/0.9"
	xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"
	xmlns:video="http://www.google.com/schemas/sitemap-video/1.1"
	xmlns:news="http://www.google.com/schemas/sitemap-news/0.9"
	xmlns:xhtml="http://www.w3.org/1999/xhtml"
	xmlns:xsl="http://www.w3.org/1999/XSL/Transform">
<xsl:output method="html" version="1.0" encoding="UTF-8" indent="yes"/>
<xsl:template match="/">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
	<title>XML Sitemap</title>
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<style type="text/css">
		body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen, Ubuntu, sans-serif; color: #333; max-width: 1200px; margin: 0 auto; padding: 20px; background: #f5f5f5; }
		h1 { color: #1d2327; font-size: 24px; margin-bottom: 4px; }
		.desc { color: #666; margin-bottom: 20px; font-size: 14px; }
		table { border-collapse: collapse; width: 100%; background: #fff; border-radius: 6px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
		th { background: #2271b1; color: #fff; text-align: left; padding: 12px 16px; font-size: 13px; font-weight: 600; }
		td { padding: 10px 16px; border-bottom: 1px solid #eee; font-size: 13px; }
		tr:hover td { background: #f0f6fc; }
		td a { color: #2271b1; text-decoration: none; }
		td a:hover { text-decoration: underline; }
		.count { color: #666; font-size: 13px; margin: 16px 0; }
		.badge { display: inline-block; padding: 2px 8px; border-radius: 3px; font-size: 11px; font-weight: 600; }
		.badge-index { background: #dff0d8; color: #3c763d; }
		.badge-urlset { background: #d9edf7; color: #31708f; }
	</style>
</head>
<body>
	<h1>XML Sitemap</h1>
	<p class="desc">Generated by Static Sitemap Generator for WordPress.</p>

	<xsl:choose>
		<xsl:when test="sitemap:sitemapindex">
			<p class="count"><span class="badge badge-index">Sitemap Index</span> &#160; <xsl:value-of select="count(sitemap:sitemapindex/sitemap:sitemap)"/> sitemaps</p>
			<table>
				<thead><tr><th>Sitemap URL</th><th>Last Modified</th></tr></thead>
				<tbody>
					<xsl:for-each select="sitemap:sitemapindex/sitemap:sitemap">
						<tr>
							<td><a href="{sitemap:loc}"><xsl:value-of select="sitemap:loc"/></a></td>
							<td><xsl:value-of select="sitemap:lastmod"/></td>
						</tr>
					</xsl:for-each>
				</tbody>
			</table>
		</xsl:when>
		<xsl:otherwise>
			<p class="count"><span class="badge badge-urlset">URL Set</span> &#160; <xsl:value-of select="count(sitemap:urlset/sitemap:url)"/> URLs</p>
			<table>
				<thead><tr><th>URL</th><th>Priority</th><th>Change Freq</th><th>Last Modified</th></tr></thead>
				<tbody>
					<xsl:for-each select="sitemap:urlset/sitemap:url">
						<tr>
							<td><a href="{sitemap:loc}"><xsl:value-of select="sitemap:loc"/></a></td>
							<td><xsl:value-of select="sitemap:priority"/></td>
							<td><xsl:value-of select="sitemap:changefreq"/></td>
							<td><xsl:value-of select="sitemap:lastmod"/></td>
						</tr>
					</xsl:for-each>
				</tbody>
			</table>
		</xsl:otherwise>
	</xsl:choose>
</body>
</html>
</xsl:template>
</xsl:stylesheet>';

		$this->write_file( 'sitemap-style.xsl', $xsl );
	}

	/**
	 * Delete all generated sitemap files and clean up metadata.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function cleanup(): void {
		$meta = get_option( 'ssg_last_generated', array() );

		$files_to_remove = $meta['files'] ?? array();
		$extra_files     = array( 'sitemap-style.xsl', 'sitemap-news.xml', 'sitemap-images.xml', 'sitemap-video.xml', 'sitemap-custom.xml' );
		$files_to_remove = array_unique( array_merge( $files_to_remove, $extra_files ) );

		foreach ( $files_to_remove as $file ) {
			$path = $this->output_dir . $file;
			if ( file_exists( $path ) ) {
				wp_delete_file( $path );
			}
		}

		delete_option( 'ssg_last_generated' );
	}
}
