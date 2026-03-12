/**
 * Static Sitemap Generator - Admin JavaScript
 *
 * Handles tabbed navigation, AJAX generation, validation,
 * autocomplete exclusion, XML preview with syntax highlighting,
 * toast notifications, progress indicators, keyboard shortcuts,
 * animated counters, and clipboard copy.
 *
 * @package StaticSitemapGenerator
 */

/* global jQuery, ssgAdmin */
(function ($) {
	'use strict';

	$(function () {
		var $button       = $('#ssg-generate-now');
		var $validateBtn  = $('#ssg-validate-now');
		var $status       = $('#ssg-generate-status');

		// Create toast container.
		initToastContainer();

		// ----- Tab Navigation (AJAX-based) -----
		initTabs();

		// ----- Generate Now -----
		if ($button.length) {
			$button.on('click', function (e) {
				e.preventDefault();
				triggerGenerate();
			});
		}

		// ----- Quick Action Buttons -----
		$('#ssg-quick-generate').on('click', function (e) {
			e.preventDefault();
			triggerGenerate();
		});

		$('#ssg-quick-validate').on('click', function (e) {
			e.preventDefault();
			triggerValidate();
		});

		$('#ssg-quick-ping').on('click', function (e) {
			e.preventDefault();
			triggerGenerate(); // Generate also pings if enabled.
		});

		// ----- Copy Sitemap URL -----
		$('#ssg-copy-url').on('click', function (e) {
			e.preventDefault();
			var $btn = $(this);
			var url = $btn.data('url');

			if (!url) {
				return;
			}

			copyToClipboard(url).then(function () {
				var origText = $btn.find('.ssg-copy-text').text();
				$btn.addClass('ssg-copied');
				$btn.find('.ssg-copy-text').text(ssgAdmin.i18n.copied || 'Copied!');
				$btn.find('.dashicons').removeClass('dashicons-clipboard').addClass('dashicons-yes');
				showToast('success', ssgAdmin.i18n.urlCopied || 'Sitemap URL copied to clipboard.');

				setTimeout(function () {
					$btn.removeClass('ssg-copied');
					$btn.find('.ssg-copy-text').text(origText);
					$btn.find('.dashicons').removeClass('dashicons-yes').addClass('dashicons-clipboard');
				}, 2000);
			});
		});

		// ----- Validate Now -----
		if ($validateBtn.length) {
			$validateBtn.on('click', function (e) {
				e.preventDefault();
				triggerValidate();
			});
		}

		// ----- Excluded Posts Autocomplete -----
		initExcludeAutocomplete();

		// ----- Sitemap Preview -----
		initPreview();

		// ----- Priority Sliders -----
		initPrioritySliders();

		// ----- Keyboard Shortcuts -----
		initKeyboardShortcuts();

		// ----- Animated Stats Counters -----
		initAnimatedCounters();

		// ----- Live URL Count -----
		initLiveUrlCount();

		/**
		 * Trigger sitemap generation via AJAX.
		 */
		function triggerGenerate() {
			var $btn = $button.length ? $button : $('#ssg-quick-generate');

			if ($btn.hasClass('ssg-loading')) {
				return;
			}

			$btn.addClass('ssg-loading');
			if ($button.length) {
				$button.addClass('ssg-loading').text(ssgAdmin.i18n.generating);
			}
			$status.removeClass('ssg-success ssg-error').text('');
			showProgress();

			$.ajax({
				url: ssgAdmin.ajaxUrl,
				method: 'POST',
				dataType: 'json',
				data: {
					action: 'ssg_generate_now',
					nonce: ssgAdmin.nonce
				},
				success: function (response) {
					$btn.removeClass('ssg-loading');
					if ($button.length) {
						$button.removeClass('ssg-loading').text(ssgAdmin.i18n.generate);
					}
					hideProgress();

					if (response.success) {
						$status.addClass('ssg-success').text(response.data.message);
						updateStatusCard(response.data);
						showToast('success', response.data.message);

						// Auto-validate after generation.
						setTimeout(function () {
							triggerValidate();
						}, 1000);
					} else {
						var msg = response.data && response.data.message ? response.data.message : ssgAdmin.i18n.error;
						$status.addClass('ssg-error').text(msg);
						showToast('error', msg);
					}
				},
				error: function () {
					$btn.removeClass('ssg-loading');
					if ($button.length) {
						$button.removeClass('ssg-loading').text(ssgAdmin.i18n.generate);
					}
					hideProgress();
					$status.addClass('ssg-error').text(ssgAdmin.i18n.error);
					showToast('error', ssgAdmin.i18n.error);
				}
			});
		}

		/**
		 * Trigger sitemap validation via AJAX.
		 */
		function triggerValidate() {
			var $btn = $validateBtn.length ? $validateBtn : $('#ssg-quick-validate');

			if ($btn.hasClass('ssg-loading')) {
				return;
			}

			$btn.addClass('ssg-loading');
			if ($validateBtn.length) {
				$validateBtn.addClass('ssg-loading').text(ssgAdmin.i18n.validating);
			}
			$status.removeClass('ssg-success ssg-error').text('');

			$.ajax({
				url: ssgAdmin.ajaxUrl,
				method: 'POST',
				dataType: 'json',
				data: {
					action: 'ssg_validate_now',
					nonce: ssgAdmin.nonce
				},
				success: function (response) {
					$btn.removeClass('ssg-loading');
					if ($validateBtn.length) {
						$validateBtn.removeClass('ssg-loading').text(ssgAdmin.i18n.validate);
					}

					if (response.success) {
						var data = response.data;
						if (data.valid) {
							$status.addClass('ssg-success').text(ssgAdmin.i18n.valid);
							showToast('success', ssgAdmin.i18n.valid);
						} else {
							$status.addClass('ssg-error').text(ssgAdmin.i18n.invalid);
							showToast('warning', ssgAdmin.i18n.invalid);
						}
						renderValidationResults(data);
					} else {
						$status.addClass('ssg-error').text(ssgAdmin.i18n.error);
						showToast('error', ssgAdmin.i18n.error);
					}
				},
				error: function () {
					$btn.removeClass('ssg-loading');
					if ($validateBtn.length) {
						$validateBtn.removeClass('ssg-loading').text(ssgAdmin.i18n.validate);
					}
					$status.addClass('ssg-error').text(ssgAdmin.i18n.error);
					showToast('error', ssgAdmin.i18n.error);
				}
			});
		}

		/**
		 * Initialize AJAX-based tab navigation with smooth transitions.
		 */
		function initTabs() {
			$('.ssg-nav-tabs .nav-tab').on('click', function (e) {
				e.preventDefault();

				var $this = $(this);
				var tab = $this.data('tab');
				var url = $this.attr('href');

				// Update active state.
				$('.ssg-nav-tabs .nav-tab').removeClass('nav-tab-active');
				$this.addClass('nav-tab-active');

				// Update URL without reload.
				if (window.history && window.history.pushState) {
					window.history.pushState({ tab: tab }, '', url);
				}

				var $allTabs = $('.ssg-tab-content');
				var $target = $('#ssg-tab-' + tab);

				if (tab === 'status') {
					window.location.href = url;
					return;
				}

				if (!$allTabs.length) {
					window.location.href = url;
					return;
				}

				// Toggle active tab via CSS class.
				$allTabs.removeClass('ssg-tab-active');
				$target.addClass('ssg-tab-active');
			});

			// Handle browser back/forward.
			$(window).on('popstate', function (e) {
				var state = e.originalEvent.state;
				if (state && state.tab) {
					var $tab = $('.ssg-nav-tabs .nav-tab[data-tab="' + state.tab + '"]');
					if ($tab.length) {
						$tab.trigger('click');
					}
				}
			});
		}

		/**
		 * Update the status card with new generation data, including animated counters.
		 *
		 * @param {Object} data Response data.
		 */
		function updateStatusCard(data) {
			var $table = $('.ssg-status-table');

			// Update stat cards with animation.
			if (typeof data.url_count !== 'undefined') {
				animateCounter($('.ssg-stat-value[data-stat="urls"]'), data.url_count);
				$('.ssg-header-stat-value[data-stat="urls"]').text(data.url_count.toLocaleString());
			}
			if (typeof data.file_count !== 'undefined') {
				animateCounter($('.ssg-stat-value[data-stat="files"]'), data.file_count);
				$('.ssg-header-stat-value[data-stat="files"]').text(data.file_count.toString());
			}
			if (data.time) {
				$('.ssg-stat-value[data-stat="generated"]').text(data.time);
				$('.ssg-header-stat-value[data-stat="generated"]').text(data.time);
			}

			// Update health indicator.
			$('.ssg-health-indicator')
				.removeClass('ssg-health-none ssg-health-bad ssg-health-warning')
				.addClass('ssg-health-good')
				.find('.ssg-health-label').text(ssgAdmin.i18n.healthy || 'Healthy');

			// Update stat card health.
			$('.ssg-stat-value[data-stat="health"]').text(ssgAdmin.i18n.healthy || 'Healthy');

			if (!$table.length) {
				setTimeout(function () {
					window.location.reload();
				}, 2000);
				return;
			}

			$table.find('tr').each(function () {
				var $th = $(this).find('th');
				var $td = $(this).find('td');
				var headerText = $th.text();

				if (headerText.indexOf(ssgAdmin.i18n.lastGenerated) !== -1 && data.time) {
					$td.text(data.time);
				} else if (headerText.indexOf(ssgAdmin.i18n.totalUrlsLabel) !== -1 && typeof data.url_count !== 'undefined') {
					$td.text(data.url_count.toLocaleString());
				} else if (headerText.indexOf(ssgAdmin.i18n.sitemapFiles) !== -1 && typeof data.file_count !== 'undefined') {
					$td.text(data.file_count.toString());
				}
			});
		}

		/**
		 * Animate a counter from its current value to a target value.
		 *
		 * @param {jQuery} $el     The element to animate.
		 * @param {number} target  Target number.
		 */
		function animateCounter($el, target) {
			if (!$el.length) {
				return;
			}

			var current = parseInt($el.text().replace(/[^0-9]/g, ''), 10) || 0;
			var duration = 800;
			var startTime = null;

			function step(timestamp) {
				if (!startTime) {
					startTime = timestamp;
				}
				var progress = Math.min((timestamp - startTime) / duration, 1);
				// Ease out cubic.
				var eased = 1 - Math.pow(1 - progress, 3);
				var value = Math.round(current + (target - current) * eased);
				$el.text(value.toLocaleString());

				if (progress < 1) {
					requestAnimationFrame(step);
				}
			}

			requestAnimationFrame(step);
		}

		/**
		 * Show the progress indicator.
		 */
		function showProgress() {
			$('.ssg-generation-progress').addClass('ssg-active');
		}

		/**
		 * Hide the progress indicator.
		 */
		function hideProgress() {
			$('.ssg-generation-progress').removeClass('ssg-active');
		}

		/**
		 * Render validation results in the results container with smooth transitions.
		 *
		 * @param {Object} data Validation data.
		 */
		function renderValidationResults(data) {
			var $container = $('#ssg-validation-results');

			var html = '<h2>' + escapeHtml(ssgAdmin.i18n.validationResults) + '</h2>';

			// Summary.
			var summaryClass = data.valid ? 'ssg-valid' : 'ssg-invalid';
			var summaryIcon  = data.valid ? 'dashicons-yes-alt' : 'dashicons-warning';
			var summaryText  = data.valid ? ssgAdmin.i18n.allPassed : ssgAdmin.i18n.issuesFound;

			html += '<div class="ssg-validation-summary ' + summaryClass + '">';
			html += '<span class="dashicons ' + summaryIcon + '"></span>';
			html += summaryText;
			html += '<span class="ssg-validation-stats">' + escapeHtml(ssgAdmin.i18n.totalUrls.replace('%1$s', data.total_urls).replace('%2$s', data.unique_urls)) + '</span>';
			html += '</div>';

			// Passed checks.
			if (data.valid && (!data.errors || data.errors.length === 0)) {
				html += '<div class="ssg-validation-section"><ul>';
				html += '<li class="ssg-success-item">' + escapeHtml(ssgAdmin.i18n.xmlSchemaValid) + '</li>';
				html += '<li class="ssg-success-item">' + escapeHtml(ssgAdmin.i18n.urlsAccessible) + '</li>';
				html += '<li class="ssg-success-item">' + escapeHtml(ssgAdmin.i18n.noDuplicates) + '</li>';
				html += '<li class="ssg-success-item">' + escapeHtml(ssgAdmin.i18n.fileSizeOk) + '</li>';
				html += '</ul></div>';
			}

			// Errors.
			if (data.errors && data.errors.length > 0) {
				html += '<div class="ssg-validation-section ssg-errors"><h3>' + escapeHtml(ssgAdmin.i18n.errorsCount.replace('%s', data.errors.length)) + '</h3><ul>';
				data.errors.forEach(function (error) {
					html += '<li class="ssg-error-item">' + escapeHtml(error) + '</li>';
				});
				html += '</ul></div>';
			}

			// Warnings.
			if (data.warnings && data.warnings.length > 0) {
				html += '<div class="ssg-validation-section ssg-warnings"><h3>' + escapeHtml(ssgAdmin.i18n.warningsCount.replace('%s', data.warnings.length)) + '</h3><ul>';
				data.warnings.forEach(function (warning) {
					html += '<li class="ssg-warning-item">' + escapeHtml(warning) + '</li>';
				});
				html += '</ul></div>';
			}

			// Smooth transition via CSS class.
			$container.html(html).removeClass('ssg-hidden').addClass('ssg-fade-in');
		}

		/**
		 * Initialize the excluded posts autocomplete with debounce and keyboard nav.
		 */
		function initExcludeAutocomplete() {
			var $search   = $('#ssg-exclude-search');
			var $results  = $('#ssg-exclude-results');
			var $hidden   = $('#ssg-excluded-posts');
			var $tagList  = $('#ssg-excluded-tags');
			var timer     = null;
			var lastQuery = '';
			var xhr       = null;
			var activeIdx = -1;

			if (!$search.length) {
				return;
			}

			$search.on('input', function () {
				clearTimeout(timer);
				var query = $search.val().trim();
				activeIdx = -1;

				if (query.length < 2) {
					$results.removeClass('ssg-show').empty();
					return;
				}

				timer = setTimeout(function () {
					if (query === lastQuery) {
						return;
					}
					lastQuery = query;

					if (xhr && xhr.readyState !== 4) {
						xhr.abort();
					}

					xhr = $.ajax({
						url: ssgAdmin.ajaxUrl,
						method: 'POST',
						dataType: 'json',
						data: {
							action: 'ssg_search_posts',
							nonce: ssgAdmin.nonce,
							search: query
						},
						success: function (response) {
							$results.empty();
							activeIdx = -1;

							if (response.success && response.data.results.length > 0) {
								response.data.results.forEach(function (item) {
									var $item = $('<div class="ssg-autocomplete-item">')
										.attr('data-id', item.id)
										.html(escapeHtml(item.title) + ' <span class="ssg-autocomplete-type">' + escapeHtml(item.type) + '</span>');
									$results.append($item);
								});
								$results.addClass('ssg-show');
							} else {
								$results.removeClass('ssg-show');
							}
						}
					});
				}, 300);
			});

			// Keyboard navigation for autocomplete.
			$search.on('keydown', function (e) {
				var $items = $results.find('.ssg-autocomplete-item');

				if (!$items.length || !$results.hasClass('ssg-show')) {
					return;
				}

				if (e.key === 'ArrowDown') {
					e.preventDefault();
					activeIdx = Math.min(activeIdx + 1, $items.length - 1);
					$items.removeClass('ssg-autocomplete-active');
					$items.eq(activeIdx).addClass('ssg-autocomplete-active');
				} else if (e.key === 'ArrowUp') {
					e.preventDefault();
					activeIdx = Math.max(activeIdx - 1, 0);
					$items.removeClass('ssg-autocomplete-active');
					$items.eq(activeIdx).addClass('ssg-autocomplete-active');
				} else if (e.key === 'Enter' && activeIdx >= 0) {
					e.preventDefault();
					$items.eq(activeIdx).trigger('click');
				}
			});

			// Select from autocomplete.
			$results.on('click', '.ssg-autocomplete-item', function () {
				var id    = $(this).data('id');
				var title = $(this).text();
				addExcludedTag(id, title);
				$search.val('');
				$results.removeClass('ssg-show').empty();
				lastQuery = '';
				activeIdx = -1;
			});

			// Remove tag.
			$tagList.on('click', '.ssg-tag-remove', function () {
				$(this).closest('.ssg-tag').fadeOut(200, function () {
					$(this).remove();
					updateExcludedHidden();
				});
			});

			// Close results on click outside.
			$(document).on('click', function (e) {
				if (!$(e.target).closest('.ssg-exclude-field').length) {
					$results.removeClass('ssg-show');
				}
			});

			function addExcludedTag(id, title) {
				if ($tagList.find('[data-id="' + id + '"]').length > 0) {
					return;
				}

				var $tag = $('<span class="ssg-tag" data-id="' + id + '">')
					.text(title + ' ')
					.append('<button type="button" class="ssg-tag-remove">&times;</button>')
					.css({ opacity: 0, transform: 'scale(0.8)' });

				$tagList.append($tag);

				// Animate in.
				$tag[0].offsetHeight;
				$tag.css({
					opacity: 1,
					transform: 'scale(1)',
					transition: 'opacity 0.2s ease, transform 0.2s ease'
				});

				updateExcludedHidden();
			}

			function updateExcludedHidden() {
				var ids = [];
				$tagList.find('.ssg-tag').each(function () {
					ids.push($(this).data('id'));
				});
				$hidden.val(ids.join(','));
			}
		}

		/**
		 * Initialize the sitemap XML preview modal with enhanced syntax highlighting.
		 */
		function initPreview() {
			var $modal = $('#ssg-preview-modal');

			if (!$modal.length) {
				return;
			}

			$(document).on('click', '.ssg-preview-link', function (e) {
				e.preventDefault();
				var file = $(this).data('file');

				if (!file) {
					return;
				}

				$('#ssg-preview-title').text(ssgAdmin.i18n.previewTitle.replace('%s', file));
				$('#ssg-preview-content').html('<span class="ssg-spinner"></span> ' + escapeHtml(ssgAdmin.i18n.loading));
				openModal($modal);

				$.ajax({
					url: ssgAdmin.ajaxUrl,
					method: 'POST',
					dataType: 'json',
					data: {
						action: 'ssg_preview_sitemap',
						nonce: ssgAdmin.nonce,
						file: file
					},
					success: function (response) {
						if (response.success) {
							$('#ssg-preview-content').html(highlightXml(response.data.content));
						} else {
							$('#ssg-preview-content').text(ssgAdmin.i18n.errorLoadingFile);
						}
					},
					error: function () {
						$('#ssg-preview-content').text(ssgAdmin.i18n.errorLoadingFile);
					}
				});
			});

			$modal.on('click', '.ssg-modal-close', function () {
				closeModal($modal);
			});

			$modal.on('click', function (e) {
				if (e.target === this) {
					closeModal($modal);
				}
			});
		}

		/**
		 * Open a modal with animation.
		 *
		 * @param {jQuery} $modal The modal element.
		 */
		function openModal($modal) {
			$modal.removeClass('ssg-hidden');
			$modal[0].offsetHeight;
			$modal.addClass('ssg-modal-visible');
			$('body').addClass('ssg-no-scroll');
		}

		/**
		 * Close a modal with animation.
		 *
		 * @param {jQuery} $modal The modal element.
		 */
		function closeModal($modal) {
			$modal.removeClass('ssg-modal-visible');
			$('body').removeClass('ssg-no-scroll');
			setTimeout(function () {
				$modal.addClass('ssg-hidden');
			}, 250);
		}

		/**
		 * Enhanced XML syntax highlighting with VS Code-like colors.
		 *
		 * @param {string} xml Raw XML string.
		 * @return {string} HTML with syntax highlighting spans.
		 */
		function highlightXml(xml) {
			var escaped = escapeHtml(xml);

			// XML declaration: <?xml ... ?>
			escaped = escaped.replace(
				/&lt;\?xml([^?]*)\?&gt;/g,
				'<span class="ssg-xml-declaration">&lt;?xml$1?&gt;</span>'
			);

			// Comments: <!-- ... -->
			escaped = escaped.replace(
				/&lt;!--[\s\S]*?--&gt;/g,
				function (match) {
					return '<span class="ssg-xml-comment">' + match + '</span>';
				}
			);

			// Self-closing tags: <tag ... />
			escaped = escaped.replace(
				/&lt;(\w[\w:-]*)(\s[^&]*?)\/&gt;/g,
				function (match, tag, attrs) {
					return '<span class="ssg-xml-tag">&lt;' + highlightTagName(tag) + '</span>' + highlightAttrs(attrs) + '<span class="ssg-xml-tag">/&gt;</span>';
				}
			);

			// Closing tags: </tag>
			escaped = escaped.replace(
				/&lt;\/(\w[\w:-]*)&gt;/g,
				function (match, tag) {
					return '<span class="ssg-xml-tag">&lt;/' + highlightTagName(tag) + '&gt;</span>';
				}
			);

			// Opening tags with attributes: <tag attr="val">
			escaped = escaped.replace(
				/&lt;(\w[\w:-]*)(\s[^&]*?)&gt;/g,
				function (match, tag, attrs) {
					return '<span class="ssg-xml-tag">&lt;' + highlightTagName(tag) + '</span>' + highlightAttrs(attrs) + '<span class="ssg-xml-tag">&gt;</span>';
				}
			);

			// Simple opening tags: <tag>
			escaped = escaped.replace(
				/&lt;(\w[\w:-]*)&gt;/g,
				function (match, tag) {
					return '<span class="ssg-xml-tag">&lt;' + highlightTagName(tag) + '&gt;</span>';
				}
			);

			// Highlight URLs.
			escaped = escaped.replace(
				/(https?:\/\/[^\s<&]+)/g,
				'<span class="ssg-xml-url">$1</span>'
			);

			// Highlight dates (YYYY-MM-DD format).
			escaped = escaped.replace(
				/(\d{4}-\d{2}-\d{2}(?:T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2})?)/g,
				'<span class="ssg-xml-number">$1</span>'
			);

			// Highlight numeric priority values.
			escaped = escaped.replace(
				/>(\d+\.\d+)</g,
				'><span class="ssg-xml-number">$1</span><'
			);

			return escaped;
		}

		/**
		 * Highlight XML tag name, separating namespace prefix.
		 *
		 * @param {string} tag Tag name.
		 * @return {string} Highlighted tag name.
		 */
		function highlightTagName(tag) {
			if (tag.indexOf(':') !== -1) {
				var parts = tag.split(':');
				return '<span class="ssg-xml-namespace">' + parts[0] + '</span>:' + parts[1];
			}
			return tag;
		}

		/**
		 * Highlight XML attributes within a tag.
		 *
		 * @param {string} attrs Attribute string (already escaped).
		 * @return {string} Highlighted attributes.
		 */
		function highlightAttrs(attrs) {
			return attrs.replace(
				/(\w[\w:-]*)=(&quot;|&#39;)(.*?)\2/g,
				'<span class="ssg-xml-attr">$1</span>=<span class="ssg-xml-value">$2$3$2</span>'
			);
		}

		/**
		 * Initialize priority range sliders.
		 */
		function initPrioritySliders() {
			$(document).on('input', '.ssg-priority-range', function () {
				var val = $(this).val();
				$(this).siblings('.ssg-priority-value').text(val);
				$(this).siblings('input[type="hidden"]').val(val);
			});
		}

		/**
		 * Initialize keyboard shortcuts.
		 */
		function initKeyboardShortcuts() {
			$(document).on('keydown', function (e) {
				// Escape to close modals.
				if (e.key === 'Escape') {
					var $modal = $('.ssg-modal.ssg-modal-visible');
					if ($modal.length) {
						closeModal($modal);
						return;
					}
				}

				// Ctrl/Cmd+G to generate.
				if ((e.ctrlKey || e.metaKey) && e.key === 'g') {
					// Don't trigger if user is typing in an input.
					if ($(e.target).is('input, textarea, select')) {
						return;
					}
					e.preventDefault();
					triggerGenerate();
				}
			});
		}

		/**
		 * Animate stat counter values on page load.
		 */
		function initAnimatedCounters() {
			$('.ssg-stat-value[data-animate]').each(function () {
				var $el = $(this);
				var target = parseInt($el.data('animate'), 10);

				if (isNaN(target) || target === 0) {
					return;
				}

				$el.text('0');
				setTimeout(function () {
					animateCounter($el, target);
				}, 200);
			});
		}

		/**
		 * Live URL count update when toggling post type checkboxes.
		 */
		function initLiveUrlCount() {
			var $badge = $('#ssg-url-count-badge');
			if (!$badge.length) {
				return;
			}

			$('input[name="ssg_options[post_types][]"], input[name="ssg_options[taxonomies][]"], input[name="ssg_options[include_authors]"]').on('change', function () {
				var checked = $('input[name="ssg_options[post_types][]"]:checked').length;
				var taxChecked = $('input[name="ssg_options[taxonomies][]"]:checked').length;
				var authorsChecked = $('input[name="ssg_options[include_authors]"]:checked').length;
				var total = checked + taxChecked + authorsChecked;

				$badge.text(ssgAdmin.i18n.sourcesCount.replace('%s', total)).css({
					transform: 'scale(1.15)'
				});

				setTimeout(function () {
					$badge.css({ transform: 'scale(1)' });
				}, 200);
			});
		}

		/**
		 * Copy text to clipboard.
		 *
		 * @param {string} text Text to copy.
		 * @return {Promise} Resolves when copied.
		 */
		function copyToClipboard(text) {
			if (navigator.clipboard && navigator.clipboard.writeText) {
				return navigator.clipboard.writeText(text);
			}

			// Fallback.
			return new Promise(function (resolve) {
				var textarea = document.createElement('textarea');
				textarea.value = text;
				textarea.style.position = 'fixed';
				textarea.style.opacity = '0';
				document.body.appendChild(textarea);
				textarea.select();
				document.execCommand('copy');
				document.body.removeChild(textarea);
				resolve();
			});
		}

		/**
		 * Initialize the toast notification container.
		 */
		function initToastContainer() {
			if (!$('#ssg-toast-container').length) {
				$('body').append('<div id="ssg-toast-container" class="ssg-toast-container"></div>');
			}
		}

		/**
		 * Show a toast notification.
		 *
		 * @param {string} type    One of 'success', 'error', 'warning'.
		 * @param {string} message The notification message.
		 */
		function showToast(type, message) {
			var iconMap = {
				success: 'dashicons-yes-alt',
				error: 'dashicons-dismiss',
				warning: 'dashicons-warning'
			};
			var icon = iconMap[type] || iconMap.success;

			var $toast = $('<div class="ssg-toast ssg-toast-' + type + '">' +
				'<span class="ssg-toast-icon"><span class="dashicons ' + icon + '"></span></span>' +
				'<span class="ssg-toast-message">' + escapeHtml(message) + '</span>' +
				'<button type="button" class="ssg-toast-dismiss">&times;</button>' +
				'</div>');

			$('#ssg-toast-container').append($toast);

			setTimeout(function () {
				$toast.addClass('ssg-toast-visible');
			}, 10);

			var dismissTimer = setTimeout(function () {
				dismissToast($toast);
			}, 5000);

			$toast.find('.ssg-toast-dismiss').on('click', function () {
				clearTimeout(dismissTimer);
				dismissToast($toast);
			});
		}

		/**
		 * Dismiss a toast notification with animation.
		 *
		 * @param {jQuery} $toast The toast element.
		 */
		function dismissToast($toast) {
			$toast.addClass('ssg-toast-hiding');
			setTimeout(function () {
				$toast.remove();
			}, 300);
		}

		/**
		 * Escape HTML special characters.
		 *
		 * @param {string} str Input string.
		 * @return {string} Escaped string.
		 */
		function escapeHtml(str) {
			var div = document.createElement('div');
			div.appendChild(document.createTextNode(str));
			return div.innerHTML;
		}
	});
})(jQuery);
