<?php
/**
 * Image Sitemap generator.
 *
 * @package Jestart\SitemapGenerator
 */

namespace Jestart\SitemapGenerator;

defined( 'ABSPATH' ) || exit;

/**
 * Extracts images from post content and generates image sitemap entries.
 *
 * Collects featured images, gallery images, and inline content images from
 * posts and builds an XML sitemap following the Google Image Sitemap extension.
 * External images (different host) are automatically excluded.
 *
 * @since 2.0.0
 *
 * @link https://developers.google.com/search/docs/crawling-indexing/sitemaps/image-sitemaps
 */
class Sitemap_Images {

	/**
	 * Image sitemap XML namespace.
	 *
	 * @since 2.0.0
	 * @var string
	 */
	private const IMAGE_NS = 'http://www.google.com/schemas/sitemap-image/1.1';

	/**
	 * Maximum images per URL entry as per Google specification.
	 *
	 * @since 2.0.0
	 * @var int
	 */
	private const MAX_IMAGES_PER_URL = 1000;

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
	 * @since 2.0.0
	 * @var array
	 */
	private array $options;

	/**
	 * Site host for determining local images.
	 *
	 * @since 2.0.0
	 * @var string
	 */
	private string $site_host;

	/**
	 * Initialize the image sitemap generator with plugin options and site host.
	 *
	 * @since 2.0.0
	 */
	public function __construct() {
		$this->options   = get_option( 'ssg_options', array() );
		$this->site_host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/**
	 * Check whether the image sitemap feature is enabled in settings.
	 *
	 * @since 2.0.0
	 *
	 * @return bool True if the image sitemap is enabled, false otherwise.
	 */
	public function is_enabled(): bool {
		return ! empty( $this->options['images_enabled'] );
	}

	/**
	 * Extract images from a post.
	 *
	 * Collects the featured image, gallery images, and inline content images.
	 * Skips external images hosted on a different domain. Deduplicates by URL.
	 *
	 * @since 2.0.0
	 *
	 * @param int $post_id Post ID to extract images from.
	 * @return array Array of image data arrays, each with keys: loc, title, caption.
	 */
	public function extract_images( int $post_id ): array {
		$images = array();
		$seen   = array();

		// 1. Featured image.
		$thumbnail_id = get_post_thumbnail_id( $post_id );
		if ( $thumbnail_id ) {
			$image_data = $this->get_attachment_data( (int) $thumbnail_id );
			if ( $image_data && ! isset( $seen[ $image_data['loc'] ] ) ) {
				$images[]                   = $image_data;
				$seen[ $image_data['loc'] ] = true;
			}
		}

		// 2. Gallery images.
		$gallery_ids = $this->get_gallery_image_ids( $post_id );
		foreach ( $gallery_ids as $attachment_id ) {
			if ( count( $images ) >= self::MAX_IMAGES_PER_URL ) {
				break;
			}

			$image_data = $this->get_attachment_data( $attachment_id );
			if ( $image_data && ! isset( $seen[ $image_data['loc'] ] ) ) {
				$images[]                   = $image_data;
				$seen[ $image_data['loc'] ] = true;
			}
		}

		// 3. Images from post content.
		$post    = get_post( $post_id );
		$content = $post ? $post->post_content : '';

		if ( ! empty( $content ) ) {
			$content_images = $this->extract_images_from_html( $content );
			foreach ( $content_images as $image_data ) {
				if ( count( $images ) >= self::MAX_IMAGES_PER_URL ) {
					break;
				}

				if ( ! isset( $seen[ $image_data['loc'] ] ) ) {
					$images[]                   = $image_data;
					$seen[ $image_data['loc'] ] = true;
				}
			}
		}

		/**
		 * Filter the images extracted from a post.
		 *
		 * @param array $images  Array of image data.
		 * @param int   $post_id Post ID.
		 */
		return apply_filters( 'ssg_post_images', $images, $post_id );
	}

	/**
	 * Get attachment data for a media library image.
	 *
	 * @since 2.0.0
	 *
	 * @param int $attachment_id Attachment post ID.
	 * @return array|null Associative array with keys loc, title, caption, or null if invalid.
	 */
	private function get_attachment_data( int $attachment_id ): ?array {
		$url = wp_get_attachment_url( $attachment_id );

		if ( ! $url || ! $this->is_local_url( $url ) ) {
			return null;
		}

		$attachment = get_post( $attachment_id );
		if ( ! $attachment ) {
			return null;
		}

		return array(
			'loc'     => $url,
			'title'   => $attachment->post_title ?: '',
			'caption' => $attachment->post_excerpt ?: '',
		);
	}

	/**
	 * Get image IDs from gallery shortcodes and Gutenberg gallery blocks.
	 *
	 * @since 2.0.0
	 *
	 * @param int $post_id Post ID to scan for galleries.
	 * @return int[] Array of unique attachment IDs found in galleries.
	 */
	private function get_gallery_image_ids( int $post_id ): array {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array();
		}

		$ids     = array();
		$content = $post->post_content;

		if ( has_shortcode( $content, 'gallery' ) ) {
			$pattern = get_shortcode_regex( array( 'gallery' ) );
			if ( preg_match_all( '/' . $pattern . '/s', $content, $matches ) ) {
				foreach ( $matches[3] as $attr_string ) {
					$attrs = shortcode_parse_atts( $attr_string );
					if ( ! empty( $attrs['ids'] ) ) {
						$gallery_ids = array_filter( array_map( 'absint', explode( ',', $attrs['ids'] ) ) );
						$ids         = array_merge( $ids, $gallery_ids );
					}
				}
			}
		}

		if ( preg_match_all( '/wp-image-(\d+)/', $content, $matches ) ) {
			$block_ids = array_filter( array_map( 'absint', $matches[1] ) );
			$ids       = array_merge( $ids, $block_ids );
		}

		return array_unique( $ids );
	}

	/**
	 * Extract image URLs from HTML content using DOM parsing.
	 *
	 * @since 2.0.0
	 *
	 * @param string $html HTML content to scan for images.
	 * @return array Array of image data arrays, each with keys: loc, title, caption.
	 */
	private function extract_images_from_html( string $html ): array {
		$images = array();

		if ( empty( $html ) ) {
			return $images;
		}

		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();

		$img_tags = $doc->getElementsByTagName( 'img' );

		foreach ( $img_tags as $img ) {
			$src = $img->getAttribute( 'src' );

			if ( empty( $src ) ) {
				continue;
			}

			if ( ! preg_match( '#^https?://#i', $src ) ) {
				$src = home_url( $src );
			}

			$src = preg_replace( '/-\d+x\d+(?=\.\w{3,4}$)/', '', $src );

			if ( ! $this->is_local_url( $src ) ) {
				continue;
			}

			$title   = $img->getAttribute( 'title' ) ?: $img->getAttribute( 'alt' );
			$caption = $img->getAttribute( 'alt' ) ?: '';

			$images[] = array(
				'loc'     => $src,
				'title'   => $title ?: '',
				'caption' => $caption,
			);
		}

		return $images;
	}

	/**
	 * Check whether a URL belongs to the local site.
	 *
	 * @since 2.0.0
	 *
	 * @param string $url URL to check.
	 * @return bool True if the URL belongs to the local site.
	 */
	private function is_local_url( string $url ): bool {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return $host === $this->site_host;
	}

	/**
	 * Generate and write the image sitemap file to disk using batched queries.
	 *
	 * @since 2.0.0
	 *
	 * @param Sitemap_Generator|null $generator Generator instance for file writing.
	 * @return array{url_count: int, filename: string}
	 */
	public function generate( ?Sitemap_Generator $generator = null ): array {
		$post_types = $this->options['post_types'] ?? array( 'post', 'page' );
		$filename   = 'sitemap-images.xml';
		$generator  = $generator ?? new Sitemap_Generator();

		$writer = new \XMLWriter();
		$writer->openMemory();
		$writer->setIndent( true );
		$writer->setIndentString( "\t" );
		$writer->startDocument( '1.0', 'UTF-8' );

		$writer->writePi( 'xml-stylesheet', 'type="text/xsl" href="' . esc_url( home_url( '/sitemap-style.xsl' ) ) . '"' );

		$writer->startElementNs( null, 'urlset', 'http://www.sitemaps.org/schemas/sitemap/0.9' );
		$writer->writeAttributeNs( 'xmlns', 'image', null, self::IMAGE_NS );

		$url_count = 0;

		foreach ( $post_types as $post_type ) {
			$page = 1;

			do {
				$post_ids = get_posts( array(
					'post_type'              => $post_type,
					'post_status'            => 'publish',
					'posts_per_page'         => self::QUERY_BATCH_SIZE,
					'paged'                  => $page,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'orderby'                => 'modified',
					'order'                  => 'DESC',
					'update_post_term_cache' => false,
					'meta_query'             => Sitemap_Generator::get_exclusion_meta_query(),
				) );

				$found_rows = count( $post_ids );

				foreach ( $post_ids as $post_id ) {
					$images = $this->extract_images( $post_id );

					if ( empty( $images ) ) {
						continue;
					}

					$writer->startElement( 'url' );
					$writer->writeElement( 'loc', esc_url( get_permalink( $post_id ) ) );

					foreach ( $images as $image ) {
						$writer->startElement( 'image:image' );
						$writer->writeElement( 'image:loc', esc_url( $image['loc'] ) );

						if ( ! empty( $image['title'] ) ) {
							$writer->writeElement( 'image:title', $image['title'] );
						}
						if ( ! empty( $image['caption'] ) ) {
							$writer->writeElement( 'image:caption', $image['caption'] );
						}

						$writer->endElement(); // image:image
					}

					$writer->endElement(); // url
					++$url_count;
				}

				++$page;
				wp_cache_flush_group( 'posts' );

			} while ( $found_rows >= self::QUERY_BATCH_SIZE );
		}

		$writer->endElement(); // urlset
		$writer->endDocument();

		$generator->write_file( $filename, $writer->outputMemory() );

		return array(
			'url_count' => $url_count,
			'filename'  => $filename,
		);
	}

	/**
	 * Get default options for the image sitemap feature.
	 *
	 * @since 2.0.0
	 *
	 * @return array Default image sitemap options.
	 */
	public static function get_defaults(): array {
		return array(
			'images_enabled' => false,
		);
	}
}
