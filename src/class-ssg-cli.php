<?php
/**
 * WP-CLI commands for Static Sitemap Generator.
 *
 * @package Jestart\SitemapGenerator
 */

namespace Jestart\SitemapGenerator;

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * WP-CLI command class for managing static XML sitemaps.
 *
 * Provides subcommands for generating, validating, pinging, listing,
 * inspecting, and cleaning up sitemap files from the command line.
 *
 * @since 2.0.0
 *
 * ## EXAMPLES
 *
 *     # Generate all sitemaps
 *     $ wp sitemap generate
 *
 *     # Generate only the news sitemap
 *     $ wp sitemap generate --type=news
 *
 *     # Show sitemap status
 *     $ wp sitemap status
 *
 *     # List generated files
 *     $ wp sitemap list
 *
 *     # Validate sitemaps
 *     $ wp sitemap validate
 *
 *     # Ping search engines
 *     $ wp sitemap ping
 *
 *     # Remove all generated files
 *     $ wp sitemap clean
 */
class SSG_CLI extends \WP_CLI_Command {

	/**
	 * Specialty sitemap type configurations.
	 *
	 * @since 2.0.0
	 * @var array<string, array{class: string, label: string}>
	 */
	private const SPECIALTY_TYPES = array(
		'news'   => array( 'class' => Sitemap_News::class,   'label' => 'News' ),
		'images' => array( 'class' => Sitemap_Images::class, 'label' => 'Images' ),
		'video'  => array( 'class' => Sitemap_Video::class,  'label' => 'Video' ),
	);

	/**
	 * Generate sitemaps.
	 *
	 * ## OPTIONS
	 *
	 * [--type=<type>]
	 * : Generate a specific sitemap type. Options: all, standard, news, images, video.
	 * ---
	 * default: all
	 * options:
	 *   - all
	 *   - standard
	 *   - news
	 *   - images
	 *   - video
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp sitemap generate
	 *     $ wp sitemap generate --type=news
	 *
	 * @since 2.0.0
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Associative arguments including optional 'type'.
	 * @return void
	 */
	public function generate( array $args, array $assoc_args ): void {
		$type       = $assoc_args['type'] ?? 'all';
		$start_time = microtime( true );

		if ( in_array( $type, array( 'all', 'standard' ), true ) ) {
			\WP_CLI::log( 'Generating standard sitemaps...' );
			$generator = new Sitemap_Generator();
			$result    = $generator->generate();
			\WP_CLI::log( sprintf(
				'  Standard: %d URLs across %d files.',
				$result['url_count'],
				$result['file_count']
			) );
		}

		foreach ( self::SPECIALTY_TYPES as $specialty_type => $config ) {
			if ( ! in_array( $type, array( 'all', $specialty_type ), true ) ) {
				continue;
			}

			$instance = new $config['class']();

			if ( $instance->is_enabled() || $specialty_type === $type ) {
				\WP_CLI::log( sprintf( 'Generating %s sitemap...', strtolower( $config['label'] ) ) );
				$result = $instance->generate();
				\WP_CLI::log( sprintf( '  %s: %d URLs.', $config['label'], $result['url_count'] ) );
			} elseif ( 'all' === $type ) {
				\WP_CLI::log( sprintf( '%s sitemap: disabled (skipping).', $config['label'] ) );
			}
		}

		$elapsed = round( microtime( true ) - $start_time, 2 );
		\WP_CLI::success( "Sitemap generation completed in {$elapsed}s." );
	}

	/**
	 * Ping search engines about the sitemap.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp sitemap ping
	 *
	 * @since 2.0.0
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Associative arguments (unused).
	 * @return void
	 */
	public function ping( array $args, array $assoc_args ): void {
		\WP_CLI::log( 'Pinging search engines...' );

		$ping    = new Sitemap_Ping();
		$results = $ping->ping_search_engines();

		foreach ( $results as $engine => $code ) {
			$name = ucfirst( sanitize_text_field( $engine ) );

			if ( false === $code ) {
				\WP_CLI::warning( sprintf( '%s: failed to connect.', $name ) );
			} elseif ( $code >= 200 && $code < 300 ) {
				\WP_CLI::log( sprintf( '  %s: OK (HTTP %d)', $name, $code ) );
			} else {
				\WP_CLI::warning( sprintf( '%s: HTTP %d', $name, $code ) );
			}
		}

		\WP_CLI::success( 'Ping complete.' );
	}

	/**
	 * Show sitemap generation status.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp sitemap status
	 *
	 * @since 2.0.0
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Associative arguments (unused).
	 * @return void
	 */
	public function status( array $args, array $assoc_args ): void {
		$meta = get_option( 'ssg_last_generated', array() );

		if ( empty( $meta['time'] ) ) {
			\WP_CLI::warning( 'No sitemap has been generated yet.' );
			return;
		}

		$files = $meta['files'] ?? array();

		\WP_CLI::log( 'Sitemap Status' );
		\WP_CLI::log( str_repeat( '-', 40 ) );
		\WP_CLI::log( sprintf( 'Last Generated:  %s', wp_date( 'Y-m-d H:i:s', $meta['time'] ) ) );
		\WP_CLI::log( sprintf( 'Total URLs:      %d', $meta['url_count'] ?? 0 ) );
		\WP_CLI::log( sprintf( 'Sitemap Files:   %d', count( $files ) ) );
		\WP_CLI::log( sprintf( 'Sitemap URL:     %s', home_url( '/sitemap.xml' ) ) );

		$ping_meta = get_option( 'ssg_last_ping', array() );
		if ( ! empty( $ping_meta['time'] ) ) {
			\WP_CLI::log( sprintf( 'Last Ping:       %s', wp_date( 'Y-m-d H:i:s', $ping_meta['time'] ) ) );
		}

		$total_size = 0;
		foreach ( $files as $file ) {
			$path = ABSPATH . sanitize_file_name( $file );
			if ( file_exists( $path ) ) {
				$total_size += filesize( $path );
			}
		}
		\WP_CLI::log( sprintf( 'Total Size:      %s', size_format( $total_size ) ) );
	}

	/**
	 * List all generated sitemap files.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp sitemap list
	 *     $ wp sitemap list --format=json
	 *
	 * @since 2.0.0
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Associative arguments including optional 'format'.
	 * @return void
	 */
	public function list( array $args, array $assoc_args ): void {
		$meta = get_option( 'ssg_last_generated', array() );

		if ( empty( $meta['files'] ) ) {
			\WP_CLI::warning( 'No sitemap files found.' );
			return;
		}

		$rows = array();

		foreach ( $meta['files'] as $file ) {
			$path   = ABSPATH . sanitize_file_name( $file );
			$exists = file_exists( $path );

			$row = array(
				'file'   => $file,
				'url'    => home_url( '/' . $file ),
				'exists' => $exists ? 'Yes' : 'No',
				'size'   => $exists ? size_format( filesize( $path ) ) : '-',
				'urls'   => 0,
			);

			if ( $exists ) {
				// Use XMLReader for memory-efficient counting on large files.
				$row['urls'] = $this->count_sitemap_entries( $path );
			}

			$rows[] = $row;
		}

		$format = $assoc_args['format'] ?? 'table';

		\WP_CLI\Utils\format_items( $format, $rows, array( 'file', 'urls', 'size', 'exists', 'url' ) );
	}

	/**
	 * Count URL and sitemap entries in a sitemap file using XMLReader.
	 *
	 * @since 2.0.0
	 *
	 * @param string $filepath Absolute path to the sitemap file.
	 * @return int Number of entries found.
	 */
	private function count_sitemap_entries( string $filepath ): int {
		$count  = 0;
		$reader = new \XMLReader();

		if ( ! $reader->open( $filepath ) ) {
			return 0;
		}

		while ( $reader->read() ) {
			if ( \XMLReader::ELEMENT !== $reader->nodeType ) {
				continue;
			}
			if ( 'url' === $reader->localName || 'sitemap' === $reader->localName ) {
				++$count;
			}
		}

		$reader->close();

		return $count;
	}

	/**
	 * Validate generated XML sitemaps.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp sitemap validate
	 *
	 * @since 2.0.0
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Associative arguments (unused).
	 * @return void
	 */
	public function validate( array $args, array $assoc_args ): void {
		\WP_CLI::log( 'Validating sitemaps...' );

		$validator = new Sitemap_Validator();
		$results   = $validator->validate_all();

		if ( ! empty( $results['errors'] ) ) {
			\WP_CLI::log( '' );
			\WP_CLI::log( 'Errors:' );
			foreach ( $results['errors'] as $error ) {
				\WP_CLI::error( $error, false );
			}
		}

		if ( ! empty( $results['warnings'] ) ) {
			\WP_CLI::log( '' );
			\WP_CLI::log( 'Warnings:' );
			foreach ( $results['warnings'] as $warning ) {
				\WP_CLI::warning( $warning );
			}
		}

		\WP_CLI::log( '' );
		\WP_CLI::log( sprintf( 'Total URLs: %d (unique: %d)', $results['total_urls'] ?? 0, $results['unique_urls'] ?? 0 ) );
		\WP_CLI::log( sprintf( 'Files checked: %d', count( $results['files'] ?? array() ) ) );

		if ( $results['valid'] ) {
			\WP_CLI::success( 'All sitemaps are valid.' );
		} else {
			\WP_CLI::error( 'Validation failed. See errors above.' );
		}
	}

	/**
	 * Remove all generated sitemap files.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Skip confirmation prompt.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp sitemap clean
	 *     $ wp sitemap clean --yes
	 *
	 * @since 2.0.0
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Associative arguments including optional 'yes'.
	 * @return void
	 */
	public function clean( array $args, array $assoc_args ): void {
		$meta  = get_option( 'ssg_last_generated', array() );
		$files = $meta['files'] ?? array();

		$extra_files = array( 'sitemap-news.xml', 'sitemap-images.xml', 'sitemap-video.xml', 'sitemap-style.xsl' );
		foreach ( $extra_files as $extra ) {
			if ( ! in_array( $extra, $files, true ) && file_exists( ABSPATH . $extra ) ) {
				$files[] = $extra;
			}
		}

		if ( empty( $files ) ) {
			\WP_CLI::log( 'No sitemap files to remove.' );
			return;
		}

		\WP_CLI::log( sprintf( 'This will remove %d sitemap file(s).', count( $files ) ) );
		\WP_CLI::confirm( 'Are you sure?', $assoc_args );

		$removed = 0;
		foreach ( $files as $file ) {
			$path = ABSPATH . sanitize_file_name( $file );
			if ( file_exists( $path ) ) {
				wp_delete_file( $path );
				++$removed;
				\WP_CLI::log( sprintf( '  Removed: %s', $file ) );
			}
		}

		delete_option( 'ssg_last_generated' );
		delete_option( 'ssg_validation_results' );

		\WP_CLI::success( sprintf( 'Removed %d file(s).', $removed ) );
	}
}

\WP_CLI::add_command( 'sitemap', SSG_CLI::class );
