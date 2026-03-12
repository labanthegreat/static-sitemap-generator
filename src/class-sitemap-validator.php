<?php
/**
 * Sitemap XML Validator.
 *
 * @package Jestart\SitemapGenerator
 */

namespace Jestart\SitemapGenerator;

defined( 'ABSPATH' ) || exit;

/**
 * Validates generated sitemap XML files for correctness and compliance.
 *
 * Performs XML well-formedness checks, XSD schema validation against the
 * sitemaps.org schema, URL count and file size limit enforcement, W3C
 * date format validation, and cross-sitemap duplicate URL detection.
 *
 * @since 2.0.0
 */
class Sitemap_Validator {

	/**
	 * Maximum URLs per sitemap file (sitemaps.org limit).
	 *
	 * @since 2.0.0
	 * @var int
	 */
	private const MAX_URLS = 50000;

	/**
	 * Maximum file size in bytes (50 MB uncompressed).
	 *
	 * @since 2.0.0
	 * @var int
	 */
	private const MAX_FILE_SIZE = 52428800;

	/**
	 * Warning threshold for URL count (90% of max).
	 *
	 * @since 2.0.0
	 * @var int
	 */
	private const URL_WARNING_THRESHOLD = 45000;

	/**
	 * Warning threshold for file size (90% of max, ~45 MB).
	 *
	 * @since 2.0.0
	 * @var int
	 */
	private const SIZE_WARNING_THRESHOLD = 47185920;

	/**
	 * Output directory where sitemap files are stored.
	 *
	 * @since 2.0.0
	 * @var string
	 */
	private string $output_dir;

	/**
	 * W3C datetime validation pattern (combined).
	 *
	 * @since 2.0.0
	 * @var string
	 */
	private const W3C_DATE_PATTERN = '/^(?:'
		. '\d{4}'                                                  // YYYY
		. '|\d{4}-\d{2}'                                           // YYYY-MM
		. '|\d{4}-\d{2}-\d{2}'                                    // YYYY-MM-DD
		. '|\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})'  // Full datetime
		. ')$/';

	/**
	 * Initialize the validator with the output directory.
	 *
	 * @since 2.0.0
	 */
	public function __construct() {
		$this->output_dir = ABSPATH;
	}

	/**
	 * Validate all generated sitemap files.
	 *
	 * @since 2.0.0
	 *
	 * @return array {
	 *     Validation results.
	 *
	 *     @type bool     $valid       Whether all sitemaps passed validation.
	 *     @type string[] $errors      Array of error messages.
	 *     @type string[] $warnings    Array of warning messages.
	 *     @type array    $files       Per-file validation results keyed by filename.
	 *     @type int      $total_urls  Total number of URLs across all sitemaps.
	 *     @type int      $unique_urls Number of unique URLs.
	 * }
	 */
	public function validate_all(): array {
		$meta = get_option( 'ssg_last_generated', array() );

		if ( empty( $meta['files'] ) ) {
			return array(
				'valid'    => false,
				'errors'   => array( __( 'No sitemap files found. Generate sitemaps first.', 'static-sitemap-generator' ) ),
				'warnings' => array(),
				'files'    => array(),
			);
		}

		$all_errors   = array();
		$all_warnings = array();
		$file_results = array();
		$all_urls     = array();

		foreach ( $meta['files'] as $filename ) {
			$result = $this->validate_file( $filename );

			$file_results[ $filename ] = $result;

			foreach ( $result['errors'] as $error ) {
				$all_errors[] = "[{$filename}] {$error}";
			}

			foreach ( $result['warnings'] as $warning ) {
				$all_warnings[] = "[{$filename}] {$warning}";
			}

			if ( ! empty( $result['urls'] ) ) {
				array_push( $all_urls, ...$result['urls'] );
			}
		}

		// Check for duplicate URLs across all sitemaps.
		$url_counts = array_count_values( $all_urls );
		foreach ( $url_counts as $url => $count ) {
			if ( $count > 1 ) {
				$all_warnings[] = sprintf(
					/* translators: 1: URL, 2: number of occurrences */
					__( 'Duplicate URL found %1$d times: %2$s', 'static-sitemap-generator' ),
					$count,
					esc_url( $url )
				);
			}
		}

		$results = array(
			'valid'       => empty( $all_errors ),
			'errors'      => $all_errors,
			'warnings'    => $all_warnings,
			'files'       => $file_results,
			'total_urls'  => count( $all_urls ),
			'unique_urls' => count( array_unique( $all_urls ) ),
		);

		update_option( 'ssg_validation_results', array(
			'time'    => time(),
			'results' => $results,
		), false );

		return $results;
	}

	/**
	 * Validate a single sitemap file.
	 *
	 * @since 2.0.0
	 *
	 * @param string $filename Sitemap filename relative to the output directory.
	 * @return array {
	 *     Validation result for this file.
	 *
	 *     @type bool     $valid     Whether the file passed validation.
	 *     @type string[] $errors    Array of error messages.
	 *     @type string[] $warnings  Array of warning messages.
	 *     @type string[] $urls      Array of URLs found in the file.
	 *     @type int      $url_count Number of URLs in the file.
	 *     @type int      $file_size File size in bytes.
	 * }
	 */
	public function validate_file( string $filename ): array {
		$filepath = $this->output_dir . sanitize_file_name( $filename );
		$errors   = array();
		$warnings = array();
		$urls     = array();

		if ( ! file_exists( $filepath ) ) {
			return array(
				'valid'    => false,
				'errors'   => array( __( 'File does not exist.', 'static-sitemap-generator' ) ),
				'warnings' => array(),
				'urls'     => array(),
			);
		}

		$file_size = filesize( $filepath );

		if ( $file_size > self::MAX_FILE_SIZE ) {
			$errors[] = sprintf(
				/* translators: 1: file size */
				__( 'File size (%1$s) exceeds the 50 MB limit.', 'static-sitemap-generator' ),
				size_format( $file_size )
			);
		} elseif ( $file_size > self::SIZE_WARNING_THRESHOLD ) {
			$warnings[] = sprintf(
				/* translators: 1: file size */
				__( 'File size (%1$s) is approaching the 50 MB limit.', 'static-sitemap-generator' ),
				size_format( $file_size )
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$xml_content = file_get_contents( $filepath );

		if ( empty( $xml_content ) ) {
			return array(
				'valid'    => false,
				'errors'   => array( __( 'File is empty.', 'static-sitemap-generator' ) ),
				'warnings' => $warnings,
				'urls'     => array(),
			);
		}

		libxml_use_internal_errors( true );
		$doc    = new \DOMDocument();
		$loaded = $doc->loadXML( $xml_content );

		if ( ! $loaded ) {
			$xml_errors = libxml_get_errors();
			foreach ( $xml_errors as $xml_error ) {
				$errors[] = sprintf(
					/* translators: 1: line number, 2: error message */
					__( 'XML error on line %1$d: %2$s', 'static-sitemap-generator' ),
					$xml_error->line,
					trim( $xml_error->message )
				);
			}
			libxml_clear_errors();

			return array(
				'valid'    => false,
				'errors'   => $errors,
				'warnings' => $warnings,
				'urls'     => array(),
			);
		}

		libxml_clear_errors();

		$schema_errors = $this->validate_against_xsd( $doc );
		if ( ! empty( $schema_errors ) ) {
			$errors = array_merge( $errors, $schema_errors );
		}

		$root_tag = $doc->documentElement->localName;
		$urls     = $this->extract_urls( $doc, $root_tag );

		$url_count = count( $urls );
		if ( $url_count > self::MAX_URLS ) {
			$errors[] = sprintf(
				/* translators: 1: URL count, 2: max URLs */
				__( 'URL count (%1$d) exceeds the %2$d limit per sitemap.', 'static-sitemap-generator' ),
				$url_count,
				self::MAX_URLS
			);
		} elseif ( $url_count > self::URL_WARNING_THRESHOLD ) {
			$warnings[] = sprintf(
				/* translators: 1: URL count */
				__( 'URL count (%1$d) is approaching the 50,000 limit.', 'static-sitemap-generator' ),
				$url_count
			);
		}

		$date_issues = $this->validate_dates( $doc );
		if ( ! empty( $date_issues ) ) {
			$warnings = array_merge( $warnings, $date_issues );
		}

		return array(
			'valid'     => empty( $errors ),
			'errors'    => $errors,
			'warnings'  => $warnings,
			'urls'      => $urls,
			'url_count' => $url_count,
			'file_size' => $file_size,
		);
	}

	/**
	 * Validate a DOMDocument against the sitemaps.org XSD schema.
	 *
	 * @since 2.0.0
	 *
	 * @param \DOMDocument $doc The XML document to validate.
	 * @return string[] Array of schema validation error messages.
	 */
	private function validate_against_xsd( \DOMDocument $doc ): array {
		$errors   = array();
		$root_tag = $doc->documentElement->localName;

		$xsd_url = 'sitemapindex' === $root_tag
			? 'http://www.sitemaps.org/schemas/sitemap/0.9/siteindex.xsd'
			: 'http://www.sitemaps.org/schemas/sitemap/0.9/sitemap.xsd';

		libxml_use_internal_errors( true );

		// Attempt schema validation; may fail if schema can't be fetched.
		$valid = @$doc->schemaValidate( $xsd_url );

		if ( ! $valid ) {
			$xml_errors = libxml_get_errors();
			foreach ( $xml_errors as $xml_error ) {
				if ( str_contains( $xml_error->message, 'failed to load' ) ) {
					continue;
				}
				$errors[] = sprintf(
					/* translators: 1: error message */
					__( 'Schema validation: %1$s', 'static-sitemap-generator' ),
					trim( $xml_error->message )
				);
			}
		}

		libxml_clear_errors();

		return $errors;
	}

	/**
	 * Extract URLs from a sitemap document using XPath.
	 *
	 * @since 2.0.0
	 *
	 * @param \DOMDocument $doc      The XML document.
	 * @param string       $root_tag Root element name ('urlset' or 'sitemapindex').
	 * @return string[] Array of URL strings.
	 */
	private function extract_urls( \DOMDocument $doc, string $root_tag ): array {
		$urls  = array();
		$xpath = new \DOMXPath( $doc );
		$xpath->registerNamespace( 's', 'http://www.sitemaps.org/schemas/sitemap/0.9' );

		$query = 'sitemapindex' === $root_tag
			? '//s:sitemapindex/s:sitemap/s:loc'
			: '//s:urlset/s:url/s:loc';

		$nodes = $xpath->query( $query );

		if ( $nodes ) {
			foreach ( $nodes as $node ) {
				$urls[] = trim( $node->nodeValue );
			}
		}

		return $urls;
	}

	/**
	 * Validate date formats in lastmod elements of the document.
	 *
	 * @since 2.0.0
	 *
	 * @param \DOMDocument $doc The XML document to check.
	 * @return string[] Array of warning messages for invalid date formats.
	 */
	private function validate_dates( \DOMDocument $doc ): array {
		$warnings = array();
		$xpath    = new \DOMXPath( $doc );
		$xpath->registerNamespace( 's', 'http://www.sitemaps.org/schemas/sitemap/0.9' );

		$lastmod_nodes = $xpath->query( '//s:lastmod' );

		if ( $lastmod_nodes ) {
			foreach ( $lastmod_nodes as $node ) {
				$date = trim( $node->nodeValue );

				if ( ! preg_match( self::W3C_DATE_PATTERN, $date ) ) {
					$warnings[] = sprintf(
						/* translators: 1: the invalid date string */
						__( 'Invalid date format: %1$s (expected W3C Datetime).', 'static-sitemap-generator' ),
						esc_html( $date )
					);
				}
			}
		}

		return $warnings;
	}
}
