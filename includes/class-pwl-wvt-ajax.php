<?php
/**
 * AJAX handlers for PWL Web Vitals Tracker.
 *
 * @package PWL_Web_Vitals_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles authenticated admin AJAX requests for Core Web Vitals checks on posts, terms, and API testing.
 *
 * @since 1.0.0
 */
class PWL_WVT_Ajax {

	/**
	 * Settings service instance.
	 *
	 * @var PWL_WVT_Settings
	 */
	private $settings;

	/**
	 * PageSpeed Insights API client instance.
	 *
	 * @var PWL_WVT_API
	 */
	private $api;

	/**
	 * Check history repository instance.
	 *
	 * @var PWL_WVT_History|null
	 */
	private $history;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param PWL_WVT_Settings     $settings Settings service.
	 * @param PWL_WVT_API          $api      API client.
	 * @param PWL_WVT_History|null $history  Optional history service.
	 */
	public function __construct( PWL_WVT_Settings $settings, PWL_WVT_API $api, PWL_WVT_History $history = null ) {
		$this->settings = $settings;
		$this->api      = $api;
		$this->history  = $history;
	}

	/**
	 * Registers WordPress AJAX action hooks.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		add_action( 'wp_ajax_pwl_wvt_check_post', array( $this, 'handle_check_post' ) );
		add_action( 'wp_ajax_pwl_wvt_get_saved_report', array( $this, 'handle_get_saved_report' ) );
		add_action( 'wp_ajax_pwl_wvt_test_api', array( $this, 'handle_test_api' ) );
		add_action( 'wp_ajax_pwl_wvt_delete_url', array( $this, 'handle_delete_url' ) );
	}

	/**
	 * Runs a PageSpeed Insights Core Web Vitals check for a specific post or taxonomy term.
	 *
	 * @since 1.0.0
	 */
	public function handle_check_post() {
		check_ajax_referer( 'pwl_wvt_ajax_nonce', 'nonce' );

		$target = $this->resolve_request_target();
		if ( is_wp_error( $target ) ) {
			$data   = $target->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;
			wp_send_json_error( array( 'message' => $target->get_error_message() ), $status );
		}

		$object_type = $target['object_type'];
		$object_id   = $target['object_id'];
		$permalink   = $target['permalink'];

		$settings       = $this->settings->get_settings();
		$strategy       = isset( $_POST['strategy'] ) ? sanitize_key( wp_unslash( $_POST['strategy'] ) ) : $settings['strategy'];
		$strategy       = in_array( $strategy, array( 'mobile', 'desktop' ), true ) ? $strategy : 'mobile';
		$force_refresh  = ! empty( $_POST['force_refresh'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['force_refresh'] ) );
		$cache_duration = absint( $settings['cache_duration'] );

		$log_type = $object_type;
		$log_id   = $object_id;

		if ( 'url' === $object_type ) {
			$resolved = PWL_WVT_History::resolve_internal_object_from_url( $permalink );
			if ( in_array( $resolved['object_type'], array( 'post', 'term' ), true ) && ! empty( $resolved['object_id'] ) ) {
				$log_type = $resolved['object_type'];
				$log_id   = (int) $resolved['object_id'];
			}
		}

		$is_meta_backed = in_array( $log_type, array( 'post', 'term' ), true );
		$result         = null;

		if ( ! $force_refresh && $cache_duration > 0 ) {
			$result = PWL_WVT_History::get_fresh_cached_report( $log_type, $log_id, $strategy, $cache_duration, $settings['categories'] );
		}

		if ( null === $result ) {
			$result = $this->api->analyze_url(
				$permalink,
				$strategy,
				$settings['api_key'],
				$cache_duration,
				$force_refresh,
				$settings['categories'],
				false
			);
		}

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'code'    => $result->get_error_code(),
				),
				400
			);
		}

		$summary_item = $this->build_summary_item( $strategy, $result );

		if ( $is_meta_backed && 'url' === $object_type ) {
			PWL_WVT_History::save_latest_result( $log_type, $log_id, $permalink, $strategy, $summary_item, $result );
		}

		PWL_WVT_History::save_latest_result( $object_type, $object_id, $permalink, $strategy, $summary_item, $result );

		if ( $this->history instanceof PWL_WVT_History ) {
			$this->history->log_check( $log_type, $log_id, $permalink, $strategy, $result );
		}

		if ( 'url' === $object_type ) {
			$result['url_hash']   = $object_id;
			$result['target_url'] = $permalink;
		}

		wp_send_json_success( $result );
	}

	/**
	 * Returns previously saved full PageSpeed reports for a post or term without calling Google API.
	 *
	 * @since 1.0.0
	 */
	public function handle_get_saved_report() {
		check_ajax_referer( 'pwl_wvt_ajax_nonce', 'nonce' );

		$target = $this->resolve_request_target();
		if ( is_wp_error( $target ) ) {
			$data   = $target->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;
			wp_send_json_error( array( 'message' => $target->get_error_message() ), $status );
		}

		$object_type = $target['object_type'];
		$object_id   = $target['object_id'];

		$stored = PWL_WVT_History::get_latest_full_reports( $object_type, $object_id );

		if ( empty( $stored ) ) {
			wp_send_json_error(
				array( 'message' => __( 'No saved full report found yet. Click Check / Refresh to run a PageSpeed Insights scan.', 'pwl-web-vitals-tracker' ) ),
				404
			);
		}

		foreach ( $stored as $strategy_key => $report ) {
			if ( is_array( $report ) ) {
				$stored[ $strategy_key ]['from_cache'] = true;
			}
		}

		wp_send_json_success(
			array(
				'reports' => $stored,
			)
		);
	}

	/**
	 * Tests the Google PageSpeed Insights API connection from the settings page.
	 *
	 * @since 1.0.0
	 */
	public function handle_test_api() {
		check_ajax_referer( 'pwl_wvt_test_api_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to test API settings.', 'pwl-web-vitals-tracker' ) ),
				403
			);
		}

		$submitted_key = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
		$api_key       = '' !== $submitted_key ? $submitted_key : $this->settings->get_api_key();
		$strategy      = isset( $_POST['strategy'] ) ? sanitize_key( wp_unslash( $_POST['strategy'] ) ) : 'mobile';
		$strategy = in_array( $strategy, array( 'mobile', 'desktop' ), true ) ? $strategy : 'mobile';
		$test_url = PWL_WVT_API::prepare_target_url( home_url( '/' ) );

		$result = $this->api->analyze_url( $test_url, $strategy, $api_key, 0, true );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array( 'message' => $result->get_error_message() ),
				400
			);
		}

		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: 1: tested URL, 2: numeric performance score */
					__( 'Connection succeeded for %1$s (Performance Score: %2$d).', 'pwl-web-vitals-tracker' ),
					esc_url( $test_url ),
					(int) ( $result['performance_score'] ?? 0 )
				),
			)
		);
	}

	/**
	 * Resolves and authorizes the target post or taxonomy term from the current AJAX POST request.
	 *
	 * @since 1.0.0
	 *
	 * @return array|WP_Error Target metadata array or WP_Error on validation/authorization failure.
	 */
	private function resolve_request_target() {
		if ( ! PWL_WVT_Settings::current_user_can_access() ) {
			return new WP_Error(
				'pwl_wvt_forbidden',
				__( 'Your user role is not permitted to run Core Web Vitals checks.', 'pwl-web-vitals-tracker' ),
				array( 'status' => 403 )
			);
		}

		// Nonce is verified in the calling AJAX handlers before invoking this helper.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$raw_type = isset( $_POST['object_type'] ) ? sanitize_key( wp_unslash( $_POST['object_type'] ) ) : 'post';
		$raw_id   = isset( $_POST['object_id'] ) ? absint( $_POST['object_id'] ) : ( isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0 );
		$raw_url  = isset( $_POST['post_url'] ) ? esc_url_raw( wp_unslash( $_POST['post_url'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( 'url' === $raw_type ) {

			$prepared_url = PWL_WVT_API::prepare_target_url( $raw_url );
			$parsed       = wp_parse_url( $prepared_url );
			$scheme       = isset( $parsed['scheme'] ) ? strtolower( $parsed['scheme'] ) : '';
			if ( empty( $prepared_url ) || ! in_array( $scheme, array( 'http', 'https' ), true ) || empty( $parsed['host'] ) ) {
				return new WP_Error(
					'pwl_wvt_invalid_url',
					__( 'Please enter a valid http:// or https:// URL.', 'pwl-web-vitals-tracker' ),
					array( 'status' => 400 )
				);
			}

			return array(
				'object_type' => 'url',
				'object_id'   => md5( $prepared_url ),
				'permalink'   => $prepared_url,
			);
		}

		$object_type = ( 'term' === $raw_type ) ? 'term' : 'post';

		if ( ! $raw_id ) {
			return new WP_Error(
				'pwl_wvt_invalid_id',
				__( 'Invalid item ID.', 'pwl-web-vitals-tracker' ),
				array( 'status' => 400 )
			);
		}

		if ( 'term' === $object_type ) {
			if ( ! current_user_can( 'edit_term', $raw_id ) ) {
				return new WP_Error(
					'pwl_wvt_forbidden',
					__( 'You do not have permission to inspect this taxonomy term.', 'pwl-web-vitals-tracker' ),
					array( 'status' => 403 )
				);
			}

			$term = get_term( $raw_id );
			if ( ! $term instanceof WP_Term ) {
				return new WP_Error(
					'pwl_wvt_not_found',
					__( 'Taxonomy term not found.', 'pwl-web-vitals-tracker' ),
					array( 'status' => 404 )
				);
			}

			$permalink = get_term_link( $term );
			if ( is_wp_error( $permalink ) || empty( $permalink ) ) {
				return new WP_Error(
					'pwl_wvt_invalid_permalink',
					__( 'Could not resolve a public archive URL for this taxonomy term.', 'pwl-web-vitals-tracker' ),
					array( 'status' => 400 )
				);
			}

			return array(
				'object_type' => 'term',
				'object_id'   => $raw_id,
				'permalink'   => $permalink,
			);
		}

		if ( ! current_user_can( 'edit_post', $raw_id ) ) {
			return new WP_Error(
				'pwl_wvt_forbidden',
				__( 'You do not have permission to inspect this item.', 'pwl-web-vitals-tracker' ),
				array( 'status' => 403 )
			);
		}

		$post = get_post( $raw_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return new WP_Error(
				'pwl_wvt_unpublished',
				__( 'This item must be published before Google PageSpeed Insights can inspect its live URL.', 'pwl-web-vitals-tracker' ),
				array( 'status' => 400 )
			);
		}

		$permalink = get_permalink( $raw_id );
		if ( empty( $permalink ) ) {
			return new WP_Error(
				'pwl_wvt_invalid_permalink',
				__( 'Could not resolve a public permalink for this item.', 'pwl-web-vitals-tracker' ),
				array( 'status' => 400 )
			);
		}

		return array(
			'object_type' => 'post',
			'object_id'   => $raw_id,
			'permalink'   => $permalink,
		);
	}

	/**
	 * Builds a compact summary array from a normalized PageSpeed result.
	 *
	 * @since 1.1.0
	 *
	 * @param string $strategy 'mobile' or 'desktop'.
	 * @param array  $result   Normalized API result.
	 * @return array
	 */
	private function build_summary_item( $strategy, array $result ) {
		return array(
			'strategy'             => $strategy,
			'performance_score'    => $result['performance_score'],
			'performance_status'   => $result['performance_status'],
			'category_scores'      => $result['category_scores'] ?? array(),
			'category_statuses'    => $result['category_statuses'] ?? array(),
			'checked_at'           => $result['checked_at'],
			'checked_at_formatted' => $result['checked_at_formatted'],
			'overall_status'       => $result['field_data']['overall_status'] ?? 'unknown',
		);
	}

	/**
	 * Removes a custom URL report entry from pwl_wvt_results.
	 *
	 * @since 1.0.0
	 */
	public function handle_delete_url() {
		check_ajax_referer( 'pwl_wvt_ajax_nonce', 'nonce' );

		if ( ! PWL_WVT_Settings::current_user_can_access() ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to delete URL reports.', 'pwl-web-vitals-tracker' ) ),
				403
			);
		}

		$url_hash = isset( $_POST['url_hash'] ) ? sanitize_key( wp_unslash( $_POST['url_hash'] ) ) : '';
		if ( empty( $url_hash ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid URL key.', 'pwl-web-vitals-tracker' ) ), 400 );
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete(
			$wpdb->prefix . 'pwl_wvt_results',
			array(
				'object_type' => 'url',
				'object_key'  => $url_hash,
			),
			array( '%s', '%s' )
		);

		wp_send_json_success();
	}
}
