<?php
/**
 * Admin UI placements for PWL Web Vitals Tracker.
 *
 * @package PWL_Web_Vitals_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers configurable Check and View Core Web Vitals controls on post and taxonomy screens.
 *
 * @since 1.0.0
 */
class PWL_WVT_Placements {

	/**
	 * Meta key used to persist the latest Core Web Vitals summary per strategy.
	 *
	 * @var string
	 */
	const META_KEY = '_pwl_wvt_last_results';

	/**
	 * Meta key used to persist the latest full normalized reports per strategy.
	 *
	 * @var string
	 */
	const FULL_REPORT_META_KEY = '_pwl_wvt_last_full_reports';

	/**
	 * Settings service instance.
	 *
	 * @var PWL_WVT_Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param PWL_WVT_Settings $settings Plugin settings instance.
	 */
	public function __construct( PWL_WVT_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Hooks into WordPress admin listing, editing, and asset loading actions.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_footer', array( $this, 'render_results_modal' ) );

		// Post listing & editing screen placements.
		add_filter( 'post_row_actions', array( $this, 'add_row_action' ), 10, 2 );
		add_filter( 'page_row_actions', array( $this, 'add_row_action' ), 10, 2 );
		add_action( 'admin_init', array( $this, 'register_dynamic_hooks' ) );
		add_action( 'restrict_manage_posts', array( $this, 'render_listing_filters' ) );
		add_action( 'pre_get_posts', array( $this, 'apply_listing_filter_and_sort' ) );
		add_action( 'edit_form_after_title', array( $this, 'render_below_url_box' ) );
		add_action( 'post_submitbox_misc_actions', array( $this, 'render_above_update_box' ) );
	}

	/**
	 * Hooks into frontend Admin Bar, assets, and footer modal for logged-in administrators.
	 *
	 * @since 1.0.0
	 */
	public function init_frontend() {
		$settings = $this->settings->get_settings();
		if ( empty( $settings['admin_bar_enabled'] ) ) {
			return;
		}

		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_node' ), 100 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
		add_action( 'wp_footer', array( $this, 'render_frontend_modal' ) );
	}

	/**
	 * Registers dynamic post type column hooks and taxonomy listing/editing hooks.
	 *
	 * @since 1.0.0
	 */
	public function register_dynamic_hooks() {
		$settings = $this->settings->get_settings();

		// Post type listing columns.
		if ( in_array( 'column', $settings['listing_placements'], true ) && ! empty( $settings['post_types'] ) ) {
			foreach ( $settings['post_types'] as $post_type ) {
				add_filter( "manage_{$post_type}_posts_columns", array( $this, 'add_cwv_column' ) );
				add_action( "manage_{$post_type}_posts_custom_column", array( $this, 'render_cwv_column' ), 10, 2 );
			}
		}

		// Taxonomy listing & term editing hooks.
		if ( ! empty( $settings['taxonomies'] ) ) {
			foreach ( $settings['taxonomies'] as $taxonomy ) {
				if ( in_array( 'row_actions', $settings['listing_placements'], true ) ) {
					add_filter( "{$taxonomy}_row_actions", array( $this, 'add_term_row_action' ), 10, 2 );
				}

				if ( in_array( 'column', $settings['listing_placements'], true ) ) {
					add_filter( "manage_edit-{$taxonomy}_columns", array( $this, 'add_cwv_column' ) );
					add_filter( "manage_{$taxonomy}_custom_column", array( $this, 'render_term_cwv_column' ), 10, 3 );
				}

				add_action( "{$taxonomy}_term_edit_form_top", array( $this, 'render_term_below_url_box' ), 10, 2 );
				add_action( "{$taxonomy}_edit_form", array( $this, 'render_term_above_update_box' ), 10, 2 );
			}
		}
	}

	/**
	 * Enqueues admin CSS and JavaScript only on relevant screens.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		$is_settings_screen     = ( false !== strpos( (string) $hook_suffix, '_page_' . PWL_WVT_Settings::PAGE_SLUG ) );
		$is_logs_screen         = ( false !== strpos( (string) $hook_suffix, '_page_' . PWL_WVT_Settings::LOGS_PAGE_SLUG ) );
		$is_about_screen        = ( false !== strpos( (string) $hook_suffix, '_page_' . PWL_WVT_Settings::ABOUT_PAGE_SLUG ) );
		$is_checker_screen      = ( 'toplevel_page_' . PWL_WVT_Settings::CHECKER_PAGE_SLUG === $hook_suffix );
		$is_post_listing_screen = ( 'edit.php' === $hook_suffix );
		$is_term_listing_screen = ( 'edit-tags.php' === $hook_suffix );
		$is_post_editor_screen  = in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true );
		$is_term_editor_screen  = ( 'term.php' === $hook_suffix );

		if (
			! $is_settings_screen
			&& ! $is_logs_screen
			&& ! $is_about_screen
			&& ! $is_checker_screen
			&& ! $is_post_listing_screen
			&& ! $is_term_listing_screen
			&& ! $is_post_editor_screen
			&& ! $is_term_editor_screen
		) {
			return;
		}

		$settings = $this->settings->get_settings();

		if ( $is_post_listing_screen && ! $this->should_load_on_post_listing_screen( $settings ) ) {
			return;
		}

		if ( $is_term_listing_screen && ! $this->should_load_on_term_listing_screen( $settings ) ) {
			return;
		}

		if ( $is_post_editor_screen && ! $this->should_load_on_post_editor_screen( $settings ) ) {
			return;
		}

		if ( $is_term_editor_screen && ! $this->should_load_on_term_editor_screen( $settings ) ) {
			return;
		}

		$initial_post_id   = 0;
		$initial_summaries = array();
		$initial_has_saved = false;
		if ( $is_post_editor_screen && isset( $GLOBALS['post'] ) && $GLOBALS['post'] instanceof WP_Post ) {
			$initial_post_id   = (int) $GLOBALS['post']->ID;
			$initial_summaries = $this->get_saved_object_summaries( 'post', $initial_post_id );
			$initial_has_saved = $this->has_saved_full_report( 'post', $initial_post_id );
		}

		$this->enqueue_shared_assets( $settings, $initial_post_id, $initial_summaries, $initial_has_saved, $is_post_editor_screen );
	}

	/**
	 * Enqueues modal and admin-bar assets on the frontend for logged-in administrators.
	 *
	 * @since 1.0.0
	 */
	public function enqueue_frontend_assets() {
		if ( ! is_admin_bar_showing() || ! PWL_WVT_Settings::current_user_can_access() ) {
			return;
		}

		$settings = $this->settings->get_settings();
		if ( empty( $settings['admin_bar_enabled'] ) ) {
			return;
		}

		$target = $this->resolve_frontend_target( $settings );
		if ( empty( $target['permalink'] ) ) {
			return;
		}

		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'buttons' );
		$this->enqueue_shared_assets( $settings );
	}

	/**
	 * Enqueues and localizes shared CWV styles and modal scripts.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings          Plugin settings.
	 * @param int   $initial_post_id   Optional initial post ID (Block Editor).
	 * @param array $initial_summaries Optional initial summaries (Block Editor).
	 * @param bool  $initial_has_saved Whether saved reports exist (Block Editor).
	 */
	private function enqueue_shared_assets( array $settings, $initial_post_id = 0, array $initial_summaries = array(), $initial_has_saved = false, $is_post_editor_screen = false ) {
		wp_enqueue_style(
			'pwl-wvt-admin',
			PWL_WVT_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			(string) filemtime( PWL_WVT_PLUGIN_DIR . 'assets/css/admin.css' )
		);

		wp_enqueue_script(
			'pwl-wvt-admin',
			PWL_WVT_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			(string) filemtime( PWL_WVT_PLUGIN_DIR . 'assets/js/admin.js' ),
			true
		);

		$category_short_labels = array();
		$category_full_labels  = array();
		foreach ( PWL_WVT_Settings::get_available_categories() as $cat_key => $cat_meta ) {
			$category_short_labels[ $cat_key ] = $cat_meta['short'];
			$category_full_labels[ $cat_key ]  = $cat_meta['label'];
		}

		wp_localize_script(
			'pwl-wvt-admin',
			'pwlWvtConfig',
			array(
				'ajaxUrl'             => admin_url( 'admin-ajax.php' ),
				'checkNonce'          => wp_create_nonce( 'pwl_wvt_ajax_nonce' ),
				'testApiNonce'        => wp_create_nonce( 'pwl_wvt_test_api_nonce' ),
				'defaultStrategy'     => $settings['strategy'],
				'editorPlacements'    => $settings['editor_placements'],
				'buttonLabel'         => $settings['button_label'],
				'viewButtonLabel'     => $settings['view_button_label'],
				'showLastChecked'     => ! empty( $settings['show_last_checked'] ),
				'adminBarDisplay'     => $settings['admin_bar_display'] ?? 'cwv_only',
				'enabledCategories'   => $settings['categories'],
				'reportSections'      => $settings['report_sections'],
				'summaryCategories'   => $settings['summary_categories'],
				'categoryShortLabels' => $category_short_labels,
				'categoryFullLabels'  => $category_full_labels,
				'initialPostId'       => $initial_post_id,
				'initialSummaries'    => $initial_summaries,
				'initialHasSaved'     => $initial_has_saved,
				'i18n'                => array(
					'show'                  => __( 'Show', 'pwl-web-vitals-tracker' ),
					'hide'                  => __( 'Hide', 'pwl-web-vitals-tracker' ),
					'testingConnection'     => __( 'Testing connection...', 'pwl-web-vitals-tracker' ),
					'loading'               => __( 'Running Google PageSpeed Insights check... This can take 10-30 seconds.', 'pwl-web-vitals-tracker' ),
					'unpublishedError'      => __( 'This item is not published yet. Publish it first so Google PageSpeed Insights can inspect its live public URL.', 'pwl-web-vitals-tracker' ),
					'requestFailed'         => __( 'Request failed. Please verify your network connection and settings.', 'pwl-web-vitals-tracker' ),
					'performanceScore'      => __( 'Performance Score', 'pwl-web-vitals-tracker' ),
					'fieldDataTitle'        => __( 'Discover what your real users are experiencing (CrUX Field Data)', 'pwl-web-vitals-tracker' ),
					'thisUrlTab'            => __( 'This URL', 'pwl-web-vitals-tracker' ),
					'originTab'             => __( 'Origin', 'pwl-web-vitals-tracker' ),
					'thisUrlTooltip'        => __( 'Real-user Chrome Core Web Vitals (last 28 days) for this exact page URL.', 'pwl-web-vitals-tracker' ),
					'originTooltip'         => __( 'Real-user Chrome Core Web Vitals (last 28 days) aggregated across the entire domain/origin.', 'pwl-web-vitals-tracker' ),
					'cachedBadgeTooltip'    => __( 'Loaded from the plugin\'s saved cache to avoid repeated API calls. Click "Re-check (Bypass Cache)" to fetch fresh data.', 'pwl-web-vitals-tracker' ),
					'liveBadgeTooltip'      => __( 'Freshly fetched from the Google PageSpeed Insights API and saved to the plugin cache.', 'pwl-web-vitals-tracker' ),
					'originFallbackNote'    => __( 'Page-level CrUX data is unavailable for this URL; showing origin-level field data.', 'pwl-web-vitals-tracker' ),
					'noFieldData'           => __( 'Not enough real-user Chrome UX Report (CrUX) traffic data for this URL yet. Review Lighthouse Lab Data below.', 'pwl-web-vitals-tracker' ),
					'labDataTitle'          => __( 'Diagnose performance issues (Lighthouse Lab Metrics)', 'pwl-web-vitals-tracker' ),
					'cruxAssessment'        => __( 'Core Web Vitals Assessment:', 'pwl-web-vitals-tracker' ),
					'cruxPassed'            => __( 'Passed', 'pwl-web-vitals-tracker' ),
					'cruxNeedsImprovement'  => __( 'Failed — Needs Improvement', 'pwl-web-vitals-tracker' ),
					'cruxFailed'            => __( 'Failed', 'pwl-web-vitals-tracker' ),
					'cruxAssessmentTooltip' => __( 'Based on 28-day real-user CrUX field data. All Core Web Vitals (LCP, INP, CLS) must be Good to pass, separate from the simulated Lighthouse Performance score.', 'pwl-web-vitals-tracker' ),
					'opportunitiesTitle'    => __( 'Opportunities & Diagnostics', 'pwl-web-vitals-tracker' ),
					'passedAuditsTitle'     => __( 'Passed Audits', 'pwl-web-vitals-tracker' ),
					'notApplicableTitle'    => __( 'Not Applicable & Manual Audits', 'pwl-web-vitals-tracker' ),
					'environmentTitle'      => __( 'Analysis Environment & Metadata', 'pwl-web-vitals-tracker' ),
					'allAuditsPassed'       => __( 'No failed audits or opportunities found in this category.', 'pwl-web-vitals-tracker' ),
					'potentialSavings'      => __( 'Est. savings:', 'pwl-web-vitals-tracker' ),
					'finalScreenshot'       => __( 'Final Page Screenshot', 'pwl-web-vitals-tracker' ),
					/* translators: 1: displayed item count, 2: total item count */
					'showingFirstRows'      => __( 'Showing first %1$d of %2$d items.', 'pwl-web-vitals-tracker' ),
					'good'                  => __( 'Good', 'pwl-web-vitals-tracker' ),
					'needsImprovement'      => __( 'Needs Improvement', 'pwl-web-vitals-tracker' ),
					'poor'                  => __( 'Poor', 'pwl-web-vitals-tracker' ),
					'unknown'               => __( 'N/A', 'pwl-web-vitals-tracker' ),
					'cachedBadge'           => __( 'Cached', 'pwl-web-vitals-tracker' ),
					'liveBadge'             => __( 'Live', 'pwl-web-vitals-tracker' ),
					'checkedAt'             => __( 'Checked:', 'pwl-web-vitals-tracker' ),
					'lastChecked'           => __( 'Last checked:', 'pwl-web-vitals-tracker' ),
					'recheck'               => __( 'Re-check (Bypass Cache)', 'pwl-web-vitals-tracker' ),
					'scoreScaleLabel'       => __( 'Score Scale:', 'pwl-web-vitals-tracker' ),
					'scorePassLabel'        => __( '90–100 Pass (Good)', 'pwl-web-vitals-tracker' ),
					'scoreWarnLabel'        => __( '50–89 Needs Improvement', 'pwl-web-vitals-tracker' ),
					'scoreFailLabel'        => __( '0–49 Fail (Poor)', 'pwl-web-vitals-tracker' ),
					'perfWeightPrefix'      => __( 'Performance Score Weight:', 'pwl-web-vitals-tracker' ),
					'passLabel'             => __( 'Pass:', 'pwl-web-vitals-tracker' ),
					'needsImpLabel'         => __( 'Needs Imp:', 'pwl-web-vitals-tracker' ),
					'failLabel'             => __( 'Fail:', 'pwl-web-vitals-tracker' ),
					'scoringGuideTitle'     => __( 'Scoring Guide & Component Weightage', 'pwl-web-vitals-tracker' ),
					'scoringGuideSummary'   => __( 'Global Category Scores (Performance, Accessibility, Best Practices, SEO): 90–100 = Pass (Good), 50–89 = Needs Improvement, 0–49 = Fail (Poor).', 'pwl-web-vitals-tracker' ),
					'colComponent'          => __( 'Component / Metric', 'pwl-web-vitals-tracker' ),
					'colPerfWeight'         => __( 'Performance Weight', 'pwl-web-vitals-tracker' ),
					'colPass'               => __( 'Pass (Good)', 'pwl-web-vitals-tracker' ),
					'colNeedsImp'           => __( 'Needs Improvement', 'pwl-web-vitals-tracker' ),
					'colFail'               => __( 'Fail (Poor)', 'pwl-web-vitals-tracker' ),
					'fieldDiagnostic'       => __( 'Field / Diagnostic', 'pwl-web-vitals-tracker' ),
					'failedWarningsOnly'    => __( 'Failed & Warnings Only', 'pwl-web-vitals-tracker' ),
					'expandAll'             => __( 'Expand All', 'pwl-web-vitals-tracker' ),
					'collapseAll'           => __( 'Collapse All', 'pwl-web-vitals-tracker' ),
					'searchAudits'          => __( 'Filter audits...', 'pwl-web-vitals-tracker' ),
					'copySummary'           => __( 'Copy Summary', 'pwl-web-vitals-tracker' ),
					'copiedSummary'         => __( 'Copied!', 'pwl-web-vitals-tracker' ),
					'backToTop'             => __( 'Back to Top', 'pwl-web-vitals-tracker' ),
					'viewFullReport'        => __( 'Open on PageSpeed Insights', 'pwl-web-vitals-tracker' ),
					'checkDefaultLabel'     => __( 'Check Core Web Vitals', 'pwl-web-vitals-tracker' ),
					'viewPreviousReport'    => __( 'View previous report', 'pwl-web-vitals-tracker' ),
					'loadingSaved'          => __( 'Loading saved report...', 'pwl-web-vitals-tracker' ),
					'mobile'                => __( 'Mobile', 'pwl-web-vitals-tracker' ),
					'desktop'               => __( 'Desktop', 'pwl-web-vitals-tracker' ),
					'closeModal'            => __( 'Close modal', 'pwl-web-vitals-tracker' ),
					'panelTitle'            => __( 'PWL Web Vitals Tracker', 'pwl-web-vitals-tracker' ),
					'unpublishedShort'      => __( 'Publish to check', 'pwl-web-vitals-tracker' ),
				),
			)
		);

		if ( $is_post_editor_screen && $this->is_block_editor_active() ) {
			wp_enqueue_script(
				'pwl-wvt-block-editor',
				PWL_WVT_PLUGIN_URL . 'assets/js/block-editor.js',
				array( 'pwl-wvt-admin', 'wp-plugins', 'wp-element', 'wp-components', 'wp-data', 'wp-edit-post', 'wp-editor' ),
				(string) filemtime( PWL_WVT_PLUGIN_DIR . 'assets/js/block-editor.js' ),
				true
			);
		}
	}

	/**
	 * Determines whether assets should load on the current post listing screen.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Plugin settings.
	 * @return bool
	 */
	private function should_load_on_post_listing_screen( array $settings ) {
		if ( empty( $settings['listing_placements'] ) || empty( $settings['post_types'] ) ) {
			return false;
		}

		$screen = get_current_screen();
		return $screen && ! empty( $screen->post_type ) && in_array( $screen->post_type, $settings['post_types'], true );
	}

	/**
	 * Determines whether assets should load on the current taxonomy listing screen.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Plugin settings.
	 * @return bool
	 */
	private function should_load_on_term_listing_screen( array $settings ) {
		if ( empty( $settings['listing_placements'] ) || empty( $settings['taxonomies'] ) ) {
			return false;
		}

		$screen = get_current_screen();
		return $screen && ! empty( $screen->taxonomy ) && in_array( $screen->taxonomy, $settings['taxonomies'], true );
	}

	/**
	 * Determines whether assets should load on the current post editing screen.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Plugin settings.
	 * @return bool
	 */
	private function should_load_on_post_editor_screen( array $settings ) {
		if ( ( empty( $settings['editor_placements'] ) && empty( $settings['history_metabox'] ) ) || empty( $settings['post_types'] ) ) {
			return false;
		}

		$screen = get_current_screen();
		return $screen && ! empty( $screen->post_type ) && in_array( $screen->post_type, $settings['post_types'], true );
	}

	/**
	 * Determines whether assets should load on the current taxonomy term editing screen.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Plugin settings.
	 * @return bool
	 */
	private function should_load_on_term_editor_screen( array $settings ) {
		if ( empty( $settings['editor_placements'] ) || empty( $settings['taxonomies'] ) ) {
			return false;
		}

		$screen = get_current_screen();
		return $screen && ! empty( $screen->taxonomy ) && in_array( $screen->taxonomy, $settings['taxonomies'], true );
	}

	/**
	 * Checks whether the current screen is using the Block Editor.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	private function is_block_editor_active() {
		$screen = get_current_screen();
		return $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor();
	}

	/**
	 * Adds check and view links to post/page row actions on listing screens.
	 *
	 * @since 1.0.0
	 *
	 * @param array   $actions Existing row action links.
	 * @param WP_Post $post    Current post object.
	 * @return array Modified row actions.
	 */
	public function add_row_action( $actions, $post ) {
		if ( ! $post instanceof WP_Post ) {
			return $actions;
		}

		$settings = $this->settings->get_settings();
		if (
			! in_array( 'row_actions', $settings['listing_placements'], true )
			|| ! in_array( $post->post_type, $settings['post_types'], true )
			|| ! current_user_can( 'edit_post', $post->ID )
		) {
			return $actions;
		}

		$is_published = ( 'publish' === $post->post_status );
		$permalink    = PWL_WVT_API::prepare_target_url( get_permalink( $post->ID ) );
		$title        = get_the_title( $post->ID );

		return $this->append_row_action_links(
			$actions,
			'post',
			$post->ID,
			$title ? $title : __( '(no title)', 'pwl-web-vitals-tracker' ),
			$permalink ? $permalink : '',
			$is_published,
			$settings
		);
	}

	/**
	 * Adds check and view links to taxonomy term row actions on edit-tags.php.
	 *
	 * @since 1.0.0
	 *
	 * @param array   $actions Existing row action links.
	 * @param WP_Term $term    Current term object.
	 * @return array Modified row actions.
	 */
	public function add_term_row_action( $actions, $term ) {
		if ( ! $term instanceof WP_Term ) {
			return $actions;
		}

		$settings = $this->settings->get_settings();
		if (
			! in_array( 'row_actions', $settings['listing_placements'], true )
			|| ! in_array( $term->taxonomy, $settings['taxonomies'], true )
			|| ! current_user_can( 'edit_term', $term->term_id )
		) {
			return $actions;
		}

		$term_link = get_term_link( $term );
		if ( is_wp_error( $term_link ) ) {
			return $actions;
		}

		$permalink = PWL_WVT_API::prepare_target_url( $term_link );

		return $this->append_row_action_links(
			$actions,
			'term',
			$term->term_id,
			$term->name ? $term->name : __( '(no title)', 'pwl-web-vitals-tracker' ),
			$permalink,
			true,
			$settings
		);
	}

	/**
	 * Appends Check CWV and View CWV Report row action links for a post or term.
	 *
	 * @since 1.0.0
	 *
	 * @param array  $actions      Existing row actions.
	 * @param string $object_type  'post' or 'term'.
	 * @param int    $object_id    Post ID or Term ID.
	 * @param string $title        Item title.
	 * @param string $permalink    Target URL.
	 * @param bool   $is_published Whether item URL is live.
	 * @param array  $settings     Plugin settings.
	 * @return array Modified row actions.
	 */
	private function append_row_action_links( array $actions, $object_type, $object_id, $title, $permalink, $is_published, array $settings ) {
		$has_saved = $this->has_saved_full_report( $object_type, $object_id );

		$check_label = '' !== $settings['button_label']
			? $settings['button_label']
			: __( 'Check Core Web Vitals', 'pwl-web-vitals-tracker' );

		$view_label = '' !== $settings['view_button_label']
			? $settings['view_button_label']
			: __( 'View CWV Report', 'pwl-web-vitals-tracker' );

		$actions['pwl_wvt_check'] = sprintf(
			'<a href="#" class="pwl-wvt-trigger" data-object-type="%1$s" data-object-id="%2$d" data-post-title="%3$s" data-post-url="%4$s" data-published="%5$s">%6$s</a>',
			esc_attr( $object_type ),
			absint( $object_id ),
			esc_attr( $title ),
			esc_url( $permalink ),
			$is_published ? '1' : '0',
			esc_html( $check_label )
		);

		if ( $has_saved ) {
			$actions['pwl_wvt_view'] = sprintf(
				'<a href="#" class="pwl-wvt-view-trigger" data-object-type="%1$s" data-object-id="%2$d" data-post-title="%3$s" data-post-url="%4$s" data-published="%5$s">%6$s</a>',
				esc_attr( $object_type ),
				absint( $object_id ),
				esc_attr( $title ),
				esc_url( $permalink ),
				$is_published ? '1' : '0',
				esc_html( $view_label )
			);
		}

		return $actions;
	}

	/**
	 * Inserts the Core Web Vitals column into post or taxonomy list table columns.
	 *
	 * @since 1.0.0
	 *
	 * @param array $columns Existing list table columns.
	 * @return array Modified columns.
	 */
	public function add_cwv_column( $columns ) {
		$columns['pwl_wvt'] = __( 'Core Web Vitals', 'pwl-web-vitals-tracker' );
		return $columns;
	}

	/**
	 * Renders CWV status filter and Mobile/Desktop score sort dropdowns on post list tables.
	 *
	 * @since 1.0.0
	 *
	 * @param string $post_type Current post type slug.
	 */
	public function render_listing_filters( $post_type ) {
		$settings = $this->settings->get_settings();
		if ( empty( $settings['post_types'] ) || ! in_array( $post_type, $settings['post_types'], true ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current_filter = isset( $_GET['pwl_wvt_filter'] ) ? sanitize_text_field( wp_unslash( $_GET['pwl_wvt_filter'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current_sort = isset( $_GET['pwl_wvt_sort'] ) ? sanitize_key( wp_unslash( $_GET['pwl_wvt_sort'] ) ) : '';
		?>
		<label for="pwl-wvt-filter-select" class="screen-reader-text"><?php esc_html_e( 'Filter by Core Web Vitals status', 'pwl-web-vitals-tracker' ); ?></label>
		<select name="pwl_wvt_filter" id="pwl-wvt-filter-select">
			<option value=""><?php esc_html_e( 'All CWV Statuses', 'pwl-web-vitals-tracker' ); ?></option>
			<optgroup label="<?php esc_attr_e( 'Mobile Performance', 'pwl-web-vitals-tracker' ); ?>">
				<option value="mobile_good" <?php selected( $current_filter, 'mobile_good' ); ?>><?php esc_html_e( 'Mobile: Good (90–100)', 'pwl-web-vitals-tracker' ); ?></option>
				<option value="mobile_needs-improvement" <?php selected( $current_filter, 'mobile_needs-improvement' ); ?>><?php esc_html_e( 'Mobile: Needs Improvement (50–89)', 'pwl-web-vitals-tracker' ); ?></option>
				<option value="mobile_poor" <?php selected( $current_filter, 'mobile_poor' ); ?>><?php esc_html_e( 'Mobile: Poor (0–49)', 'pwl-web-vitals-tracker' ); ?></option>
				<option value="mobile_unchecked" <?php selected( $current_filter, 'mobile_unchecked' ); ?>><?php esc_html_e( 'Mobile: Not Checked', 'pwl-web-vitals-tracker' ); ?></option>
			</optgroup>
			<optgroup label="<?php esc_attr_e( 'Desktop Performance', 'pwl-web-vitals-tracker' ); ?>">
				<option value="desktop_good" <?php selected( $current_filter, 'desktop_good' ); ?>><?php esc_html_e( 'Desktop: Good (90–100)', 'pwl-web-vitals-tracker' ); ?></option>
				<option value="desktop_needs-improvement" <?php selected( $current_filter, 'desktop_needs-improvement' ); ?>><?php esc_html_e( 'Desktop: Needs Improvement (50–89)', 'pwl-web-vitals-tracker' ); ?></option>
				<option value="desktop_poor" <?php selected( $current_filter, 'desktop_poor' ); ?>><?php esc_html_e( 'Desktop: Poor (0–49)', 'pwl-web-vitals-tracker' ); ?></option>
				<option value="desktop_unchecked" <?php selected( $current_filter, 'desktop_unchecked' ); ?>><?php esc_html_e( 'Desktop: Not Checked', 'pwl-web-vitals-tracker' ); ?></option>
			</optgroup>
		</select>

		<label for="pwl-wvt-sort-select" class="screen-reader-text"><?php esc_html_e( 'Sort by Core Web Vitals score', 'pwl-web-vitals-tracker' ); ?></label>
		<select name="pwl_wvt_sort" id="pwl-wvt-sort-select">
			<option value=""><?php esc_html_e( 'Sort CWV Score', 'pwl-web-vitals-tracker' ); ?></option>
			<option value="mobile_asc" <?php selected( $current_sort, 'mobile_asc' ); ?>><?php esc_html_e( 'Mobile: Slowest First', 'pwl-web-vitals-tracker' ); ?></option>
			<option value="mobile_desc" <?php selected( $current_sort, 'mobile_desc' ); ?>><?php esc_html_e( 'Mobile: Fastest First', 'pwl-web-vitals-tracker' ); ?></option>
			<option value="desktop_asc" <?php selected( $current_sort, 'desktop_asc' ); ?>><?php esc_html_e( 'Desktop: Slowest First', 'pwl-web-vitals-tracker' ); ?></option>
			<option value="desktop_desc" <?php selected( $current_sort, 'desktop_desc' ); ?>><?php esc_html_e( 'Desktop: Fastest First', 'pwl-web-vitals-tracker' ); ?></option>
		</select>
		<?php
	}

	/**
	 * Applies CWV status filtering and Mobile/Desktop Performance score sorting on admin post queries.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Query $query Main admin query.
	 */
	public function apply_listing_filter_and_sort( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		global $pagenow;
		if ( 'edit.php' !== $pagenow ) {
			return;
		}

		$settings  = $this->settings->get_settings();
		$post_type = $query->get( 'post_type' );
		if ( empty( $post_type ) ) {
			$post_type = 'post';
		}
		if ( ! is_string( $post_type ) || empty( $settings['post_types'] ) || ! in_array( $post_type, $settings['post_types'], true ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filter_val = isset( $_GET['pwl_wvt_filter'] ) ? sanitize_text_field( wp_unslash( $_GET['pwl_wvt_filter'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sort_val = isset( $_GET['pwl_wvt_sort'] ) ? sanitize_key( wp_unslash( $_GET['pwl_wvt_sort'] ) ) : '';

		if (
			preg_match( '/^(mobile|desktop)_(good|needs-improvement|poor|unchecked)$/', $filter_val )
			|| preg_match( '/^(mobile|desktop)_(asc|desc)$/', $sort_val )
		) {
			$query->set( 'pwl_wvt_filter_val', $filter_val );
			$query->set( 'pwl_wvt_sort_val', $sort_val );
			add_filter( 'posts_clauses', array( $this, 'filter_listing_posts_clauses' ), 10, 2 );
		}
	}

	/**
	 * Joins pwl_wvt_results on admin post list queries for CWV status filtering and score sorting.
	 *
	 * @since 1.1.0
	 *
	 * @param array    $clauses SQL query clauses.
	 * @param WP_Query $query   Current WP_Query instance.
	 * @return array Modified SQL clauses.
	 */
	public function filter_listing_posts_clauses( array $clauses, $query ) {
		if ( ! $query->is_main_query() ) {
			return $clauses;
		}

		remove_filter( 'posts_clauses', array( $this, 'filter_listing_posts_clauses' ), 10 );

		global $wpdb;
		$filter_val = (string) $query->get( 'pwl_wvt_filter_val' );
		$sort_val   = (string) $query->get( 'pwl_wvt_sort_val' );

		if ( preg_match( '/^(mobile|desktop)_(good|needs-improvement|poor|unchecked)$/', $filter_val, $matches ) ) {
			$strategy = $matches[1];
			$status   = $matches[2];
			$clauses['join'] .= $wpdb->prepare(
				" LEFT JOIN {$wpdb->prefix}pwl_wvt_results AS pwl_wvt_f ON ( pwl_wvt_f.object_type = 'post' AND pwl_wvt_f.post_id = {$wpdb->posts}.ID AND pwl_wvt_f.strategy = %s )",
				$strategy
			);
			if ( 'unchecked' === $status ) {
				$clauses['where'] .= ' AND pwl_wvt_f.id IS NULL';
			} else {
				$clauses['where'] .= $wpdb->prepare( ' AND pwl_wvt_f.performance_status = %s', $status );
			}
		}

		if ( preg_match( '/^(mobile|desktop)_(asc|desc)$/', $sort_val, $sort_matches ) ) {
			$sort_strategy     = $sort_matches[1];
			$sort_dir          = ( 'desc' === $sort_matches[2] ) ? 'DESC' : 'ASC';
			$clauses['join']  .= $wpdb->prepare(
				" INNER JOIN {$wpdb->prefix}pwl_wvt_results AS pwl_wvt_s ON ( pwl_wvt_s.object_type = 'post' AND pwl_wvt_s.post_id = {$wpdb->posts}.ID AND pwl_wvt_s.strategy = %s )",
				$sort_strategy
			);
			$clauses['orderby'] = "pwl_wvt_s.performance_score {$sort_dir}, {$wpdb->posts}.post_date DESC";
		}

		return $clauses;
	}

	/**
	 * Renders the Core Web Vitals column cell content for a post row.
	 *
	 * @since 1.0.0
	 *
	 * @param string $column_name Column identifier.
	 * @param int    $post_id     Post ID.
	 */
	public function render_cwv_column( $column_name, $post_id ) {
		if ( 'pwl_wvt' !== $column_name || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$post         = get_post( $post_id );
		$is_published = $post && ( 'publish' === $post->post_status );
		$permalink    = PWL_WVT_API::prepare_target_url( get_permalink( $post_id ) );
		$title        = get_the_title( $post_id );

		$this->render_column_cell_html(
			'post',
			$post_id,
			$title ? $title : __( '(no title)', 'pwl-web-vitals-tracker' ),
			$permalink ? $permalink : '',
			$is_published
		);
	}

	/**
	 * Renders the Core Web Vitals column cell content for a taxonomy term row.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content     Existing column HTML.
	 * @param string $column_name Column identifier.
	 * @param int    $term_id     Term ID.
	 * @return string Filtered column HTML.
	 */
	public function render_term_cwv_column( $content, $column_name, $term_id ) {
		if ( 'pwl_wvt' !== $column_name || ! current_user_can( 'edit_term', $term_id ) ) {
			return $content;
		}

		$term = get_term( $term_id );
		if ( ! $term instanceof WP_Term ) {
			return $content;
		}

		$term_link = get_term_link( $term );
		$permalink = ! is_wp_error( $term_link ) ? PWL_WVT_API::prepare_target_url( $term_link ) : '';

		ob_start();
		$this->render_column_cell_html(
			'term',
			$term_id,
			$term->name ? $term->name : __( '(no title)', 'pwl-web-vitals-tracker' ),
			$permalink,
			! empty( $permalink )
		);
		return $content . ob_get_clean();
	}

	/**
	 * Shared renderer for post and taxonomy list table column cells.
	 *
	 * @since 1.0.0
	 *
	 * @param string $object_type  'post' or 'term'.
	 * @param int    $object_id    Post ID or Term ID.
	 * @param string $title        Item title.
	 * @param string $permalink    Target URL.
	 * @param bool   $is_published Whether item URL is live.
	 */
	private function render_column_cell_html( $object_type, $object_id, $title, $permalink, $is_published ) {
		$settings      = $this->settings->get_settings();
		$summaries     = $this->get_saved_object_summaries( $object_type, $object_id );
		$has_saved     = ! empty( $summaries ) || $this->has_saved_full_report( $object_type, $object_id );
		$show_view_btn = empty( $settings['summary_categories'] );
		$cell_key      = $object_type . '-' . absint( $object_id );
		?>
		<div class="pwl-wvt-column-cell" data-pwl-wvt-cell="<?php echo esc_attr( $cell_key ); ?>">
			<div class="pwl-wvt-column-main">
				<?php $this->render_compact_score_badges( $object_type, $object_id, $summaries, $settings ); ?>
				<div class="pwl-wvt-action-icons">
					<?php $this->render_check_button( $object_type, $object_id, $title, $permalink, $is_published, $has_saved, $settings, 'button button-small' ); ?>
					<?php if ( $show_view_btn ) : ?>
						<?php $this->render_view_button( $object_type, $object_id, $title, $permalink, $is_published, $has_saved, $settings, 'button button-small' ); ?>
					<?php endif; ?>
				</div>
			</div>
			<?php $this->render_last_checked_note( $object_type, $object_id, $settings, $summaries ); ?>
			<?php if ( ! $is_published ) : ?>
				<span class="pwl-wvt-muted-note"><?php esc_html_e( 'Publish to check', 'pwl-web-vitals-tracker' ); ?></span>
			<?php elseif ( empty( $summaries ) ) : ?>
				<span class="pwl-wvt-muted-note pwl-wvt-empty-note"><?php esc_html_e( 'Not checked yet', 'pwl-web-vitals-tracker' ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Renders Core Web Vitals scores and buttons directly below the Classic Editor URL / Permalink field.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Post $post Current post object.
	 */
	public function render_below_url_box( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$settings = $this->settings->get_settings();
		if (
			! in_array( 'below_url', $settings['editor_placements'], true )
			|| ! in_array( $post->post_type, $settings['post_types'], true )
			|| ! current_user_can( 'edit_post', $post->ID )
		) {
			return;
		}

		$is_published = ( 'publish' === $post->post_status );
		$permalink    = PWL_WVT_API::prepare_target_url( get_permalink( $post->ID ) );
		$title        = get_the_title( $post->ID );

		$this->render_below_url_bar_html(
			'post',
			$post->ID,
			$title ? $title : __( '(no title)', 'pwl-web-vitals-tracker' ),
			$permalink ? $permalink : '',
			$is_published,
			$settings
		);
	}

	/**
	 * Renders Core Web Vitals scores and buttons at the top of the taxonomy term edit form (near Name/Slug/URL).
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Term $term     Current term object.
	 * @param string  $taxonomy Taxonomy slug.
	 */
	public function render_term_below_url_box( $term, $taxonomy ) {
		if ( ! $term instanceof WP_Term ) {
			return;
		}

		$settings = $this->settings->get_settings();
		if (
			! in_array( 'below_url', $settings['editor_placements'], true )
			|| ! in_array( $taxonomy, $settings['taxonomies'], true )
			|| ! current_user_can( 'edit_term', $term->term_id )
		) {
			return;
		}

		$term_link = get_term_link( $term );
		$permalink = ! is_wp_error( $term_link ) ? PWL_WVT_API::prepare_target_url( $term_link ) : '';

		$this->render_below_url_bar_html(
			'term',
			$term->term_id,
			$term->name ? $term->name : __( '(no title)', 'pwl-web-vitals-tracker' ),
			$permalink,
			! empty( $permalink ),
			$settings
		);
	}

	/**
	 * Shared renderer for the Below URL / Top-of-Form Core Web Vitals bar on posts and terms.
	 *
	 * @since 1.0.0
	 *
	 * @param string $object_type  'post' or 'term'.
	 * @param int    $object_id    Post ID or Term ID.
	 * @param string $title        Item title.
	 * @param string $permalink    Target URL.
	 * @param bool   $is_published Whether item URL is live.
	 * @param array  $settings     Plugin settings.
	 */
	private function render_below_url_bar_html( $object_type, $object_id, $title, $permalink, $is_published, array $settings ) {
		$summaries = $this->get_saved_object_summaries( $object_type, $object_id );
		$has_saved = $this->has_saved_full_report( $object_type, $object_id );
		$cell_key  = $object_type . '-' . absint( $object_id );
		?>
		<div class="pwl-wvt-permalink-bar" data-pwl-wvt-cell="<?php echo esc_attr( $cell_key ); ?>">
			<span class="pwl-wvt-permalink-label">
				<span class="dashicons dashicons-performance" aria-hidden="true"></span>
				<strong><?php esc_html_e( 'Core Web Vitals:', 'pwl-web-vitals-tracker' ); ?></strong>
			</span>
			<?php $this->render_compact_score_badges( $object_type, $object_id ); ?>
			<?php if ( empty( $summaries ) ) : ?>
				<span class="pwl-wvt-muted-note pwl-wvt-empty-note"><?php esc_html_e( 'Not checked yet', 'pwl-web-vitals-tracker' ); ?></span>
			<?php endif; ?>
			<div class="pwl-wvt-action-icons">
				<?php $this->render_check_button( $object_type, $object_id, $title, $permalink, $is_published, $has_saved, $settings, 'button button-small' ); ?>
				<?php if ( empty( $settings['summary_categories'] ) ) : ?>
					<?php $this->render_view_button( $object_type, $object_id, $title, $permalink, $is_published, $has_saved, $settings, 'button button-small' ); ?>
				<?php endif; ?>
			</div>
			<?php $this->render_last_checked_note( $object_type, $object_id, $settings, $summaries ); ?>
			<?php if ( 'term' === $object_type && ! empty( $permalink ) ) : ?>
				<span class="pwl-wvt-muted-note">
					<a href="<?php echo esc_url( $permalink ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $permalink ); ?></a>
				</span>
			<?php elseif ( ! $is_published ) : ?>
				<span class="pwl-wvt-muted-note"><?php esc_html_e( 'Publish to inspect live URL.', 'pwl-web-vitals-tracker' ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Renders Core Web Vitals scores and buttons inside the Publish box directly above the Update / Publish button.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Post $post Current post object.
	 */
	public function render_above_update_box( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$settings = $this->settings->get_settings();
		if (
			! in_array( 'above_update', $settings['editor_placements'], true )
			|| ! in_array( $post->post_type, $settings['post_types'], true )
			|| ! current_user_can( 'edit_post', $post->ID )
		) {
			return;
		}

		$is_published = ( 'publish' === $post->post_status );
		$permalink    = PWL_WVT_API::prepare_target_url( get_permalink( $post->ID ) );
		$title        = get_the_title( $post->ID );
		$has_saved    = $this->has_saved_full_report( 'post', $post->ID );
		$cell_key     = 'post-' . absint( $post->ID );
		?>
		<div class="misc-pub-section pwl-wvt-submitbox-section" data-pwl-wvt-cell="<?php echo esc_attr( $cell_key ); ?>">
			<div class="pwl-wvt-submitbox-header">
				<span class="dashicons dashicons-performance" aria-hidden="true"></span>
				<strong><?php esc_html_e( 'Core Web Vitals:', 'pwl-web-vitals-tracker' ); ?></strong>
				<?php $this->render_compact_score_badges( 'post', $post->ID ); ?>
			</div>
			<?php $this->render_last_checked_note( 'post', $post->ID, $settings ); ?>
			<div class="pwl-wvt-submitbox-actions pwl-wvt-action-icons">
				<?php $this->render_check_button( 'post', $post->ID, $title ? $title : __( '(no title)', 'pwl-web-vitals-tracker' ), $permalink ? $permalink : '', $is_published, $has_saved, $settings, 'button button-secondary' ); ?>
				<?php if ( empty( $settings['summary_categories'] ) ) : ?>
					<?php $this->render_view_button( 'post', $post->ID, $title ? $title : __( '(no title)', 'pwl-web-vitals-tracker' ), $permalink ? $permalink : '', $is_published, $has_saved, $settings, 'button button-secondary' ); ?>
				<?php endif; ?>
				<?php if ( ! $is_published ) : ?>
					<p class="description"><?php esc_html_e( 'Publish to inspect live URL.', 'pwl-web-vitals-tracker' ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders Core Web Vitals scores and buttons directly above the Update button on taxonomy term edit screens.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Term $term     Current term object.
	 * @param string  $taxonomy Taxonomy slug.
	 */
	public function render_term_above_update_box( $term, $taxonomy ) {
		if ( ! $term instanceof WP_Term ) {
			return;
		}

		$settings = $this->settings->get_settings();
		if (
			! in_array( 'above_update', $settings['editor_placements'], true )
			|| ! in_array( $taxonomy, $settings['taxonomies'], true )
			|| ! current_user_can( 'edit_term', $term->term_id )
		) {
			return;
		}

		$term_link = get_term_link( $term );
		$permalink = ! is_wp_error( $term_link ) ? PWL_WVT_API::prepare_target_url( $term_link ) : '';
		$title     = $term->name ? $term->name : __( '(no title)', 'pwl-web-vitals-tracker' );
		$summaries = $this->get_saved_object_summaries( 'term', $term->term_id );
		$has_saved = $this->has_saved_full_report( 'term', $term->term_id );
		$cell_key  = 'term-' . absint( $term->term_id );
		?>
		<div class="pwl-wvt-term-above-update" data-pwl-wvt-cell="<?php echo esc_attr( $cell_key ); ?>">
			<div class="pwl-wvt-submitbox-header">
				<span class="dashicons dashicons-performance" aria-hidden="true"></span>
				<strong><?php esc_html_e( 'Core Web Vitals:', 'pwl-web-vitals-tracker' ); ?></strong>
				<?php $this->render_compact_score_badges( 'term', $term->term_id ); ?>
				<?php if ( empty( $summaries ) ) : ?>
					<span class="pwl-wvt-muted-note pwl-wvt-empty-note"><?php esc_html_e( 'Not checked yet', 'pwl-web-vitals-tracker' ); ?></span>
				<?php endif; ?>
			</div>
			<div class="pwl-wvt-action-icons">
				<?php $this->render_check_button( 'term', $term->term_id, $title, $permalink, ! empty( $permalink ), $has_saved, $settings, 'button button-secondary' ); ?>
				<?php if ( empty( $settings['summary_categories'] ) ) : ?>
					<?php $this->render_view_button( 'term', $term->term_id, $title, $permalink, ! empty( $permalink ), $has_saved, $settings, 'button button-secondary' ); ?>
				<?php endif; ?>
			</div>
			<?php $this->render_last_checked_note( 'term', $term->term_id, $settings, $summaries ); ?>
		</div>
		<?php
	}

	/**
	 * Renders the Check / Refresh button (icon-only if label is empty, icon + text if configured).
	 *
	 * @since 1.0.0
	 *
	 * @param string $object_type  'post' or 'term'.
	 * @param int    $object_id    Post ID or Term ID.
	 * @param string $title        Item title.
	 * @param string $permalink    Target URL.
	 * @param bool   $is_published Whether the URL is live.
	 * @param bool   $has_saved    Whether saved results exist.
	 * @param array  $settings     Plugin settings.
	 * @param string $base_class   Base WordPress button classes.
	 */
	private function render_check_button( $object_type, $object_id, $title, $permalink, $is_published, $has_saved, array $settings, $base_class ) {
		$label         = isset( $settings['button_label'] ) ? (string) $settings['button_label'] : '';
		$fallback_text = $is_published
			? __( 'Check Core Web Vitals', 'pwl-web-vitals-tracker' )
			: __( 'Publish to check', 'pwl-web-vitals-tracker' );
		$this->render_action_button(
			array(
				'object_type'   => $object_type,
				'object_id'     => $object_id,
				'title'         => $title,
				'permalink'     => $permalink,
				'is_published'  => $is_published,
				'label'         => $label,
				'fallback_text' => $fallback_text,
				'icon_class'    => 'dashicons-update',
				'extra_class'   => $base_class . ' pwl-wvt-trigger',
				'force_refresh' => $has_saved,
				'hidden'        => false,
				'disabled'      => ! $is_published,
			)
		);
	}

	/**
	 * Renders the View report button (icon-only if label is empty, icon + text if configured).
	 *
	 * @since 1.0.0
	 *
	 * @param string $object_type  'post' or 'term'.
	 * @param int    $object_id    Post ID or Term ID.
	 * @param string $title        Item title.
	 * @param string $permalink    Target URL.
	 * @param bool   $is_published Whether the URL is live.
	 * @param bool   $has_saved    Whether saved results exist.
	 * @param array  $settings     Plugin settings.
	 * @param string $base_class   Base WordPress button classes.
	 */
	private function render_view_button( $object_type, $object_id, $title, $permalink, $is_published, $has_saved, array $settings, $base_class ) {
		$label = isset( $settings['view_button_label'] ) ? (string) $settings['view_button_label'] : '';
		$this->render_action_button(
			array(
				'object_type'   => $object_type,
				'object_id'     => $object_id,
				'title'         => $title,
				'permalink'     => $permalink,
				'is_published'  => $is_published,
				'label'         => $label,
				'fallback_text' => __( 'View previous report', 'pwl-web-vitals-tracker' ),
				'icon_class'    => 'dashicons-visibility',
				'extra_class'   => $base_class . ' pwl-wvt-view-trigger',
				'force_refresh' => false,
				'hidden'        => ! $has_saved,
			)
		);
	}

	/**
	 * Shared renderer for Check and View action buttons.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args Button configuration arguments.
	 */
	private function render_action_button( array $args ) {
		$has_text    = '' !== $args['label'];
		$aria_label  = $has_text ? $args['label'] : $args['fallback_text'];
		$btn_classes = $args['extra_class'] . ( $has_text ? ' pwl-wvt-labeled-btn' : ' pwl-wvt-icon-btn' );
		?>
		<button
			type="button"
			class="<?php echo esc_attr( $btn_classes ); ?>"
			data-object-type="<?php echo esc_attr( $args['object_type'] ); ?>"
			data-object-id="<?php echo esc_attr( $args['object_id'] ); ?>"
			data-post-title="<?php echo esc_attr( $args['title'] ? $args['title'] : __( '(no title)', 'pwl-web-vitals-tracker' ) ); ?>"
			data-post-url="<?php echo esc_url( $args['permalink'] ? $args['permalink'] : '' ); ?>"
			data-published="<?php echo $args['is_published'] ? '1' : '0'; ?>"
			<?php if ( ! empty( $args['force_refresh'] ) ) : ?>
				data-force-refresh="1"
			<?php endif; ?>
			title="<?php echo esc_attr( $aria_label ); ?>"
			aria-label="<?php echo esc_attr( $aria_label ); ?>"
			<?php echo ! empty( $args['disabled'] ) ? 'disabled' : ''; ?>
			<?php echo ! empty( $args['hidden'] ) ? 'hidden' : ''; ?>
		>
			<span class="dashicons <?php echo esc_attr( $args['icon_class'] ); ?>" aria-hidden="true"></span>
			<?php if ( $has_text ) : ?>
				<span class="pwl-wvt-btn-text"><?php echo esc_html( $args['label'] ); ?></span>
			<?php else : ?>
				<span class="screen-reader-text"><?php echo esc_html( $aria_label ); ?></span>
			<?php endif; ?>
		</button>
		<?php
	}

	/**
	 * Checks whether any saved PageSpeed report or summary exists for a post or term.
	 *
	 * @since 1.0.0
	 *
	 * @param string $object_type 'post' or 'term'.
	 * @param int    $object_id   Post ID or Term ID.
	 * @return bool
	 */
	private function has_saved_full_report( $object_type, $object_id ) {
		return PWL_WVT_History::has_saved_result( $object_type, $object_id );
	}

	/**
	 * Renders the last checked timestamp note when enabled and available.
	 *
	 * @since 1.0.0
	 *
	 * @param string     $object_type 'post' or 'term'.
	 * @param int        $object_id   Post ID or Term ID.
	 * @param array      $settings    Plugin settings.
	 * @param array|null $summaries   Optional preloaded summaries.
	 */
	private function render_last_checked_note( $object_type, $object_id, array $settings, $summaries = null ) {
		if ( empty( $settings['show_last_checked'] ) ) {
			return;
		}

		if ( null === $summaries ) {
			$summaries = $this->get_saved_object_summaries( $object_type, $object_id );
		}

		$latest_time = $this->get_latest_checked_time( $summaries );
		if ( empty( $latest_time ) ) {
			return;
		}

		$cell_key = $object_type . '-' . absint( $object_id );
		?>
		<span class="pwl-wvt-muted-note pwl-wvt-last-checked" data-pwl-wvt-time="<?php echo esc_attr( $cell_key ); ?>">
			<?php
			printf(
				/* translators: %s: formatted check timestamp */
				esc_html__( 'Last checked: %s', 'pwl-web-vitals-tracker' ),
				esc_html( $latest_time )
			);
			?>
		</span>
		<?php
	}

	/**
	 * Renders compact score pills for all saved strategies (Mobile and Desktop).
	 *
	 * @since 1.0.0
	 *
	 * @param string $object_type 'post' or 'term'.
	 * @param int    $object_id   Post ID or Term ID.
	 */
	private function render_compact_score_badges( $object_type, $object_id, $summaries = null, $settings = null ) {
		if ( null === $settings ) {
			$settings = $this->settings->get_settings();
		}
		if ( null === $summaries ) {
			$summaries = $this->get_saved_object_summaries( $object_type, $object_id );
		}
		$cell_key = $object_type . '-' . absint( $object_id );
		self::render_summary_badges_markup( $cell_key, $summaries, $settings );
	}

	/**
	 * Renders compact score pills for a given cell key and summary map.
	 *
	 * @since 1.0.0
	 *
	 * @param string $cell_key  Cell identifier (e.g. 'post-12', 'url-<hash>').
	 * @param array  $summaries Saved summaries keyed by strategy.
	 * @param array  $settings  Plugin settings.
	 */
	public static function render_summary_badges_markup( $cell_key, array $summaries, array $settings ) {
		$summary_categories = (array) ( $settings['summary_categories'] ?? array( 'performance' ) );
		if ( empty( $summary_categories ) || empty( $summaries ) ) {
			return;
		}
		?>
		<div class="pwl-wvt-badges" data-pwl-wvt-badges="<?php echo esc_attr( $cell_key ); ?>">
			<?php
			foreach ( array( 'mobile', 'desktop' ) as $strategy_key ) {
				if ( isset( $summaries[ $strategy_key ] ) && is_array( $summaries[ $strategy_key ] ) ) {
					self::render_compact_score_badge( $summaries[ $strategy_key ], $summary_categories );
				}
			}
			?>
		</div>
		<?php
	}

	/**
	 * Renders a single compact score pill for a strategy summary using device icons.
	 *
	 * @since 1.0.0
	 *
	 * @param array    $summary            Saved CWV summary array.
	 * @param string[] $summary_categories Categories configured for inline badge display.
	 */
	private static function render_compact_score_badge( array $summary, array $summary_categories = array( 'performance' ) ) {
		if ( empty( $summary_categories ) ) {
			return;
		}

		$strategy_key = isset( $summary['strategy'] ) && 'desktop' === $summary['strategy'] ? 'desktop' : 'mobile';
		$strategy     = 'desktop' === $strategy_key
			? __( 'Desktop', 'pwl-web-vitals-tracker' )
			: __( 'Mobile', 'pwl-web-vitals-tracker' );
		$icon_class   = 'desktop' === $strategy_key ? 'dashicons-desktop' : 'dashicons-smartphone';

		$cat_scores   = isset( $summary['category_scores'] ) && is_array( $summary['category_scores'] ) ? $summary['category_scores'] : array();
		$cat_statuses = isset( $summary['category_statuses'] ) && is_array( $summary['category_statuses'] ) ? $summary['category_statuses'] : array();

		if ( empty( $cat_scores ) && isset( $summary['performance_score'] ) && null !== $summary['performance_score'] ) {
			$cat_scores['performance']   = (int) $summary['performance_score'];
			$cat_statuses['performance'] = $summary['performance_status'] ?? 'unknown';
		}

		$all_cats      = PWL_WVT_Settings::get_available_categories();
		$status_labels = array(
			'good'              => __( 'Good', 'pwl-web-vitals-tracker' ),
			'needs-improvement' => __( 'Needs Improvement', 'pwl-web-vitals-tracker' ),
			'poor'              => __( 'Poor', 'pwl-web-vitals-tracker' ),
		);
		$parts         = array();
		$full_parts    = array();
		$tooltip_lines = array( $strategy );
		$status        = 'unknown';

		foreach ( $summary_categories as $cat_key ) {
			if ( ! isset( $cat_scores[ $cat_key ] ) || null === $cat_scores[ $cat_key ] ) {
				continue;
			}
			if ( 'unknown' === $status ) {
				$status = sanitize_html_class( $cat_statuses[ $cat_key ] ?? 'unknown' );
			}
			$score_val    = absint( $cat_scores[ $cat_key ] );
			$full_label   = $all_cats[ $cat_key ]['label'] ?? $cat_key;
			$full_parts[] = $full_label . ' ' . $score_val;
			if ( 1 === count( $summary_categories ) && 'performance' === $cat_key ) {
				$parts[] = (string) $score_val;
			} else {
				$short   = $all_cats[ $cat_key ]['short'] ?? $cat_key;
				$parts[] = $short . ' ' . $score_val;
			}
		}

		if ( empty( $parts ) ) {
			return;
		}

		foreach ( $all_cats as $cat_key => $cat_meta ) {
			if ( ! isset( $cat_scores[ $cat_key ] ) || null === $cat_scores[ $cat_key ] ) {
				continue;
			}
			$score_val   = absint( $cat_scores[ $cat_key ] );
			$cat_stat    = $cat_statuses[ $cat_key ] ?? 'unknown';
			$stat_text   = isset( $status_labels[ $cat_stat ] ) ? ' (' . $status_labels[ $cat_stat ] . ')' : '';
			$tooltip_lines[] = $cat_meta['label'] . ': ' . $score_val . $stat_text;
		}

		$overall_crux = isset( $summary['overall_status'] ) ? (string) $summary['overall_status'] : 'unknown';
		if ( 'good' === $overall_crux ) {
			$tooltip_lines[] = __( 'CrUX Field Data: Passed', 'pwl-web-vitals-tracker' );
		} elseif ( 'needs-improvement' === $overall_crux ) {
			$tooltip_lines[] = __( 'CrUX Field Data: Failed — Needs Improvement', 'pwl-web-vitals-tracker' );
		} elseif ( 'poor' === $overall_crux ) {
			$tooltip_lines[] = __( 'CrUX Field Data: Failed', 'pwl-web-vitals-tracker' );
		}

		if ( ! empty( $summary['checked_at_formatted'] ) ) {
			$tooltip_lines[] = __( 'Checked:', 'pwl-web-vitals-tracker' ) . ' ' . $summary['checked_at_formatted'];
		}

		$tooltip_lines[] = __( 'Click to view full report', 'pwl-web-vitals-tracker' );

		$score_text   = implode( ' · ', $parts );
		$aria_label   = $strategy . ': ' . implode( ' · ', $full_parts );
		$tooltip_text = implode( "\n", $tooltip_lines );
		?>
		<span
			class="pwl-wvt-badge pwl-wvt-status-<?php echo esc_attr( $status ); ?>"
			data-strategy="<?php echo esc_attr( $strategy_key ); ?>"
			role="button"
			tabindex="0"
			data-pwl-wvt-tooltip="<?php echo esc_attr( $tooltip_text ); ?>"
			aria-label="<?php echo esc_attr( $aria_label ); ?>"
		>
			<span class="dashicons <?php echo esc_attr( $icon_class ); ?>" aria-hidden="true"></span>
			<span class="pwl-wvt-badge-text"><?php echo esc_html( $score_text ); ?></span>
		</span>
		<?php
	}

	/**
	 * Retrieves all saved CWV summaries for a post or term ordered Mobile then Desktop.
	 *
	 * @since 1.0.0
	 *
	 * @param string $object_type 'post' or 'term'.
	 * @param int    $object_id   Post ID or Term ID.
	 * @return array Ordered associative array of summaries keyed by strategy.
	 */
	private function get_saved_object_summaries( $object_type, $object_id ) {
		return PWL_WVT_History::get_latest_summaries( $object_type, $object_id );
	}

	/**
	 * Returns the most recent formatted check timestamp from saved summaries.
	 *
	 * @since 1.0.0
	 *
	 * @param array $summaries Saved summaries array.
	 * @return string Formatted timestamp or empty string.
	 */
	private function get_latest_checked_time( array $summaries ) {
		$latest_ts        = 0;
		$latest_formatted = '';

		foreach ( $summaries as $summary ) {
			$ts = isset( $summary['checked_at'] ) ? (int) $summary['checked_at'] : 0;
			if ( $ts >= $latest_ts && ! empty( $summary['checked_at_formatted'] ) ) {
				$latest_ts        = $ts;
				$latest_formatted = (string) $summary['checked_at_formatted'];
			}
		}

		return $latest_formatted;
	}

	/**
	 * Renders the hidden modal container in the admin footer on listing and editing screens.
	 *
	 * @since 1.0.0
	 */
	public function render_results_modal() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$settings       = $this->settings->get_settings();
		$is_post_screen = in_array( $screen->base, array( 'edit', 'post' ), true )
			&& ! empty( $screen->post_type )
			&& in_array( $screen->post_type, $settings['post_types'], true );
		$is_term_screen = in_array( $screen->base, array( 'edit-tags', 'term' ), true )
			&& ! empty( $screen->taxonomy )
			&& in_array( $screen->taxonomy, $settings['taxonomies'], true );

		$is_checker_screen = ( 'toplevel_page_' . PWL_WVT_Settings::CHECKER_PAGE_SLUG === $screen->id );

		if ( ! $is_post_screen && ! $is_term_screen && ! $is_checker_screen ) {
			return;
		}

		$this->render_modal_markup();
	}

	/**
	 * Renders the hidden modal container in the frontend footer for logged-in administrators.
	 *
	 * @since 1.0.0
	 */
	public function render_frontend_modal() {
		if ( ! is_admin_bar_showing() || ! PWL_WVT_Settings::current_user_can_access() ) {
			return;
		}

		$settings = $this->settings->get_settings();
		if ( empty( $settings['admin_bar_enabled'] ) ) {
			return;
		}

		$target = $this->resolve_frontend_target( $settings );
		if ( empty( $target['permalink'] ) ) {
			return;
		}

		$this->render_modal_markup();
	}

	/**
	 * Adds the Core Web Vitals quick-check node and submenu to the frontend Admin Bar.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Admin_Bar $wp_admin_bar WordPress Admin Bar instance.
	 */
	public function add_admin_bar_node( $wp_admin_bar ) {
		if ( is_admin() || ! is_admin_bar_showing() || ! PWL_WVT_Settings::current_user_can_access() ) {
			return;
		}

		$settings = $this->settings->get_settings();
		if ( empty( $settings['admin_bar_enabled'] ) ) {
			return;
		}

		$target = $this->resolve_frontend_target( $settings );
		if ( empty( $target['permalink'] ) ) {
			return;
		}

		$cell_key           = $target['object_type'] . '-' . $target['object_id'];
		$summaries          = $target['summaries'];
		$display_mode       = $settings['admin_bar_display'] ?? 'cwv_only';
		$admin_bar_settings = $settings;
		if ( 'cwv_only' === $display_mode ) {
			$admin_bar_settings['summary_categories'] = array( 'performance' );
		} elseif ( 'label_only' === $display_mode ) {
			$admin_bar_settings['summary_categories'] = array();
		}

		ob_start();
		?>
		<span class="ab-icon dashicons dashicons-performance" aria-hidden="true"></span>
		<span
			class="pwl-wvt-adminbar-wrap"
			data-pwl-wvt-cell="<?php echo esc_attr( $cell_key ); ?>"
			data-object-type="<?php echo esc_attr( $target['object_type'] ); ?>"
			data-object-id="<?php echo esc_attr( $target['object_id'] ); ?>"
			data-post-title="<?php echo esc_attr( $target['title'] ); ?>"
			data-post-url="<?php echo esc_url( $target['permalink'] ); ?>"
			data-published="1"
			data-has-saved="<?php echo ! empty( $summaries ) ? '1' : '0'; ?>"
		>
			<span class="pwl-wvt-adminbar-label"><?php esc_html_e( 'CWV', 'pwl-web-vitals-tracker' ); ?></span>
			<?php if ( 'label_only' !== $display_mode ) : ?>
				<?php self::render_summary_badges_markup( $cell_key, $summaries, $admin_bar_settings ); ?>
				<?php if ( empty( $summaries ) ) : ?>
					<span class="pwl-wvt-empty-note"><?php esc_html_e( 'Not checked', 'pwl-web-vitals-tracker' ); ?></span>
				<?php endif; ?>
			<?php endif; ?>
		</span>
		<?php
		$title_html = ob_get_clean();

		$wp_admin_bar->add_node(
			array(
				'id'    => 'pwl_wvt',
				'title' => $title_html,
				'href'  => '#',
				'meta'  => array(
					'class' => 'pwl-wvt-adminbar-node',
				),
			)
		);
	}

	/**
	 * Resolves the current frontend page into a post, term, or custom URL target.
	 *
	 * @since 1.0.0
	 *
	 * @return array Target array with object_type, object_id, permalink, title, and summaries.
	 */
	private function resolve_frontend_target( array $settings ) {
		if ( is_404() || is_search() ) {
			return array();
		}

		if ( is_singular() ) {
			$post_id = get_queried_object_id();
			$post    = get_post( $post_id );
			if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
				return array();
			}
			if ( empty( $settings['post_types'] ) || ! in_array( $post->post_type, $settings['post_types'], true ) ) {
				return array();
			}

			$permalink = PWL_WVT_API::prepare_target_url( get_permalink( $post_id ) );
			return array(
				'object_type' => 'post',
				'object_id'   => (int) $post_id,
				'permalink'   => $permalink,
				'title'       => get_the_title( $post_id ),
				'summaries'   => $this->get_saved_object_summaries( 'post', $post_id ),
			);
		}

		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( ! $term instanceof WP_Term ) {
				return array();
			}
			if ( empty( $settings['taxonomies'] ) || ! in_array( $term->taxonomy, $settings['taxonomies'], true ) ) {
				return array();
			}

			$term_link = get_term_link( $term );
			$permalink = ! is_wp_error( $term_link ) ? PWL_WVT_API::prepare_target_url( $term_link ) : '';
			return array(
				'object_type' => 'term',
				'object_id'   => (int) $term->term_id,
				'permalink'   => $permalink,
				'title'       => $term->name,
				'summaries'   => $this->get_saved_object_summaries( 'term', $term->term_id ),
			);
		}

		if ( is_post_type_archive() ) {
			$post_type = get_query_var( 'post_type' );
			if ( is_array( $post_type ) ) {
				$post_type = reset( $post_type );
			}
			if ( empty( $post_type ) || empty( $settings['post_types'] ) || ! in_array( $post_type, $settings['post_types'], true ) ) {
				return array();
			}
		} elseif ( ! is_front_page() && ! is_home() ) {
			return array();
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$current_url = PWL_WVT_API::prepare_target_url( home_url( $request_uri ) );
		$url_hash    = md5( $current_url );
		$summaries   = PWL_WVT_History::get_latest_summaries( 'url', $url_hash );

		return array(
			'object_type' => 'url',
			'object_id'   => $url_hash,
			'permalink'   => $current_url,
			'title'       => wp_get_document_title(),
			'summaries'   => $summaries,
		);
	}

	/**
	 * Outputs the shared CWV results modal HTML markup.
	 *
	 * @since 1.0.0
	 */
	private function render_modal_markup() {
		?>
		<div id="pwl-wvt-modal" class="pwl-wvt-modal" role="dialog" aria-modal="true" aria-labelledby="pwl-wvt-modal-title" hidden>
			<div class="pwl-wvt-modal-backdrop" data-pwl-wvt-close="1"></div>
			<div class="pwl-wvt-modal-dialog">
				<div class="pwl-wvt-modal-header">
					<div>
						<h2 id="pwl-wvt-modal-title"><?php esc_html_e( 'Core Web Vitals Report', 'pwl-web-vitals-tracker' ); ?></h2>
						<p class="pwl-wvt-modal-url-wrap">
							<a id="pwl-wvt-modal-url" class="pwl-wvt-modal-url" href="#" target="_blank" rel="noopener noreferrer"></a>
						</p>
					</div>
					<button type="button" class="pwl-wvt-modal-close" data-pwl-wvt-close="1" aria-label="<?php esc_attr_e( 'Close modal', 'pwl-web-vitals-tracker' ); ?>">
						<span aria-hidden="true">&times;</span>
					</button>
				</div>

				<div class="pwl-wvt-modal-toolbar">
					<div class="pwl-wvt-strategy-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Device Strategy', 'pwl-web-vitals-tracker' ); ?>">
						<button type="button" class="button pwl-wvt-strategy-tab" data-strategy="mobile" role="tab" aria-selected="true">
							<?php esc_html_e( 'Mobile', 'pwl-web-vitals-tracker' ); ?>
						</button>
						<button type="button" class="button pwl-wvt-strategy-tab" data-strategy="desktop" role="tab" aria-selected="false">
							<?php esc_html_e( 'Desktop', 'pwl-web-vitals-tracker' ); ?>
						</button>
					</div>
					<div class="pwl-wvt-modal-toolbar-actions">
						<button type="button" id="pwl-wvt-copy-btn" class="button button-secondary" hidden>
							<?php esc_html_e( 'Copy Summary', 'pwl-web-vitals-tracker' ); ?>
						</button>
						<button type="button" id="pwl-wvt-recheck-btn" class="button button-secondary">
							<?php esc_html_e( 'Re-check (Bypass Cache)', 'pwl-web-vitals-tracker' ); ?>
						</button>
						<a id="pwl-wvt-external-link" href="#" target="_blank" rel="noopener noreferrer" class="button button-secondary" hidden>
							<?php esc_html_e( 'Open on PageSpeed Insights', 'pwl-web-vitals-tracker' ); ?>
						</a>
					</div>
				</div>

				<div id="pwl-wvt-modal-body" class="pwl-wvt-modal-body"></div>
			</div>
		</div>
		<?php
	}
}
