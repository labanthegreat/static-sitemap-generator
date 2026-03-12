<?php
/**
 * Video Sitemap generator.
 *
 * @package Jestart\SitemapGenerator
 */

namespace Jestart\SitemapGenerator;

defined( 'ABSPATH' ) || exit;

/**
 * Detects video embeds in post content and generates a video sitemap.
 *
 * Scans post content for YouTube and Vimeo URLs, iframes, and embed shortcodes,
 * fetches video metadata via oEmbed with transient caching, and builds an XML
 * sitemap following the Google Video Sitemap extension.
 *
 * @since 2.0.0
 *
 * @link https://developers.google.com/search/docs/crawling-indexing/sitemaps/video-sitemaps
 */
class Sitemap_Video {

	/**
	 * Video sitemap XML namespace.
	 *
	 * @since 2.0.0
	 * @var string
	 */
	private const VIDEO_NS = 'http://www.google.com/schemas/sitemap-video/1.1';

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
	 * Transient cache TTL for oEmbed metadata (1 day).
	 *
	 * @since 2.0.0
	 * @var int
	 */
	private const OEMBED_CACHE_TTL = DAY_IN_SECONDS;

	/**
	 * Maximum description length for video sitemap entries.
	 *
	 * @since 2.0.0
	 * @var int
	 */
	private const MAX_DESCRIPTION_LENGTH = 2048;

	/**
	 * YouTube URL patterns for video ID extraction.
	 *
	 * @since 2.0.0
	 * @var string[]
	 */
	private const YOUTUBE_PATTERNS = array(
		'#(?:https?://)?(?:www\.)?youtube\.com/watch\?v=([a-zA-Z0-9_-]{11})#',
		'#(?:https?://)?(?:www\.)?youtube\.com/embed/([a-zA-Z0-9_-]{11})#',
		'#(?:https?://)?youtu\.be/([a-zA-Z0-9_-]{11})#',
	);

	/**
	 * Vimeo URL patterns for video ID extraction.
	 *
	 * @since 2.0.0
	 * @var string[]
	 */
	private const VIMEO_PATTERNS = array(
		'#(?:https?://)?(?:www\.)?vimeo\.com/(\d+)#',
		'#(?:https?://)?player\.vimeo\.com/video/(\d+)#',
	);

	/**
	 * Initialize the video sitemap generator with plugin options.
	 *
	 * @since 2.0.0
	 */
	public function __construct() {
		$this->options = get_option( 'ssg_options', array() );
	}

	/**
	 * Check whether the video sitemap feature is enabled in settings.
	 *
	 * @since 2.0.0
	 *
	 * @return bool True if the video sitemap is enabled, false otherwise.
	 */
	public function is_enabled(): bool {
		return ! empty( $this->options['video_enabled'] );
	}

	/**
	 * Extract video data from a post's content.
	 *
	 * @since 2.0.0
	 *
	 * @param int $post_id Post ID to extract videos from.
	 * @return array Array of video data arrays.
	 */
	public function extract_videos( int $post_id ): array {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array();
		}

		$content = $post->post_content;
		$videos  = array();
		$seen    = array();

		$videos = array_merge(
			$videos,
			$this->extract_platform_videos( $content, self::YOUTUBE_PATTERNS, '', 'youtube', $post, $seen )
		);

		$videos = array_merge(
			$videos,
			$this->extract_platform_videos( $content, self::VIMEO_PATTERNS, 'vimeo_', 'vimeo', $post, $seen )
		);

		/**
		 * Filter the videos extracted from a post.
		 *
		 * @param array $videos  Array of video data.
		 * @param int   $post_id Post ID.
		 */
		return apply_filters( 'ssg_post_videos', $videos, $post_id );
	}

	/**
	 * Extract videos matching platform-specific patterns.
	 *
	 * @since 2.0.0
	 *
	 * @param string    $content  Post content to scan.
	 * @param string[]  $patterns Regex patterns with video ID capture group.
	 * @param string    $id_prefix Prefix for deduplication keys.
	 * @param string    $platform Platform name ('youtube' or 'vimeo').
	 * @param \WP_Post  $post     Post object.
	 * @param array     &$seen    Reference to deduplication array.
	 * @return array Array of video data arrays.
	 */
	private function extract_platform_videos(
		string $content,
		array $patterns,
		string $id_prefix,
		string $platform,
		\WP_Post $post,
		array &$seen
	): array {
		$videos = array();

		foreach ( $patterns as $pattern ) {
			if ( ! preg_match_all( $pattern, $content, $matches ) ) {
				continue;
			}

			foreach ( $matches[1] as $video_id ) {
				$key = $id_prefix . $video_id;
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;

				$video_data = 'youtube' === $platform
					? $this->get_youtube_data( $video_id, $post )
					: $this->get_vimeo_data( $video_id, $post );

				if ( $video_data ) {
					$videos[] = $video_data;
				}
			}
		}

		return $videos;
	}

	/**
	 * Get metadata for a YouTube video.
	 *
	 * @since 2.0.0
	 *
	 * @param string    $video_id YouTube video ID (11 characters).
	 * @param \WP_Post  $post     The post object containing the video embed.
	 * @return array|null Video data array or null on failure.
	 */
	private function get_youtube_data( string $video_id, \WP_Post $post ): ?array {
		$player_url    = 'https://www.youtube.com/embed/' . $video_id;
		$thumbnail_url = 'https://img.youtube.com/vi/' . $video_id . '/maxresdefault.jpg';
		$content_url   = 'https://www.youtube.com/watch?v=' . $video_id;

		$oembed = $this->get_oembed_data( $content_url );

		return array(
			'thumbnail_loc'    => $oembed['thumbnail_url'] ?? $thumbnail_url,
			'title'            => $oembed['title'] ?? get_the_title( $post ),
			'description'      => $oembed['description'] ?? wp_trim_words( wp_strip_all_tags( $post->post_content ), 50 ),
			'content_loc'      => $content_url,
			'player_loc'       => $player_url,
			'publication_date' => get_the_date( 'c', $post ),
		);
	}

	/**
	 * Get metadata for a Vimeo video.
	 *
	 * @since 2.0.0
	 *
	 * @param string    $video_id Vimeo video ID (numeric).
	 * @param \WP_Post  $post     The post object containing the video embed.
	 * @return array|null Video data array or null if thumbnail is unavailable.
	 */
	private function get_vimeo_data( string $video_id, \WP_Post $post ): ?array {
		$player_url  = 'https://player.vimeo.com/video/' . $video_id;
		$content_url = 'https://vimeo.com/' . $video_id;

		$oembed        = $this->get_oembed_data( $content_url );
		$thumbnail_url = $oembed['thumbnail_url'] ?? '';

		if ( empty( $thumbnail_url ) ) {
			return null;
		}

		return array(
			'thumbnail_loc'    => $thumbnail_url,
			'title'            => $oembed['title'] ?? get_the_title( $post ),
			'description'      => $oembed['description'] ?? wp_trim_words( wp_strip_all_tags( $post->post_content ), 50 ),
			'content_loc'      => $content_url,
			'player_loc'       => $player_url,
			'publication_date' => get_the_date( 'c', $post ),
		);
	}

	/**
	 * Fetch oEmbed data for a video URL with transient caching.
	 *
	 * @since 2.0.0
	 *
	 * @param string $url The video URL to fetch oEmbed data for.
	 * @return array Associative array of oEmbed data, or empty array on failure.
	 */
	private function get_oembed_data( string $url ): array {
		$cache_key = 'ssg_oembed_' . md5( $url );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return is_array( $cached ) ? $cached : array();
		}

		$data = array();

		$oembed_url = '';
		if ( str_contains( $url, 'youtube.com' ) || str_contains( $url, 'youtu.be' ) ) {
			$oembed_url = 'https://www.youtube.com/oembed?url=' . rawurlencode( $url ) . '&format=json';
		} elseif ( str_contains( $url, 'vimeo.com' ) ) {
			$oembed_url = 'https://vimeo.com/api/oembed.json?url=' . rawurlencode( $url );
		}

		if ( ! empty( $oembed_url ) ) {
			$response = wp_remote_get( $oembed_url, array(
				'timeout'   => 10,
				'sslverify' => true,
			) );

			if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
				$body = json_decode( wp_remote_retrieve_body( $response ), true );
				if ( is_array( $body ) ) {
					$data = $body;
				}
			}
		}

		set_transient( $cache_key, $data, self::OEMBED_CACHE_TTL );

		return $data;
	}

	/**
	 * Write a video element to the XMLWriter.
	 *
	 * @since 2.0.0
	 *
	 * @param \XMLWriter $writer XMLWriter instance.
	 * @param array      $video  Video data array.
	 * @return void
	 */
	private function write_video_element( \XMLWriter $writer, array $video ): void {
		$writer->startElement( 'video:video' );

		$writer->writeElement( 'video:thumbnail_loc', esc_url( $video['thumbnail_loc'] ) );
		$writer->writeElement( 'video:title', $video['title'] );
		$writer->writeElement( 'video:description', mb_substr( $video['description'], 0, self::MAX_DESCRIPTION_LENGTH ) );

		if ( ! empty( $video['content_loc'] ) ) {
			$writer->writeElement( 'video:content_loc', esc_url( $video['content_loc'] ) );
		}
		if ( ! empty( $video['player_loc'] ) ) {
			$writer->writeElement( 'video:player_loc', esc_url( $video['player_loc'] ) );
		}
		if ( ! empty( $video['publication_date'] ) ) {
			$writer->writeElement( 'video:publication_date', $video['publication_date'] );
		}

		$writer->endElement(); // video:video
	}

	/**
	 * Generate and write the video sitemap file to disk using batched queries.
	 *
	 * @since 2.0.0
	 *
	 * @param Sitemap_Generator|null $generator Generator instance for file writing.
	 * @return array{url_count: int, filename: string}
	 */
	public function generate( ?Sitemap_Generator $generator = null ): array {
		$post_types = $this->options['post_types'] ?? array( 'post', 'page' );
		$filename   = 'sitemap-video.xml';
		$generator  = $generator ?? new Sitemap_Generator();

		$writer = new \XMLWriter();
		$writer->openMemory();
		$writer->setIndent( true );
		$writer->setIndentString( "\t" );
		$writer->startDocument( '1.0', 'UTF-8' );

		$writer->writePi( 'xml-stylesheet', 'type="text/xsl" href="' . esc_url( home_url( '/sitemap-style.xsl' ) ) . '"' );

		$writer->startElementNs( null, 'urlset', 'http://www.sitemaps.org/schemas/sitemap/0.9' );
		$writer->writeAttributeNs( 'xmlns', 'video', null, self::VIDEO_NS );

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
					$videos = $this->extract_videos( $post_id );

					if ( empty( $videos ) ) {
						continue;
					}

					$writer->startElement( 'url' );
					$writer->writeElement( 'loc', esc_url( get_permalink( $post_id ) ) );

					foreach ( $videos as $video ) {
						$this->write_video_element( $writer, $video );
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
	 * Get default options for the video sitemap feature.
	 *
	 * @since 2.0.0
	 *
	 * @return array Default video sitemap options.
	 */
	public static function get_defaults(): array {
		return array(
			'video_enabled' => false,
		);
	}
}
