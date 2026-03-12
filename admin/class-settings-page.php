<?php
/**
 * Admin settings page.
 *
 * @package Jestart\SitemapGenerator\Admin
 */

namespace Jestart\SitemapGenerator\Admin;

use Jestart\SitemapGenerator\Sitemap_Generator;
use Jestart\SitemapGenerator\Sitemap_Ping;

defined( 'ABSPATH' ) || exit;

/**
 * Admin settings page for the Static Sitemap Generator plugin.
 *
 * Registers the Settings > Sitemap admin page with a multi-tab interface
 * (General, News, Images, Videos, Advanced, Status), per-post sitemap
 * exclusion meta box, and post search autocomplete.
 *
 * @since 1.0.0
 */
class Settings_Page {

	/**
	 * Option group name for the Settings API.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private const OPTION_GROUP = 'ssg_options_group';

	/**
	 * Option name in the wp_options database table.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private const OPTION_NAME = 'ssg_options';

	/**
	 * Register all admin hooks for the settings page.
	 *
	 * Attaches menu page registration, settings API, asset enqueueing,
	 * and meta box hooks. AJAX handlers are registered via Ajax_Handler.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		// Per-post meta box.
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post', array( $this, 'save_meta_box' ) );
	}

	/**
	 * Add the settings page under the WordPress Settings menu.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function add_menu_page(): void {
		add_options_page(
			__( 'Static Sitemap Generator', 'static-sitemap-generator' ),
			__( 'Sitemap', 'static-sitemap-generator' ),
			'manage_options',
			'static-sitemap-generator',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue admin CSS and JavaScript assets on the settings page only.
	 *
	 * Localizes the admin script with AJAX URL, nonce, and i18n strings.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( 'settings_page_static-sitemap-generator' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'ssg-admin',
			SSG_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			SSG_VERSION
		);

		wp_enqueue_script(
			'ssg-admin',
			SSG_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			SSG_VERSION,
			true
		);

		wp_localize_script( 'ssg-admin', 'ssgAdmin', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'ssg_generate_now' ),
			'i18n'    => array(
				'generating'           => __( 'Generating...', 'static-sitemap-generator' ),
				'validating'           => __( 'Validating...', 'static-sitemap-generator' ),
				'success'              => __( 'Sitemap generated successfully!', 'static-sitemap-generator' ),
				'error'                => __( 'An error occurred. Please try again.', 'static-sitemap-generator' ),
				'generate'             => __( 'Generate Now', 'static-sitemap-generator' ),
				'validate'             => __( 'Validate Sitemaps', 'static-sitemap-generator' ),
				'valid'                => __( 'All sitemaps are valid!', 'static-sitemap-generator' ),
				'invalid'              => __( 'Validation issues found. See details below.', 'static-sitemap-generator' ),
				'searching'            => __( 'Searching...', 'static-sitemap-generator' ),
				'noResults'            => __( 'No results found.', 'static-sitemap-generator' ),
				'healthy'              => __( 'Healthy', 'static-sitemap-generator' ),
				'copied'               => __( 'Copied!', 'static-sitemap-generator' ),
				'urlCopied'            => __( 'Sitemap URL copied to clipboard.', 'static-sitemap-generator' ),
				'copyUrl'              => __( 'Copy URL', 'static-sitemap-generator' ),
				'validationResults'    => __( 'Validation Results', 'static-sitemap-generator' ),
				'allPassed'            => __( 'All sitemaps passed validation.', 'static-sitemap-generator' ),
				'issuesFound'          => __( 'Issues found during validation.', 'static-sitemap-generator' ),
				/* translators: %1$s: total URL count, %2$s: unique URL count */
				'totalUrls'            => __( '%1$s total URLs (%2$s unique)', 'static-sitemap-generator' ),
				'xmlSchemaValid'       => __( 'XML schema validation passed', 'static-sitemap-generator' ),
				'urlsAccessible'       => __( 'All URLs are valid and accessible', 'static-sitemap-generator' ),
				'noDuplicates'         => __( 'No duplicate URLs detected', 'static-sitemap-generator' ),
				'fileSizeOk'           => __( 'File size within limits', 'static-sitemap-generator' ),
				/* translators: %s: number of errors */
				'errorsCount'          => __( 'Errors (%s)', 'static-sitemap-generator' ),
				/* translators: %s: number of warnings */
				'warningsCount'        => __( 'Warnings (%s)', 'static-sitemap-generator' ),
				/* translators: %s: file name */
				'previewTitle'         => __( 'Preview: %s', 'static-sitemap-generator' ),
				'loading'              => __( 'Loading...', 'static-sitemap-generator' ),
				'errorLoadingFile'     => __( 'Error loading file.', 'static-sitemap-generator' ),
				/* translators: %s: number of sources */
				'sourcesCount'         => __( '%s sources', 'static-sitemap-generator' ),
				'lastGenerated'        => __( 'Last Generated', 'static-sitemap-generator' ),
				'totalUrlsLabel'       => __( 'Total URLs', 'static-sitemap-generator' ),
				'sitemapFiles'         => __( 'Sitemap Files', 'static-sitemap-generator' ),
			),
		) );
	}

	/**
	 * Register the plugin settings with the WordPress Settings API.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_options' ),
				'default'           => ( new Sitemap_Generator() )->get_defaults(),
			)
		);
	}

	/**
	 * Sanitize the options array before saving to the database.
	 *
	 * Validates and sanitizes all option fields including post types, taxonomies,
	 * priorities, change frequencies, and feature toggles. Also reschedules the
	 * cron event if the auto-regeneration setting has changed.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Raw input from the settings form.
	 * @return array Sanitized options array safe for storage.
	 */
	public function sanitize_options( array $input ): array {
		$defaults  = ( new Sitemap_Generator() )->get_defaults();
		$sanitized = array();

		// Post types.
		$sanitized['post_types'] = array();
		if ( ! empty( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			$sanitized['post_types'] = array_map( 'sanitize_key', $input['post_types'] );
		}

		// Taxonomies.
		$sanitized['taxonomies'] = array();
		if ( ! empty( $input['taxonomies'] ) && is_array( $input['taxonomies'] ) ) {
			$sanitized['taxonomies'] = array_map( 'sanitize_key', $input['taxonomies'] );
		}

		// Authors.
		$sanitized['include_authors'] = ! empty( $input['include_authors'] );

		// Excluded posts.
		$sanitized['excluded_posts'] = '';
		if ( ! empty( $input['excluded_posts'] ) ) {
			$ids = array_filter( array_map( 'absint', explode( ',', $input['excluded_posts'] ) ) );
			$sanitized['excluded_posts'] = implode( ',', $ids );
		}

		// Priority.
		$sanitized['priority'] = $defaults['priority'];
		if ( ! empty( $input['priority'] ) && is_array( $input['priority'] ) ) {
			foreach ( $input['priority'] as $key => $value ) {
				$val = (float) $value;
				$sanitized['priority'][ sanitize_key( $key ) ] = (string) max( 0.0, min( 1.0, $val ) );
			}
		}

		// Change frequency.
		$valid_freqs = array( 'always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never' );
		$sanitized['changefreq'] = $defaults['changefreq'];
		if ( ! empty( $input['changefreq'] ) && is_array( $input['changefreq'] ) ) {
			foreach ( $input['changefreq'] as $key => $value ) {
				if ( in_array( $value, $valid_freqs, true ) ) {
					$sanitized['changefreq'][ sanitize_key( $key ) ] = $value;
				}
			}
		}

		// Auto-regenerate.
		$valid_schedules = array( 'none', 'hourly', 'daily', 'weekly' );
		$sanitized['auto_regenerate'] = 'daily';
		if ( ! empty( $input['auto_regenerate'] ) && in_array( $input['auto_regenerate'], $valid_schedules, true ) ) {
			$sanitized['auto_regenerate'] = $input['auto_regenerate'];
		}

		// Ping engines.
		$sanitized['ping_engines'] = ! empty( $input['ping_engines'] );

		// XSL stylesheet.
		$sanitized['enable_xsl'] = ! empty( $input['enable_xsl'] );

		// Hreflang.
		$sanitized['enable_hreflang'] = ! empty( $input['enable_hreflang'] );

		// Custom URLs.
		$sanitized['custom_urls'] = '';
		if ( ! empty( $input['custom_urls'] ) ) {
			$sanitized['custom_urls'] = sanitize_textarea_field( $input['custom_urls'] );
		}

		// News sitemap settings.
		$sanitized['news_enabled']          = ! empty( $input['news_enabled'] );
		$sanitized['news_publication_name'] = sanitize_text_field( $input['news_publication_name'] ?? '' );
		$sanitized['news_language']         = sanitize_text_field( $input['news_language'] ?? '' );
		$sanitized['news_categories']       = sanitize_text_field( $input['news_categories'] ?? '' );
		$sanitized['news_tags']             = sanitize_text_field( $input['news_tags'] ?? '' );

		// Image sitemap.
		$sanitized['images_enabled'] = ! empty( $input['images_enabled'] );

		// Video sitemap.
		$sanitized['video_enabled'] = ! empty( $input['video_enabled'] );

		// Reschedule cron if auto-regenerate changed.
		$ping = new Sitemap_Ping();
		$ping->schedule_regeneration( $sanitized['auto_regenerate'] );

		return $sanitized;
	}

	/**
	 * Render the settings page with multi-tab interface.
	 *
	 * Outputs the full settings page HTML including tab navigation and
	 * the active tab's content. Requires 'manage_options' capability.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$meta        = get_option( 'ssg_last_generated', array() );
		$options     = get_option( self::OPTION_NAME, array() );
		$defaults    = ( new Sitemap_Generator() )->get_defaults();
		$options     = wp_parse_args( $options, $defaults );
		$sitemap_url = home_url( '/sitemap.xml' );
		$active_tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'general';
		$ping_meta   = get_option( 'ssg_last_ping', array() );

		$tabs = array(
			'general'  => __( 'General', 'static-sitemap-generator' ),
			'news'     => __( 'News', 'static-sitemap-generator' ),
			'images'   => __( 'Images', 'static-sitemap-generator' ),
			'videos'   => __( 'Videos', 'static-sitemap-generator' ),
			'advanced' => __( 'Advanced', 'static-sitemap-generator' ),
			'status'   => __( 'Status', 'static-sitemap-generator' ),
		);

		// Determine health status.
		$url_count  = $meta['url_count'] ?? 0;
		$file_count = count( $meta['files'] ?? array() );
		$has_meta   = ! empty( $meta['time'] );

		if ( ! $has_meta ) {
			$health_class = 'ssg-health-none';
			$health_label = __( 'Not Generated', 'static-sitemap-generator' );
		} elseif ( $url_count > 0 ) {
			$age = time() - ( $meta['time'] ?? 0 );
			if ( $age < 86400 * 7 ) {
				$health_class = 'ssg-health-good';
				$health_label = __( 'Healthy', 'static-sitemap-generator' );
			} else {
				$health_class = 'ssg-health-warning';
				$health_label = __( 'Stale', 'static-sitemap-generator' );
			}
		} else {
			$health_class = 'ssg-health-bad';
			$health_label = __( 'Empty', 'static-sitemap-generator' );
		}

		?>
		<div class="wrap ssg-settings-wrap">

			<!-- Stats Dashboard -->
			<div class="ssg-stats-dashboard">
				<div class="ssg-stat-card ssg-stat-card--urls">
					<div class="ssg-stat-icon">
						<span class="dashicons dashicons-admin-links"></span>
					</div>
					<div class="ssg-stat-info">
						<span class="ssg-stat-value" data-stat="urls" data-animate="<?php echo esc_attr( $url_count ); ?>"><?php echo esc_html( number_format_i18n( $url_count ) ); ?></span>
						<span class="ssg-stat-label"><?php esc_html_e( 'Total URLs', 'static-sitemap-generator' ); ?></span>
					</div>
				</div>
				<div class="ssg-stat-card ssg-stat-card--files">
					<div class="ssg-stat-icon">
						<span class="dashicons dashicons-media-code"></span>
					</div>
					<div class="ssg-stat-info">
						<span class="ssg-stat-value" data-stat="files" data-animate="<?php echo esc_attr( $file_count ); ?>"><?php echo esc_html( $file_count ); ?></span>
						<span class="ssg-stat-label"><?php esc_html_e( 'Files Generated', 'static-sitemap-generator' ); ?></span>
					</div>
				</div>
				<div class="ssg-stat-card ssg-stat-card--generated">
					<div class="ssg-stat-icon">
						<span class="dashicons dashicons-clock"></span>
					</div>
					<div class="ssg-stat-info">
						<span class="ssg-stat-value ssg-stat-value-sm" data-stat="generated">
							<?php
							if ( $has_meta ) {
								echo esc_html( human_time_diff( $meta['time'], time() ) . ' ' . __( 'ago', 'static-sitemap-generator' ) );
							} else {
								esc_html_e( 'Never', 'static-sitemap-generator' );
							}
							?>
						</span>
						<span class="ssg-stat-label"><?php esc_html_e( 'Last Generated', 'static-sitemap-generator' ); ?></span>
					</div>
				</div>
				<div class="ssg-stat-card ssg-stat-card--health">
					<div class="ssg-stat-icon">
						<span class="dashicons dashicons-heart"></span>
					</div>
					<div class="ssg-stat-info">
						<span class="ssg-health-indicator <?php echo esc_attr( $health_class ); ?>">
							<span class="ssg-health-dot"></span>
							<span class="ssg-health-label"><?php echo esc_html( $health_label ); ?></span>
						</span>
						<span class="ssg-stat-label"><?php esc_html_e( 'Health Status', 'static-sitemap-generator' ); ?></span>
					</div>
				</div>
			</div>

			<!-- Quick Actions Bar -->
			<div class="ssg-quick-actions">
				<span class="ssg-quick-actions-label"><?php esc_html_e( 'Quick Actions', 'static-sitemap-generator' ); ?></span>
				<button type="button" id="ssg-quick-generate" class="ssg-quick-btn ssg-quick-btn--primary">
					<span class="dashicons dashicons-update"></span>
					<?php esc_html_e( 'Generate Now', 'static-sitemap-generator' ); ?>
					<span class="ssg-kbd"><?php echo ( stripos( PHP_OS, 'darwin' ) !== false || ( isset( $_SERVER['HTTP_USER_AGENT'] ) && stripos( $_SERVER['HTTP_USER_AGENT'], 'Mac' ) !== false ) ) ? '&#8984;G' : 'Ctrl+G'; ?></span>
				</button>
				<button type="button" id="ssg-quick-validate" class="ssg-quick-btn">
					<span class="dashicons dashicons-yes-alt"></span>
					<?php esc_html_e( 'Validate', 'static-sitemap-generator' ); ?>
				</button>
				<?php if ( $has_meta ) : ?>
					<a href="<?php echo esc_url( $sitemap_url ); ?>" target="_blank" rel="noopener" class="ssg-quick-btn">
						<span class="dashicons dashicons-visibility"></span>
						<?php esc_html_e( 'View Sitemap', 'static-sitemap-generator' ); ?>
					</a>
				<?php endif; ?>
				<?php if ( ! empty( $options['ping_engines'] ) ) : ?>
					<button type="button" id="ssg-quick-ping" class="ssg-quick-btn">
						<span class="dashicons dashicons-megaphone"></span>
						<?php esc_html_e( 'Ping Search Engines', 'static-sitemap-generator' ); ?>
					</button>
				<?php endif; ?>
				<span class="ssg-quick-separator"></span>
				<?php if ( $has_meta ) : ?>
					<button type="button" id="ssg-copy-url" class="ssg-quick-btn ssg-quick-btn--copy" data-url="<?php echo esc_attr( $sitemap_url ); ?>">
						<span class="dashicons dashicons-clipboard"></span>
						<span class="ssg-copy-text"><?php esc_html_e( 'Copy URL', 'static-sitemap-generator' ); ?></span>
					</button>
				<?php endif; ?>
				<?php if ( ! empty( $ping_meta['time'] ) ) : ?>
					<span class="ssg-last-ping-info">
						<span class="dashicons dashicons-yes-alt"></span>
						<?php
						printf(
							/* translators: %s: human-readable time difference */
							esc_html__( 'Last pinged %s ago', 'static-sitemap-generator' ),
							esc_html( human_time_diff( $ping_meta['time'], time() ) )
						);
						?>
					</span>
				<?php endif; ?>
			</div>

			<nav class="nav-tab-wrapper ssg-nav-tabs">
				<?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'tab', $tab_key, admin_url( 'options-general.php?page=static-sitemap-generator' ) ) ); ?>"
					   class="nav-tab <?php echo $active_tab === $tab_key ? 'nav-tab-active' : ''; ?>"
					   data-tab="<?php echo esc_attr( $tab_key ); ?>">
						<?php echo esc_html( $tab_label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php if ( 'status' === $active_tab ) : ?>
				<?php $this->render_status_tab( $meta, $sitemap_url, $options ); ?>
			<?php else : ?>
				<form method="post" action="options.php">
					<?php settings_fields( self::OPTION_GROUP ); ?>

					<div class="ssg-tab-content<?php echo 'general' === $active_tab ? ' ssg-tab-active' : ''; ?>" id="ssg-tab-general">
						<?php $this->render_general_tab( $options ); ?>
					</div>

					<div class="ssg-tab-content<?php echo 'news' === $active_tab ? ' ssg-tab-active' : ''; ?>" id="ssg-tab-news">
						<?php $this->render_news_tab( $options ); ?>
					</div>

					<div class="ssg-tab-content<?php echo 'images' === $active_tab ? ' ssg-tab-active' : ''; ?>" id="ssg-tab-images">
						<?php $this->render_images_tab( $options ); ?>
					</div>

					<div class="ssg-tab-content<?php echo 'videos' === $active_tab ? ' ssg-tab-active' : ''; ?>" id="ssg-tab-videos">
						<?php $this->render_videos_tab( $options ); ?>
					</div>

					<div class="ssg-tab-content<?php echo 'advanced' === $active_tab ? ' ssg-tab-active' : ''; ?>" id="ssg-tab-advanced">
						<?php $this->render_advanced_tab( $options ); ?>
					</div>

					<?php submit_button( __( 'Save Settings', 'static-sitemap-generator' ) ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render the General tab content.
	 *
	 * Outputs form fields for post types, taxonomies, author archives,
	 * excluded posts, priority/changefreq settings, and automation options.
	 *
	 * @since 1.0.0
	 *
	 * @param array $options Current plugin options.
	 * @return void
	 */
	private function render_general_tab( array $options ): void {
		$defaults = ( new Sitemap_Generator() )->get_defaults();
		?>

		<div class="ssg-card ssg-card-tab">
			<div class="ssg-card-header">
				<span class="dashicons dashicons-admin-page"></span>
				<h3><?php esc_html_e( 'Content Types', 'static-sitemap-generator' ); ?></h3>
				<span class="ssg-card-description">
					<?php esc_html_e( 'Choose which content to include', 'static-sitemap-generator' ); ?>
					<span id="ssg-url-count-badge" class="ssg-url-count-badge">
						<?php
						$source_count = count( $options['post_types'] ?? array() ) + count( $options['taxonomies'] ?? array() ) + ( ( $options['include_authors'] ?? true ) ? 1 : 0 );
						printf(
							/* translators: %d: number of content sources */
							esc_html__( '%d sources', 'static-sitemap-generator' ),
							$source_count
						);
						?>
					</span>
				</span>
			</div>
			<div class="ssg-card-body">
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Post Types', 'static-sitemap-generator' ); ?></th>
						<td>
							<?php
							$selected   = $options['post_types'] ?? array( 'post', 'page' );
							$post_types = get_post_types( array( 'public' => true ), 'objects' );
							foreach ( $post_types as $pt ) {
								if ( 'attachment' === $pt->name ) {
									continue;
								}
								$checked = in_array( $pt->name, $selected, true ) ? 'checked' : '';
								printf(
									'<label class="ssg-checkbox-label"><input type="checkbox" name="%s[post_types][]" value="%s" %s /> %s</label>',
									esc_attr( self::OPTION_NAME ),
									esc_attr( $pt->name ),
									esc_attr( $checked ),
									esc_html( $pt->labels->name )
								);
							}
							?>
							<p class="ssg-help-text"><?php esc_html_e( 'Select which post types will have their published entries included in the sitemap.', 'static-sitemap-generator' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Taxonomies', 'static-sitemap-generator' ); ?></th>
						<td>
							<?php
							$selected   = $options['taxonomies'] ?? array( 'category', 'post_tag' );
							$taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
							foreach ( $taxonomies as $tax ) {
								$checked = in_array( $tax->name, $selected, true ) ? 'checked' : '';
								printf(
									'<label class="ssg-checkbox-label"><input type="checkbox" name="%s[taxonomies][]" value="%s" %s /> %s</label>',
									esc_attr( self::OPTION_NAME ),
									esc_attr( $tax->name ),
									esc_attr( $checked ),
									esc_html( $tax->labels->name )
								);
							}
							?>
							<p class="ssg-help-text"><?php esc_html_e( 'Taxonomy archive pages (e.g. category and tag pages) to include in the sitemap.', 'static-sitemap-generator' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Author Archives', 'static-sitemap-generator' ); ?></th>
						<td>
							<?php
							$checked = ( $options['include_authors'] ?? true ) ? 'checked' : '';
							printf(
								'<label><input type="checkbox" name="%s[include_authors]" value="1" %s /> %s</label>',
								esc_attr( self::OPTION_NAME ),
								esc_attr( $checked ),
								esc_html__( 'Include author archive pages', 'static-sitemap-generator' )
							);
							?>
							<p class="ssg-help-text"><?php esc_html_e( 'Add author archive URLs for all users who have published posts.', 'static-sitemap-generator' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Exclude Posts/Pages', 'static-sitemap-generator' ); ?></th>
						<td>
							<div class="ssg-exclude-field">
								<input type="text" id="ssg-exclude-search" class="regular-text" placeholder="<?php esc_attr_e( 'Search posts to exclude...', 'static-sitemap-generator' ); ?>" autocomplete="off" />
								<div id="ssg-exclude-results" class="ssg-autocomplete-results"></div>
								<input type="hidden" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[excluded_posts]" id="ssg-excluded-posts" value="<?php echo esc_attr( $options['excluded_posts'] ?? '' ); ?>" />
								<div id="ssg-excluded-tags" class="ssg-tag-list">
									<?php
									$excluded_ids = array_filter( array_map( 'absint', explode( ',', $options['excluded_posts'] ?? '' ) ) );
									foreach ( $excluded_ids as $eid ) {
										$title = get_the_title( $eid );
										if ( $title ) {
											printf(
												'<span class="ssg-tag" data-id="%d">%s <button type="button" class="ssg-tag-remove">&times;</button></span>',
												$eid,
												esc_html( $title . ' (#' . $eid . ')' )
											);
										}
									}
									?>
								</div>
								<p class="ssg-help-text"><?php esc_html_e( 'Search and select posts/pages to exclude. You can also exclude individual posts from the post editor sidebar.', 'static-sitemap-generator' ); ?></p>
							</div>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<div class="ssg-card">
			<div class="ssg-card-header">
				<span class="dashicons dashicons-sort"></span>
				<h3><?php esc_html_e( 'Priority & Change Frequency', 'static-sitemap-generator' ); ?></h3>
				<span class="ssg-card-description"><?php esc_html_e( 'Hint to search engines how often content changes', 'static-sitemap-generator' ); ?></span>
			</div>
			<div class="ssg-card-body">
				<p class="ssg-help-text ssg-help-text-first"><?php esc_html_e( 'Priority ranges from 0.0 (lowest) to 1.0 (highest). Change frequency tells crawlers how often to expect updates.', 'static-sitemap-generator' ); ?></p>
				<?php $this->render_priority_table( $options, $defaults ); ?>
			</div>
		</div>

		<div class="ssg-card">
			<div class="ssg-card-header">
				<span class="dashicons dashicons-update"></span>
				<h3><?php esc_html_e( 'Automation', 'static-sitemap-generator' ); ?></h3>
				<span class="ssg-card-description"><?php esc_html_e( 'Keep your sitemap up to date automatically', 'static-sitemap-generator' ); ?></span>
			</div>
			<div class="ssg-card-body">
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Auto-Regeneration', 'static-sitemap-generator' ); ?></th>
						<td>
							<?php
							$current   = $options['auto_regenerate'] ?? 'daily';
							$schedules = array(
								'none'   => __( 'Disabled', 'static-sitemap-generator' ),
								'hourly' => __( 'Hourly', 'static-sitemap-generator' ),
								'daily'  => __( 'Daily', 'static-sitemap-generator' ),
								'weekly' => __( 'Weekly', 'static-sitemap-generator' ),
							);
							echo '<select name="' . esc_attr( self::OPTION_NAME ) . '[auto_regenerate]">';
							foreach ( $schedules as $value => $label ) {
								echo '<option value="' . esc_attr( $value ) . '" ' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
							}
							echo '</select>';
							?>
							<p class="ssg-help-text"><?php esc_html_e( 'Sitemap will also regenerate automatically when content is published or updated.', 'static-sitemap-generator' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Ping Search Engines', 'static-sitemap-generator' ); ?></th>
						<td>
							<?php
							$checked = ( $options['ping_engines'] ?? true ) ? 'checked' : '';
							printf(
								'<label><input type="checkbox" name="%s[ping_engines]" value="1" %s /> %s</label>',
								esc_attr( self::OPTION_NAME ),
								esc_attr( $checked ),
								esc_html__( 'Notify Google and Bing when the sitemap is regenerated', 'static-sitemap-generator' )
							);
							?>
							<p class="ssg-help-text"><?php esc_html_e( 'Sends a ping to Google and Bing so they discover your updated sitemap faster.', 'static-sitemap-generator' ); ?></p>
						</td>
					</tr>
				</table>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the News tab content.
	 *
	 * @since 2.0.0
	 *
	 * @param array $options Current plugin options.
	 * @return void
	 */
	private function render_news_tab( array $options ): void {
		?>
		<div class="ssg-card ssg-card-tab">
			<div class="ssg-card-header">
				<span class="dashicons dashicons-megaphone"></span>
				<h3><?php esc_html_e( 'Google News Sitemap', 'static-sitemap-generator' ); ?></h3>
				<span class="ssg-card-description"><?php esc_html_e( 'Posts from the last 48 hours', 'static-sitemap-generator' ); ?></span>
			</div>
			<div class="ssg-card-body">
				<p class="ssg-help-text ssg-help-text-first"><?php esc_html_e( 'A Google News sitemap helps your recent articles appear in Google News search results. Only posts published within the last 48 hours are included.', 'static-sitemap-generator' ); ?></p>

		<table class="form-table">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable News Sitemap', 'static-sitemap-generator' ); ?></th>
				<td>
					<?php
					$checked = ! empty( $options['news_enabled'] ) ? 'checked' : '';
					printf(
						'<label><input type="checkbox" name="%s[news_enabled]" value="1" %s /> %s</label>',
						esc_attr( self::OPTION_NAME ),
						esc_attr( $checked ),
						esc_html__( 'Generate a Google News sitemap', 'static-sitemap-generator' )
					);
					?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Publication Name', 'static-sitemap-generator' ); ?></th>
				<td>
					<input type="text" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[news_publication_name]"
						   value="<?php echo esc_attr( $options['news_publication_name'] ?? '' ); ?>"
						   class="regular-text"
						   placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" />
					<p class="description"><?php esc_html_e( 'Leave empty to use the site name.', 'static-sitemap-generator' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Language', 'static-sitemap-generator' ); ?></th>
				<td>
					<input type="text" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[news_language]"
						   value="<?php echo esc_attr( $options['news_language'] ?? '' ); ?>"
						   class="small-text"
						   placeholder="<?php echo esc_attr( substr( get_bloginfo( 'language' ), 0, 2 ) ); ?>" />
					<p class="description"><?php esc_html_e( 'Two-letter language code (e.g., "en"). Leave empty for auto-detect.', 'static-sitemap-generator' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'News Categories', 'static-sitemap-generator' ); ?></th>
				<td>
					<input type="text" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[news_categories]"
						   value="<?php echo esc_attr( $options['news_categories'] ?? '' ); ?>"
						   class="regular-text"
						   placeholder="<?php esc_attr_e( 'e.g. 3, 7, 12', 'static-sitemap-generator' ); ?>" />
					<p class="description"><?php esc_html_e( 'Comma-separated category IDs to include. Leave empty for all categories.', 'static-sitemap-generator' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'News Tags', 'static-sitemap-generator' ); ?></th>
				<td>
					<input type="text" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[news_tags]"
						   value="<?php echo esc_attr( $options['news_tags'] ?? '' ); ?>"
						   class="regular-text"
						   placeholder="<?php esc_attr_e( 'e.g. 5, 14, 20', 'static-sitemap-generator' ); ?>" />
					<p class="description"><?php esc_html_e( 'Comma-separated tag IDs to include. Leave empty for all tags.', 'static-sitemap-generator' ); ?></p>
				</td>
			</tr>
		</table>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the Images tab content.
	 *
	 * @since 2.0.0
	 *
	 * @param array $options Current plugin options.
	 * @return void
	 */
	private function render_images_tab( array $options ): void {
		?>
		<div class="ssg-card ssg-card-tab">
			<div class="ssg-card-header">
				<span class="dashicons dashicons-format-image"></span>
				<h3><?php esc_html_e( 'Image Sitemap', 'static-sitemap-generator' ); ?></h3>
				<span class="ssg-card-description"><?php esc_html_e( 'Improve image search visibility', 'static-sitemap-generator' ); ?></span>
			</div>
			<div class="ssg-card-body">
				<p class="ssg-help-text ssg-help-text-first"><?php esc_html_e( 'An image sitemap helps search engines discover images embedded in your content, improving visibility in image search results.', 'static-sitemap-generator' ); ?></p>

				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable Image Sitemap', 'static-sitemap-generator' ); ?></th>
						<td>
							<?php
							$checked = ! empty( $options['images_enabled'] ) ? 'checked' : '';
							printf(
								'<label><input type="checkbox" name="%s[images_enabled]" value="1" %s /> %s</label>',
								esc_attr( self::OPTION_NAME ),
								esc_attr( $checked ),
								esc_html__( 'Generate an image sitemap', 'static-sitemap-generator' )
							);
							?>
							<p class="ssg-help-text"><?php esc_html_e( 'Includes featured images, gallery images, and images from post content. External images are automatically excluded.', 'static-sitemap-generator' ); ?></p>
						</td>
					</tr>
				</table>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the Videos tab content.
	 *
	 * @since 2.0.0
	 *
	 * @param array $options Current plugin options.
	 * @return void
	 */
	private function render_videos_tab( array $options ): void {
		?>
		<div class="ssg-card ssg-card-tab">
			<div class="ssg-card-header">
				<span class="dashicons dashicons-video-alt3"></span>
				<h3><?php esc_html_e( 'Video Sitemap', 'static-sitemap-generator' ); ?></h3>
				<span class="ssg-card-description"><?php esc_html_e( 'YouTube and Vimeo embed discovery', 'static-sitemap-generator' ); ?></span>
			</div>
			<div class="ssg-card-body">
				<p class="ssg-help-text ssg-help-text-first"><?php esc_html_e( 'A video sitemap helps search engines index video content embedded in your posts, improving visibility in video search results.', 'static-sitemap-generator' ); ?></p>

				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable Video Sitemap', 'static-sitemap-generator' ); ?></th>
						<td>
							<?php
							$checked = ! empty( $options['video_enabled'] ) ? 'checked' : '';
							printf(
								'<label><input type="checkbox" name="%s[video_enabled]" value="1" %s /> %s</label>',
								esc_attr( self::OPTION_NAME ),
								esc_attr( $checked ),
								esc_html__( 'Generate a video sitemap', 'static-sitemap-generator' )
							);
							?>
							<p class="ssg-help-text"><?php esc_html_e( 'Automatically detects YouTube and Vimeo embeds, extracts metadata via oEmbed, and generates video sitemap entries.', 'static-sitemap-generator' ); ?></p>
						</td>
					</tr>
				</table>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the Advanced tab content.
	 *
	 * @since 2.0.0
	 *
	 * @param array $options Current plugin options.
	 * @return void
	 */
	private function render_advanced_tab( array $options ): void {
		?>
		<div class="ssg-card ssg-card-tab">
			<div class="ssg-card-header">
				<span class="dashicons dashicons-media-code"></span>
				<h3><?php esc_html_e( 'XSL Stylesheet', 'static-sitemap-generator' ); ?></h3>
				<span class="ssg-card-description"><?php esc_html_e( 'Human-readable sitemap display', 'static-sitemap-generator' ); ?></span>
			</div>
			<div class="ssg-card-body">
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Human-Readable Sitemaps', 'static-sitemap-generator' ); ?></th>
						<td>
							<?php
							$checked = ! empty( $options['enable_xsl'] ) ? 'checked' : '';
							printf(
								'<label><input type="checkbox" name="%s[enable_xsl]" value="1" %s /> %s</label>',
								esc_attr( self::OPTION_NAME ),
								esc_attr( $checked ),
								esc_html__( 'Include XSL stylesheet for formatted browser viewing', 'static-sitemap-generator' )
							);
							?>
							<p class="ssg-help-text"><?php esc_html_e( 'Makes the raw XML sitemap display as a nicely formatted table when opened directly in a browser.', 'static-sitemap-generator' ); ?></p>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<div class="ssg-card">
			<div class="ssg-card-header">
				<span class="dashicons dashicons-translation"></span>
				<h3><?php esc_html_e( 'Multilingual (Hreflang)', 'static-sitemap-generator' ); ?></h3>
				<span class="ssg-card-description"><?php esc_html_e( 'Multi-language support', 'static-sitemap-generator' ); ?></span>
			</div>
			<div class="ssg-card-body">
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Hreflang Support', 'static-sitemap-generator' ); ?></th>
						<td>
							<?php
							$checked       = ! empty( $options['enable_hreflang'] ) ? 'checked' : '';
							$has_wpml      = defined( 'ICL_SITEPRESS_VERSION' );
							$has_polylang  = function_exists( 'pll_languages_list' );
							$has_multilang = $has_wpml || $has_polylang;

							printf(
								'<label><input type="checkbox" name="%s[enable_hreflang]" value="1" %s %s /> %s</label>',
								esc_attr( self::OPTION_NAME ),
								esc_attr( $checked ),
								$has_multilang ? '' : 'disabled',
								esc_html__( 'Add hreflang attributes for multilingual content', 'static-sitemap-generator' )
							);

							if ( $has_wpml ) {
								echo '<p class="ssg-help-text">' . esc_html__( 'WPML detected. Hreflang links will use WPML translations.', 'static-sitemap-generator' ) . '</p>';
							} elseif ( $has_polylang ) {
								echo '<p class="ssg-help-text">' . esc_html__( 'Polylang detected. Hreflang links will use Polylang translations.', 'static-sitemap-generator' ) . '</p>';
							} else {
								echo '<p class="ssg-help-text">' . esc_html__( 'Requires WPML or Polylang. Install a multilingual plugin to enable.', 'static-sitemap-generator' ) . '</p>';
							}
							?>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<div class="ssg-card">
			<div class="ssg-card-header">
				<span class="dashicons dashicons-admin-links"></span>
				<h3><?php esc_html_e( 'Custom URLs', 'static-sitemap-generator' ); ?></h3>
				<span class="ssg-card-description"><?php esc_html_e( 'Manually add URLs to the sitemap', 'static-sitemap-generator' ); ?></span>
			</div>
			<div class="ssg-card-body">
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Additional URLs', 'static-sitemap-generator' ); ?></th>
						<td>
							<textarea name="<?php echo esc_attr( self::OPTION_NAME ); ?>[custom_urls]"
									  rows="6" class="large-text code"
									  placeholder="https://example.com/custom-page&#10;https://example.com/app|0.8|weekly"
							><?php echo esc_textarea( $options['custom_urls'] ?? '' ); ?></textarea>
							<p class="ssg-help-text">
								<?php esc_html_e( 'One URL per line. Optionally append priority and change frequency separated by pipes.', 'static-sitemap-generator' ); ?>
								<br />
								<?php esc_html_e( 'Format: URL or URL|priority|changefreq (e.g., https://example.com/app|0.8|weekly)', 'static-sitemap-generator' ); ?>
							</p>
						</td>
					</tr>
				</table>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the Status tab content.
	 *
	 * @since 1.0.0
	 *
	 * @param array  $meta        Last generated metadata from ssg_last_generated option.
	 * @param string $sitemap_url Fully-qualified URL to the main sitemap index.
	 * @param array  $options     Current plugin options.
	 * @return void
	 */
	private function render_status_tab( array $meta, string $sitemap_url, array $options ): void {
		$validation = get_option( 'ssg_validation_results', array() );
		$ping_meta  = get_option( 'ssg_last_ping', array() );
		?>
		<div class="ssg-status-card">
			<h2><?php esc_html_e( 'Sitemap Status', 'static-sitemap-generator' ); ?></h2>

			<?php if ( ! empty( $meta['time'] ) ) : ?>
				<table class="ssg-status-table">
					<tr>
						<th><?php esc_html_e( 'Last Generated', 'static-sitemap-generator' ); ?></th>
						<td>
							<?php
							echo esc_html(
								wp_date(
									get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
									$meta['time']
								)
							);
							?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Total URLs', 'static-sitemap-generator' ); ?></th>
						<td><?php echo esc_html( number_format_i18n( $meta['url_count'] ?? 0 ) ); ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Sitemap Files', 'static-sitemap-generator' ); ?></th>
						<td><?php echo esc_html( count( $meta['files'] ?? array() ) ); ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Sitemap URL', 'static-sitemap-generator' ); ?></th>
						<td>
							<a href="<?php echo esc_url( $sitemap_url ); ?>" target="_blank" rel="noopener">
								<?php echo esc_html( $sitemap_url ); ?>
							</a>
						</td>
					</tr>
					<?php if ( ! empty( $ping_meta['time'] ) ) : ?>
						<tr>
							<th><?php esc_html_e( 'Last Ping', 'static-sitemap-generator' ); ?></th>
							<td>
								<?php
								echo esc_html(
									wp_date(
										get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
										$ping_meta['time']
									)
								);
								if ( ! empty( $ping_meta['results'] ) ) {
									echo ' (';
									$parts = array();
									foreach ( $ping_meta['results'] as $engine => $code ) {
										$status  = false === $code ? 'failed' : 'HTTP ' . $code;
										$parts[] = ucfirst( $engine ) . ': ' . $status;
									}
									echo esc_html( implode( ', ', $parts ) );
									echo ')';
								}
								?>
							</td>
						</tr>
					<?php endif; ?>
				</table>
			<?php else : ?>
				<div class="ssg-empty-state">
					<span class="dashicons dashicons-admin-site-alt3"></span>
					<h3><?php esc_html_e( 'No Sitemap Generated Yet', 'static-sitemap-generator' ); ?></h3>
					<p><?php esc_html_e( 'Generate your first sitemap to help search engines discover and index all your content.', 'static-sitemap-generator' ); ?></p>
				</div>
			<?php endif; ?>

			<p class="ssg-generate-actions">
				<button type="button" id="ssg-generate-now" class="button button-primary">
					<?php esc_html_e( 'Generate Now', 'static-sitemap-generator' ); ?>
				</button>
				<button type="button" id="ssg-validate-now" class="button button-secondary">
					<?php esc_html_e( 'Validate Sitemaps', 'static-sitemap-generator' ); ?>
				</button>
				<span id="ssg-generate-status" class="ssg-status-message"></span>
			</p>
			<div class="ssg-generation-progress">
				<span class="ssg-spinner ssg-spinner-sm"></span>
				<div class="ssg-generation-progress-bar">
					<div class="ssg-generation-progress-fill"></div>
					<span class="ssg-generation-progress-percent"></span>
				</div>
				<span class="ssg-generation-progress-text"><?php esc_html_e( 'Generating sitemap...', 'static-sitemap-generator' ); ?></span>
			</div>
		</div>

		<?php if ( ! empty( $meta['files'] ) ) : ?>
			<?php // Sitemap Index Preview. ?>
			<div class="ssg-status-card ssg-index-preview">
				<h2><?php esc_html_e( 'Sitemap Index', 'static-sitemap-generator' ); ?></h2>
				<p class="ssg-help-text ssg-help-text-first">
					<?php
					printf(
						/* translators: %d: number of sub-sitemaps */
						esc_html__( 'Your sitemap index references %d sub-sitemap(s). Search engines use the index to discover all your sitemap files.', 'static-sitemap-generator' ),
						count( $meta['files'] ) - 1
					);
					?>
				</p>
				<ul class="ssg-index-list">
					<?php foreach ( $meta['files'] as $file ) :
						if ( 'sitemap.xml' === $file ) {
							continue;
						}
						$file_path = ABSPATH . $file;
						$file_size = file_exists( $file_path ) ? filesize( $file_path ) : 0;
						$url_count = 0;
						if ( file_exists( $file_path ) ) {
							// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
							$content   = file_get_contents( $file_path );
							$url_count = substr_count( $content, '<url>' );
						}
					?>
						<li>
							<span class="dashicons dashicons-media-code"></span>
							<a href="<?php echo esc_url( home_url( '/' . $file ) ); ?>" target="_blank" rel="noopener" class="ssg-preview-link" data-file="<?php echo esc_attr( $file ); ?>"><?php echo esc_html( $file ); ?></a>
							<span class="ssg-index-meta">
								<?php echo esc_html( $url_count ); ?> URLs &middot; <?php echo esc_html( size_format( $file_size ) ); ?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>

			<?php // Sitemap Tree with Progress. ?>
			<div class="ssg-status-card ssg-sitemap-tree">
				<h2><?php esc_html_e( 'Sitemap Tree', 'static-sitemap-generator' ); ?></h2>
				<div class="ssg-tree">
					<div class="ssg-tree-item ssg-tree-root">
						<span class="ssg-tree-icon dashicons dashicons-networking"></span>
						<a href="<?php echo esc_url( $sitemap_url ); ?>" target="_blank" rel="noopener">sitemap.xml</a>
						<span class="ssg-tree-badge ssg-tree-badge-index"><?php esc_html_e( 'Index', 'static-sitemap-generator' ); ?></span>
					</div>
					<?php foreach ( $meta['files'] as $file ) :
						if ( 'sitemap.xml' === $file ) {
							continue;
						}
						$file_path = ABSPATH . $file;
						$file_size = file_exists( $file_path ) ? filesize( $file_path ) : 0;

						// Count URLs.
						$url_count = 0;
						if ( file_exists( $file_path ) ) {
							// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
							$content   = file_get_contents( $file_path );
							$url_count = substr_count( $content, '<url>' );
						}

						$percentage = min( 100, ( $url_count / 50000 ) * 100 );
						$bar_color  = $percentage > 90 ? '#dc2626' : ( $percentage > 70 ? '#d97706' : '#059669' );
					?>
						<div class="ssg-tree-item ssg-tree-child">
							<span class="ssg-tree-icon dashicons dashicons-media-code"></span>
							<a href="<?php echo esc_url( home_url( '/' . $file ) ); ?>" target="_blank" rel="noopener"
							   class="ssg-preview-link" data-file="<?php echo esc_attr( $file ); ?>"><?php echo esc_html( $file ); ?></a>
							<span class="ssg-tree-badge ssg-tree-badge-size"><?php echo esc_html( size_format( $file_size ) ); ?></span>
							<span class="ssg-tree-meta">
								<?php echo esc_html( $url_count ); ?> URLs
							</span>
							<div class="ssg-progress-bar">
								<div class="ssg-progress-fill" style="width: <?php echo esc_attr( $percentage ); ?>%; background: <?php echo esc_attr( $bar_color ); ?>;"></div>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>

		<?php // Validation results. ?>
		<div id="ssg-validation-results" class="ssg-status-card<?php echo empty( $validation['results'] ) ? ' ssg-hidden' : ''; ?>">
			<h2><?php esc_html_e( 'Validation Results', 'static-sitemap-generator' ); ?></h2>
			<?php if ( ! empty( $validation['results'] ) ) : ?>
				<?php $this->render_validation_results( $validation['results'] ); ?>
			<?php endif; ?>
		</div>

		<?php // XML Preview modal. ?>
		<div id="ssg-preview-modal" class="ssg-modal ssg-hidden">
			<div class="ssg-modal-content">
				<div class="ssg-modal-header">
					<h2 id="ssg-preview-title"><?php esc_html_e( 'Sitemap Preview', 'static-sitemap-generator' ); ?></h2>
					<button type="button" class="ssg-modal-close">&times;</button>
				</div>
				<div class="ssg-modal-body">
					<pre id="ssg-preview-content" class="ssg-xml-preview"></pre>
				</div>
			</div>
		</div>

		<?php // Crawl stats manual input. ?>
		<div class="ssg-status-card">
			<h2><?php esc_html_e( 'Search Console Stats', 'static-sitemap-generator' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Manually record crawl statistics from Google Search Console for reference.', 'static-sitemap-generator' ); ?></p>
			<table class="ssg-status-table">
				<tr>
					<th><?php esc_html_e( 'Pages Indexed', 'static-sitemap-generator' ); ?></th>
					<td><input type="text" id="ssg-crawl-indexed" class="small-text" placeholder="0" value="<?php echo esc_attr( get_option( 'ssg_crawl_indexed', '' ) ); ?>" /></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Pages Crawled', 'static-sitemap-generator' ); ?></th>
					<td><input type="text" id="ssg-crawl-crawled" class="small-text" placeholder="0" value="<?php echo esc_attr( get_option( 'ssg_crawl_crawled', '' ) ); ?>" /></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Last Crawl Date', 'static-sitemap-generator' ); ?></th>
					<td><input type="date" id="ssg-crawl-date" value="<?php echo esc_attr( get_option( 'ssg_crawl_date', '' ) ); ?>" /></td>
				</tr>
			</table>
			<p><em><?php esc_html_e( 'These values are stored locally for your reference only.', 'static-sitemap-generator' ); ?></em></p>
		</div>
		<?php
	}

	/**
	 * Render the priority and change frequency settings table.
	 *
	 * @since 1.0.0
	 *
	 * @param array $options  Current plugin options.
	 * @param array $defaults Default plugin options for fallback values.
	 * @return void
	 */
	private function render_priority_table( array $options, array $defaults ): void {
		$priority   = wp_parse_args( $options['priority'] ?? array(), $defaults['priority'] );
		$changefreq = wp_parse_args( $options['changefreq'] ?? array(), $defaults['changefreq'] );

		$types = array(
			'post'    => __( 'Posts', 'static-sitemap-generator' ),
			'page'    => __( 'Pages', 'static-sitemap-generator' ),
			'archive' => __( 'Archives / Taxonomies', 'static-sitemap-generator' ),
			'author'  => __( 'Author Archives', 'static-sitemap-generator' ),
		);

		$freq_options = array( 'always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never' );

		echo '<table class="ssg-priority-table widefat ssg-priority-table-narrow">';
		echo '<thead><tr>';
		echo '<th>' . esc_html__( 'Type', 'static-sitemap-generator' ) . '</th>';
		echo '<th>' . esc_html__( 'Priority', 'static-sitemap-generator' ) . '</th>';
		echo '<th>' . esc_html__( 'Change Frequency', 'static-sitemap-generator' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $types as $key => $label ) {
			$pval = esc_attr( $priority[ $key ] ?? '0.5' );
			echo '<tr>';
			echo '<td>' . esc_html( $label ) . '</td>';
			echo '<td>';
			echo '<div class="ssg-priority-input-wrap">';
			printf(
				'<input type="range" class="ssg-priority-range" min="0" max="1" step="0.1" value="%s" />',
				$pval
			);
			printf(
				'<span class="ssg-priority-value">%s</span>',
				$pval
			);
			printf(
				'<input type="hidden" name="%s[priority][%s]" value="%s" />',
				esc_attr( self::OPTION_NAME ),
				esc_attr( $key ),
				$pval
			);
			echo '</div>';
			echo '</td>';

			echo '<td><select name="' . esc_attr( self::OPTION_NAME ) . '[changefreq][' . esc_attr( $key ) . ']">';
			foreach ( $freq_options as $freq ) {
				$selected = selected( $changefreq[ $key ] ?? 'weekly', $freq, false );
				echo '<option value="' . esc_attr( $freq ) . '" ' . $selected . '>' . esc_html( ucfirst( $freq ) ) . '</option>';
			}
			echo '</select></td>';

			echo '</tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Render validation results as HTML.
	 *
	 * @since 2.0.0
	 *
	 * @param array $results Validation results array from Sitemap_Validator.
	 * @return void
	 */
	private function render_validation_results( array $results ): void {
		$is_valid = $results['valid'] ?? false;
		?>
		<div class="ssg-validation-summary <?php echo $is_valid ? 'ssg-valid' : 'ssg-invalid'; ?>">
			<span class="dashicons <?php echo $is_valid ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>"></span>
			<?php
			if ( $is_valid ) {
				esc_html_e( 'All sitemaps passed validation.', 'static-sitemap-generator' );
			} else {
				esc_html_e( 'Issues found during validation.', 'static-sitemap-generator' );
			}
			?>
			<span class="ssg-validation-stats">
				<?php
				printf(
					/* translators: 1: total URLs, 2: unique URLs */
					esc_html__( '%1$d total URLs (%2$d unique)', 'static-sitemap-generator' ),
					$results['total_urls'] ?? 0,
					$results['unique_urls'] ?? 0
				);
				?>
			</span>
		</div>

		<?php if ( $is_valid && empty( $results['errors'] ) ) : ?>
			<div class="ssg-validation-section">
				<ul>
					<li class="ssg-success-item"><?php esc_html_e( 'XML schema validation passed', 'static-sitemap-generator' ); ?></li>
					<li class="ssg-success-item"><?php esc_html_e( 'All URLs are valid and accessible', 'static-sitemap-generator' ); ?></li>
					<li class="ssg-success-item"><?php esc_html_e( 'No duplicate URLs detected', 'static-sitemap-generator' ); ?></li>
					<li class="ssg-success-item"><?php esc_html_e( 'File size within limits', 'static-sitemap-generator' ); ?></li>
				</ul>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $results['errors'] ) ) : ?>
			<div class="ssg-validation-section ssg-errors">
				<h3><?php esc_html_e( 'Errors', 'static-sitemap-generator' ); ?></h3>
				<ul>
					<?php foreach ( $results['errors'] as $error ) : ?>
						<li class="ssg-error-item"><?php echo esc_html( $error ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $results['warnings'] ) ) : ?>
			<div class="ssg-validation-section ssg-warnings">
				<h3><?php esc_html_e( 'Warnings', 'static-sitemap-generator' ); ?></h3>
				<ul>
					<?php foreach ( $results['warnings'] as $warning ) : ?>
						<li class="ssg-warning-item"><?php echo esc_html( $warning ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Add meta boxes for per-post sitemap exclusion.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function add_meta_boxes(): void {
		$options    = get_option( self::OPTION_NAME, array() );
		$post_types = $options['post_types'] ?? array( 'post', 'page' );

		foreach ( $post_types as $post_type ) {
			add_meta_box(
				'ssg_sitemap_meta',
				__( 'Sitemap Settings', 'static-sitemap-generator' ),
				array( $this, 'render_meta_box' ),
				$post_type,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render the per-post sitemap exclusion meta box.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Post $post The current post object being edited.
	 * @return void
	 */
	public function render_meta_box( \WP_Post $post ): void {
		wp_nonce_field( 'ssg_meta_box', 'ssg_meta_box_nonce' );
		$excluded = get_post_meta( $post->ID, '_ssg_exclude_sitemap', true );
		?>
		<label>
			<input type="checkbox" name="ssg_exclude_sitemap" value="1" <?php checked( $excluded, '1' ); ?> />
			<?php esc_html_e( 'Exclude from sitemap', 'static-sitemap-generator' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'When checked, this post will be excluded from all sitemaps.', 'static-sitemap-generator' ); ?></p>
		<?php
	}

	/**
	 * Save the per-post sitemap exclusion meta box data.
	 *
	 * @since 1.0.0
	 *
	 * @param int $post_id The ID of the post being saved.
	 * @return void
	 */
	public function save_meta_box( int $post_id ): void {
		if ( ! isset( $_POST['ssg_meta_box_nonce'] ) || ! wp_verify_nonce( $_POST['ssg_meta_box_nonce'], 'ssg_meta_box' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( ! empty( $_POST['ssg_exclude_sitemap'] ) ) {
			update_post_meta( $post_id, '_ssg_exclude_sitemap', '1' );
		} else {
			delete_post_meta( $post_id, '_ssg_exclude_sitemap' );
		}
	}
}
