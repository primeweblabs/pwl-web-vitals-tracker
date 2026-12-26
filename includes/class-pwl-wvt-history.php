<?php
/**
 * Check history database storage, querying, and CSV export for PWL Web Vitals Tracker.
 *
 * @package PWL_Web_Vitals_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages the custom check history table, logging, paginated queries, and CSV exports.
 *
 * @since 1.0.0
 */
class PWL_WVT_History {

	/**
	 * Database schema version option name.
	 *
	 * @var string
	 */
	const DB_VERSION_OPTION = 'pwl_wvt_db_version';

	/**
	 * Current schema version.
	 *
	 * @var string
	 */
	const DB_VERSION = '1.1.0';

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
	 * @param PWL_WVT_Settings $settings Settings service.
	 */
	public function __construct( PWL_WVT_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers admin hooks for schema installation, CSV export, and AJAX pagination.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		add_action( 'admin_init', array( $this, 'maybe_install_table' ) );
		add_action( 'admin_post_pwl_wvt_export_history', array( $this, 'handle_export_csv' ) );
		add_action( 'admin_post_pwl_wvt_clear_history', array( $this, 'handle_clear_history' ) );
		add_action( 'wp_ajax_pwl_wvt_get_post_history', array( $this, 'handle_ajax_post_history' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_history_metabox' ) );
	}

	/**
	 * Returns the custom history table name with WordPress prefix.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function get_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'pwl_wvt_history';
	}

	/**
	 * Creates or updates the custom history table if schema version has changed.
	 *
	 * @since 1.0.0
	 */
	public function maybe_install_table() {
		$installed_version = get_option( self::DB_VERSION_OPTION, '' );
		if ( self::DB_VERSION === $installed_version ) {
			return;
		}
		self::create_table();
		if ( version_compare( (string) $installed_version, '1.1.0', '<' ) ) {
			self::migrate_legacy_meta_and_options();
		}
	}

	/**
	 * Runs dbDelta to create the custom history and latest results tables.
	 *
	 * @since 1.0.0
	 */
	public static function create_table() {
		global $wpdb;

		$table_name         = self::get_table_name();
		$results_table_name = $wpdb->prefix . 'pwl_wvt_results';
		$charset_collate    = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			object_type varchar(20) NOT NULL DEFAULT 'post',
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			term_id bigint(20) unsigned NOT NULL DEFAULT 0,
			post_type varchar(64) NOT NULL DEFAULT '',
			taxonomy varchar(64) NOT NULL DEFAULT '',
			target_url text NOT NULL,
			strategy varchar(20) NOT NULL DEFAULT 'mobile',
			performance_score smallint(6) DEFAULT NULL,
			accessibility_score smallint(6) DEFAULT NULL,
			best_practices_score smallint(6) DEFAULT NULL,
			seo_score smallint(6) DEFAULT NULL,
			crux_status varchar(32) NOT NULL DEFAULT 'unknown',
			lcp varchar(32) NOT NULL DEFAULT '',
			cls varchar(32) NOT NULL DEFAULT '',
			tbt varchar(32) NOT NULL DEFAULT '',
			fcp varchar(32) NOT NULL DEFAULT '',
			si varchar(32) NOT NULL DEFAULT '',
			ttfb varchar(32) NOT NULL DEFAULT '',
			from_cache tinyint(1) NOT NULL DEFAULT 0,
			checked_by bigint(20) unsigned NOT NULL DEFAULT 0,
			checked_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY term_id (term_id),
			KEY post_type (post_type),
			KEY taxonomy (taxonomy),
			KEY strategy (strategy),
			KEY checked_at (checked_at)
		) {$charset_collate};

		CREATE TABLE {$results_table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			object_type varchar(20) NOT NULL DEFAULT 'post',
			object_key varchar(64) NOT NULL DEFAULT '',
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			term_id bigint(20) unsigned NOT NULL DEFAULT 0,
			post_type varchar(64) NOT NULL DEFAULT '',
			taxonomy varchar(64) NOT NULL DEFAULT '',
			target_url text NOT NULL,
			strategy varchar(20) NOT NULL DEFAULT 'mobile',
			performance_score smallint(6) DEFAULT NULL,
			performance_status varchar(32) NOT NULL DEFAULT 'unknown',
			summary_json longtext NOT NULL,
			report_json longtext NOT NULL,
			checked_at int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY target_strategy (object_type, object_key, strategy),
			KEY post_id (post_id),
			KEY term_id (term_id),
			KEY strategy_score (strategy, performance_score),
			KEY strategy_status (strategy, performance_status)
		) {$charset_collate};";

		dbDelta( $sql );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Migrates legacy post/term meta and option-stored URL reports into pwl_wvt_results once.
	 *
	 * @since 1.1.0
	 */
	private static function migrate_legacy_meta_and_options() {
		global $wpdb;

		foreach ( array( 'post', 'term' ) as $meta_type ) {
			if ( 'term' === $meta_type ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT term_id AS obj_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE meta_key IN (%s, %s)",
						'_pwl_wvt_last_results',
						'_pwl_wvt_last_full_reports'
					),
					ARRAY_A
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT post_id AS obj_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s)",
						'_pwl_wvt_last_results',
						'_pwl_wvt_last_full_reports'
					),
					ARRAY_A
				);
			}

			$grouped = array();
			if ( is_array( $rows ) ) {
				foreach ( $rows as $row ) {
					$oid                         = absint( $row['obj_id'] );
					$grouped[ $oid ][ $row['meta_key'] ] = maybe_unserialize( $row['meta_value'] );
				}
			}

			foreach ( $grouped as $oid => $meta_map ) {
				$summaries = isset( $meta_map['_pwl_wvt_last_results'] ) && is_array( $meta_map['_pwl_wvt_last_results'] ) ? $meta_map['_pwl_wvt_last_results'] : array();
				$reports   = isset( $meta_map['_pwl_wvt_last_full_reports'] ) && is_array( $meta_map['_pwl_wvt_last_full_reports'] ) ? $meta_map['_pwl_wvt_last_full_reports'] : array();
				$permalink = ( 'post' === $meta_type ) ? get_permalink( $oid ) : get_term_link( (int) $oid );
				$permalink = ( ! is_wp_error( $permalink ) && $permalink ) ? PWL_WVT_API::prepare_target_url( $permalink ) : '';

				foreach ( array( 'mobile', 'desktop' ) as $strat ) {
					$sum = isset( $summaries[ $strat ] ) && is_array( $summaries[ $strat ] ) ? $summaries[ $strat ] : array();
					$rep = isset( $reports[ $strat ] ) && is_array( $reports[ $strat ] ) ? $reports[ $strat ] : array();
					if ( ! empty( $sum ) || ! empty( $rep ) ) {
						self::save_latest_result( $meta_type, $oid, $permalink, $strat, $sum, $rep );
					}
				}
			}
		}

		$url_reports = get_option( 'pwl_wvt_url_reports', array() );
		if ( is_array( $url_reports ) ) {
			foreach ( $url_reports as $url_hash => $entry ) {
				if ( ! is_array( $entry ) || empty( $entry['url'] ) ) {
					continue;
				}
				$summaries = isset( $entry['summaries'] ) && is_array( $entry['summaries'] ) ? $entry['summaries'] : array();
				$reports   = isset( $entry['reports'] ) && is_array( $entry['reports'] ) ? $entry['reports'] : array();
				foreach ( array( 'mobile', 'desktop' ) as $strat ) {
					$sum = isset( $summaries[ $strat ] ) && is_array( $summaries[ $strat ] ) ? $summaries[ $strat ] : array();
					$rep = isset( $reports[ $strat ] ) && is_array( $reports[ $strat ] ) ? $reports[ $strat ] : array();
					if ( ! empty( $sum ) || ! empty( $rep ) ) {
						self::save_latest_result( 'url', (string) $url_hash, (string) $entry['url'], $strat, $sum, $rep );
					}
				}
			}
		}

		foreach ( array( '_pwl_wvt_last_results', '_pwl_wvt_last_full_reports', '_pwl_wvt_mobile_score', '_pwl_wvt_mobile_status', '_pwl_wvt_desktop_score', '_pwl_wvt_desktop_status' ) as $legacy_key ) {
			delete_metadata( 'post', 0, $legacy_key, '', true );
			delete_metadata( 'term', 0, $legacy_key, '', true );
		}
		delete_option( 'pwl_wvt_url_reports' );
		delete_option( 'pwl_wvt_meta_indexed' );

		$like_val     = $wpdb->esc_like( '_transient_pwl_wvt_' ) . '%';
		$like_timeout = $wpdb->esc_like( '_transient_timeout_pwl_wvt_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $like_val, $like_timeout ) );
	}

	/**
	 * Saves or updates the latest summary and full report for a target + strategy in pwl_wvt_results.
	 *
	 * @since 1.1.0
	 *
	 * @param string $object_type 'post', 'term', or 'url'.
	 * @param mixed  $object_id   Post ID, Term ID, or URL hash.
	 * @param string $permalink   Target URL.
	 * @param string $strategy    'mobile' or 'desktop'.
	 * @param array  $summary     Compact summary array.
	 * @param array  $report      Full normalized report array.
	 */
	public static function save_latest_result( $object_type, $object_id, $permalink, $strategy, array $summary, array $report ) {
		global $wpdb;

		$object_type = in_array( $object_type, array( 'post', 'term', 'url' ), true ) ? $object_type : 'post';
		$object_key  = ( 'url' === $object_type ) ? sanitize_key( (string) $object_id ) : (string) absint( $object_id );
		$strategy    = ( 'desktop' === $strategy ) ? 'desktop' : 'mobile';

		$post_id   = ( 'post' === $object_type ) ? absint( $object_id ) : 0;
		$term_id   = ( 'term' === $object_type ) ? absint( $object_id ) : 0;
		$post_type = '';
		$taxonomy  = '';

		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( $post instanceof WP_Post ) {
				$post_type = (string) $post->post_type;
			}
		} elseif ( $term_id > 0 ) {
			$term = get_term( $term_id );
			if ( $term instanceof WP_Term ) {
				$taxonomy = (string) $term->taxonomy;
			}
		}

		$perf_score  = isset( $summary['performance_score'] ) && null !== $summary['performance_score']
			? (int) $summary['performance_score']
			: ( isset( $report['performance_score'] ) && null !== $report['performance_score'] ? (int) $report['performance_score'] : null );
		$perf_status = ! empty( $summary['performance_status'] )
			? sanitize_key( (string) $summary['performance_status'] )
			: ( ! empty( $report['performance_status'] ) ? sanitize_key( (string) $report['performance_status'] ) : 'unknown' );
		$checked_at  = ! empty( $summary['checked_at'] )
			? (int) $summary['checked_at']
			: ( ! empty( $report['checked_at'] ) ? (int) $report['checked_at'] : time() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->replace(
			$wpdb->prefix . 'pwl_wvt_results',
			array(
				'object_type'        => $object_type,
				'object_key'         => $object_key,
				'post_id'            => $post_id,
				'term_id'            => $term_id,
				'post_type'          => sanitize_key( $post_type ),
				'taxonomy'           => sanitize_key( $taxonomy ),
				'target_url'         => esc_url_raw( (string) $permalink ),
				'strategy'           => $strategy,
				'performance_score'  => $perf_score,
				'performance_status' => $perf_status,
				'summary_json'       => wp_json_encode( $summary ),
				'report_json'        => wp_json_encode( $report ),
				'checked_at'         => $checked_at,
			),
			array(
				'%s',
				'%s',
				'%d',
				'%d',
				'%s',
				'%s',
				'%s',
				'%s',
				null === $perf_score ? '%s' : '%d',
				'%s',
				'%s',
				'%s',
				'%d',
			)
		);
	}

	/**
	 * Returns saved compact summaries keyed by strategy ('mobile', 'desktop') from pwl_wvt_results.
	 *
	 * @since 1.1.0
	 *
	 * @param string $object_type 'post', 'term', or 'url'.
	 * @param mixed  $object_id   Post ID, Term ID, or URL hash.
	 * @return array
	 */
	public static function get_latest_summaries( $object_type, $object_id ) {
		global $wpdb;

		$object_type = in_array( $object_type, array( 'post', 'term', 'url' ), true ) ? $object_type : 'post';
		$object_key  = ( 'url' === $object_type ) ? sanitize_key( (string) $object_id ) : (string) absint( $object_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT strategy, summary_json FROM {$wpdb->prefix}pwl_wvt_results WHERE object_type = %s AND object_key = %s",
				$object_type,
				$object_key
			),
			ARRAY_A
		);

		$ordered = array();
		if ( is_array( $rows ) ) {
			$by_strat = array();
			foreach ( $rows as $row ) {
				$decoded = json_decode( (string) $row['summary_json'], true );
				if ( is_array( $decoded ) && ! empty( $decoded ) ) {
					$by_strat[ $row['strategy'] ] = $decoded;
				}
			}
			foreach ( array( 'mobile', 'desktop' ) as $strat ) {
				if ( isset( $by_strat[ $strat ] ) ) {
					$ordered[ $strat ] = $by_strat[ $strat ];
				}
			}
		}

		return $ordered;
	}

	/**
	 * Returns saved full normalized reports keyed by strategy from pwl_wvt_results.
	 *
	 * @since 1.1.0
	 *
	 * @param string $object_type 'post', 'term', or 'url'.
	 * @param mixed  $object_id   Post ID, Term ID, or URL hash.
	 * @return array
	 */
	public static function get_latest_full_reports( $object_type, $object_id ) {
		global $wpdb;

		$object_type = in_array( $object_type, array( 'post', 'term', 'url' ), true ) ? $object_type : 'post';
		$object_key  = ( 'url' === $object_type ) ? sanitize_key( (string) $object_id ) : (string) absint( $object_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT strategy, report_json FROM {$wpdb->prefix}pwl_wvt_results WHERE object_type = %s AND object_key = %s",
				$object_type,
				$object_key
			),
			ARRAY_A
		);

		$reports = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$decoded = json_decode( (string) $row['report_json'], true );
				if ( is_array( $decoded ) && ! empty( $decoded ) ) {
					$reports[ $row['strategy'] ] = $decoded;
				}
			}
		}

		return $reports;
	}

	/**
	 * Checks whether any saved result exists for a target in pwl_wvt_results.
	 *
	 * @since 1.1.0
	 *
	 * @param string $object_type 'post', 'term', or 'url'.
	 * @param mixed  $object_id   Post ID, Term ID, or URL hash.
	 * @return bool
	 */
	public static function has_saved_result( $object_type, $object_id ) {
		global $wpdb;

		$object_type = in_array( $object_type, array( 'post', 'term', 'url' ), true ) ? $object_type : 'post';
		$object_key  = ( 'url' === $object_type ) ? sanitize_key( (string) $object_id ) : (string) absint( $object_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}pwl_wvt_results WHERE object_type = %s AND object_key = %s LIMIT 1",
				$object_type,
				$object_key
			)
		);

		return ! empty( $found );
	}

	/**
	 * Returns a fresh cached report from pwl_wvt_results if within cache duration and covering requested categories.
	 *
	 * @since 1.1.0
	 *
	 * @param string   $object_type    'post', 'term', or 'url'.
	 * @param mixed    $object_id      Post ID, Term ID, or URL hash.
	 * @param string   $strategy       'mobile' or 'desktop'.
	 * @param int      $cache_duration Cache duration in minutes.
	 * @param string[] $categories     Requested Lighthouse categories.
	 * @return array|null
	 */
	public static function get_fresh_cached_report( $object_type, $object_id, $strategy, $cache_duration, array $categories ) {
		$reports = self::get_latest_full_reports( $object_type, $object_id );
		if ( empty( $reports[ $strategy ] ) || ! is_array( $reports[ $strategy ] ) ) {
			return null;
		}

		$report     = $reports[ $strategy ];
		$checked_at = isset( $report['checked_at'] ) ? (int) $report['checked_at'] : 0;
		if ( ! $checked_at || ( time() - $checked_at ) >= ( absint( $cache_duration ) * MINUTE_IN_SECONDS ) ) {
			return null;
		}

		$cached_cats = isset( $report['categories'] ) && is_array( $report['categories'] ) ? array_keys( $report['categories'] ) : array();
		if ( ! empty( array_diff( $categories, $cached_cats ) ) ) {
			return null;
		}

		$report['from_cache'] = true;
		return $report;
	}

	/**
	 * Truncates all cached results from pwl_wvt_results.
	 *
	 * @since 1.1.0
	 */
	public static function clear_all_results() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}pwl_wvt_results" );
	}

	/**
	 * Logs a PageSpeed Insights check into the custom history table when logging is enabled.
	 *
	 * @since 1.0.0
	 *
	 * @param string $object_type 'post', 'term', or 'url'.
	 * @param mixed  $object_id   Post ID, Term ID, or URL hash.
	 * @param string $permalink   Checked URL.
	 * @param string $strategy    'mobile' or 'desktop'.
	 * @param array  $result      Normalized API result.
	 */
	public function log_check( $object_type, $object_id, $permalink, $strategy, array $result ) {
		$settings = $this->settings->get_settings();
		if ( empty( $settings['log_history'] ) ) {
			return;
		}

		$this->maybe_install_table();

		global $wpdb;
		$table_name = self::get_table_name();

		$post_id   = 0;
		$term_id   = 0;
		$post_type = '';
		$taxonomy  = '';

		if ( 'post' === $object_type ) {
			$post_id = absint( $object_id );
			$post    = get_post( $post_id );
			if ( $post instanceof WP_Post ) {
				$post_type = (string) $post->post_type;
			}
		} elseif ( 'term' === $object_type ) {
			$term_id = absint( $object_id );
			$term    = get_term( $term_id );
			if ( $term instanceof WP_Term ) {
				$taxonomy = (string) $term->taxonomy;
			}
		} elseif ( 'url' === $object_type ) {
			$resolved = self::resolve_internal_object_from_url( $permalink );
			if ( 'post' === $resolved['object_type'] && ! empty( $resolved['object_id'] ) ) {
				$object_type = 'post';
				$post_id     = (int) $resolved['object_id'];
				$post_type   = (string) $resolved['post_type'];
			} elseif ( 'term' === $resolved['object_type'] && ! empty( $resolved['object_id'] ) ) {
				$object_type = 'term';
				$term_id     = (int) $resolved['object_id'];
				$taxonomy    = (string) $resolved['taxonomy'];
			}
		}

		$cat_scores  = isset( $result['category_scores'] ) && is_array( $result['category_scores'] ) ? $result['category_scores'] : array();
		$lab_metrics = isset( $result['lab_data']['metrics'] ) && is_array( $result['lab_data']['metrics'] ) ? $result['lab_data']['metrics'] : array();
		$crux_status = isset( $result['field_data']['overall_status'] ) ? sanitize_key( (string) $result['field_data']['overall_status'] ) : 'unknown';

		$checked_ts = ! empty( $result['checked_at'] ) ? (int) $result['checked_at'] : time();
		$checked_at = wp_date( 'Y-m-d H:i:s', $checked_ts );

		$data = array(
			'object_type'          => sanitize_key( (string) $object_type ),
			'post_id'              => $post_id,
			'term_id'              => $term_id,
			'post_type'            => sanitize_key( $post_type ),
			'taxonomy'             => sanitize_key( $taxonomy ),
			'target_url'           => esc_url_raw( (string) $permalink ),
			'strategy'             => ( 'desktop' === $strategy ) ? 'desktop' : 'mobile',
			'performance_score'    => isset( $cat_scores['performance'] ) ? (int) $cat_scores['performance'] : ( isset( $result['performance_score'] ) && null !== $result['performance_score'] ? (int) $result['performance_score'] : null ),
			'accessibility_score'  => isset( $cat_scores['accessibility'] ) ? (int) $cat_scores['accessibility'] : null,
			'best_practices_score' => isset( $cat_scores['best-practices'] ) ? (int) $cat_scores['best-practices'] : null,
			'seo_score'            => isset( $cat_scores['seo'] ) ? (int) $cat_scores['seo'] : null,
			'crux_status'          => $crux_status,
			'lcp'                  => sanitize_text_field( (string) ( $lab_metrics['lcp']['display_value'] ?? '' ) ),
			'cls'                  => sanitize_text_field( (string) ( $lab_metrics['cls']['display_value'] ?? '' ) ),
			'tbt'                  => sanitize_text_field( (string) ( $lab_metrics['tbt']['display_value'] ?? '' ) ),
			'fcp'                  => sanitize_text_field( (string) ( $lab_metrics['fcp']['display_value'] ?? '' ) ),
			'si'                   => sanitize_text_field( (string) ( $lab_metrics['si']['display_value'] ?? '' ) ),
			'ttfb'                 => sanitize_text_field( (string) ( $lab_metrics['ttfb']['display_value'] ?? '' ) ),
			'from_cache'           => ! empty( $result['from_cache'] ) ? 1 : 0,
			'checked_by'           => get_current_user_id(),
			'checked_at'           => $checked_at,
		);

		$formats = array(
			'%s',
			'%d',
			'%d',
			'%s',
			'%s',
			'%s',
			'%s',
			null === $data['performance_score'] ? '%s' : '%d',
			null === $data['accessibility_score'] ? '%s' : '%d',
			null === $data['best_practices_score'] ? '%s' : '%d',
			null === $data['seo_score'] ? '%s' : '%d',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%d',
			'%d',
			'%s',
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert( $table_name, $data, $formats );

		$retention_days = isset( $settings['history_retention_days'] ) ? absint( $settings['history_retention_days'] ) : 90;
		if ( $retention_days > 0 ) {
			$this->maybe_prune_old_logs( $retention_days );
		}
	}

	/**
	 * Prunes check history rows older than the configured retention period at most once per day.
	 *
	 * @since 1.0.0
	 *
	 * @param int $retention_days Number of days to keep.
	 */
	private function maybe_prune_old_logs( $retention_days ) {
		$last_pruned = (int) get_option( 'pwl_wvt_history_last_pruned', 0 );
		if ( $last_pruned && ( time() - $last_pruned ) < DAY_IN_SECONDS ) {
			return;
		}

		global $wpdb;
		$cutoff = wp_date( 'Y-m-d H:i:s', time() - ( absint( $retention_days ) * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}pwl_wvt_history WHERE checked_at < %s",
				$cutoff
			)
		);

		update_option( 'pwl_wvt_history_last_pruned', time(), false );
	}

	/**
	 * Clears all rows from the custom check history table.
	 *
	 * @since 1.0.0
	 */
	public function handle_clear_history() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'pwl-web-vitals-tracker' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'pwl_wvt_clear_history' );

		global $wpdb;
		$this->maybe_install_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}pwl_wvt_history" );

		wp_safe_redirect(
			admin_url( 'admin.php?page=' . PWL_WVT_Settings::LOGS_PAGE_SLUG )
		);
		exit;
	}

	/**
	 * Queries paginated check history rows sorted by checked_at DESC.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args Query arguments (post_id, term_id, page, per_page).
	 * @return array Array with items, total, page, per_page, total_pages.
	 */
	public function query_history( array $args = array() ) {
		global $wpdb;

		$this->maybe_install_table();

		$page     = max( 1, absint( $args['page'] ?? 1 ) );
		$per_page = max( 1, min( 100, absint( $args['per_page'] ?? 20 ) ) );
		$offset   = ( $page - 1 ) * $per_page;

		$post_id     = ! empty( $args['post_id'] ) ? absint( $args['post_id'] ) : 0;
		$term_id     = ! empty( $args['term_id'] ) ? absint( $args['term_id'] ) : 0;
		$strategy    = ( ! empty( $args['strategy'] ) && in_array( $args['strategy'], array( 'mobile', 'desktop' ), true ) ) ? $args['strategy'] : '';
		$target_type = ! empty( $args['target_type'] ) ? (string) $args['target_type'] : '';
		$status      = ( ! empty( $args['status'] ) && in_array( $args['status'], array( 'good', 'needs-improvement', 'poor' ), true ) ) ? $args['status'] : '';
		$search      = ! empty( $args['search'] ) ? sanitize_text_field( (string) $args['search'] ) : '';
		$search_like = '' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '';

		$type_mode = '';
		$type_val  = '';
		if ( 'custom_url' === $target_type ) {
			$type_mode = 'url';
		} elseif ( 0 === strpos( $target_type, 'tax:' ) ) {
			$type_mode = 'tax';
			$type_val  = sanitize_key( substr( $target_type, 4 ) );
		} elseif ( '' !== $target_type ) {
			$type_mode = 'post_type';
			$type_val  = sanitize_key( $target_type );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}pwl_wvt_history h
				LEFT JOIN {$wpdb->posts} p ON ( h.post_id > 0 AND p.ID = h.post_id )
				WHERE ( %d = 0 OR h.post_id = %d )
				AND ( %d = 0 OR h.term_id = %d )
				AND ( %s = '' OR h.strategy = %s )
				AND (
					%s = ''
					OR ( %s = 'url' AND h.object_type = 'url' )
					OR ( %s = 'tax' AND h.taxonomy = %s )
					OR ( %s = 'post_type' AND h.post_type = %s )
				)
				AND (
					%s = ''
					OR ( %s = 'good' AND h.performance_score >= 90 )
					OR ( %s = 'needs-improvement' AND h.performance_score >= 50 AND h.performance_score < 90 )
					OR ( %s = 'poor' AND h.performance_score IS NOT NULL AND h.performance_score < 50 )
				)
				AND ( %s = '' OR h.target_url LIKE %s OR h.post_type LIKE %s OR h.taxonomy LIKE %s OR p.post_title LIKE %s )",
				$post_id,
				$post_id,
				$term_id,
				$term_id,
				$strategy,
				$strategy,
				$type_mode,
				$type_mode,
				$type_mode,
				$type_val,
				$type_mode,
				$type_val,
				$status,
				$status,
				$status,
				$status,
				$search_like,
				$search_like,
				$search_like,
				$search_like,
				$search_like
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT h.* FROM {$wpdb->prefix}pwl_wvt_history h
				LEFT JOIN {$wpdb->posts} p ON ( h.post_id > 0 AND p.ID = h.post_id )
				WHERE ( %d = 0 OR h.post_id = %d )
				AND ( %d = 0 OR h.term_id = %d )
				AND ( %s = '' OR h.strategy = %s )
				AND (
					%s = ''
					OR ( %s = 'url' AND h.object_type = 'url' )
					OR ( %s = 'tax' AND h.taxonomy = %s )
					OR ( %s = 'post_type' AND h.post_type = %s )
				)
				AND (
					%s = ''
					OR ( %s = 'good' AND h.performance_score >= 90 )
					OR ( %s = 'needs-improvement' AND h.performance_score >= 50 AND h.performance_score < 90 )
					OR ( %s = 'poor' AND h.performance_score IS NOT NULL AND h.performance_score < 50 )
				)
				AND ( %s = '' OR h.target_url LIKE %s OR h.post_type LIKE %s OR h.taxonomy LIKE %s OR p.post_title LIKE %s )
				ORDER BY h.checked_at DESC, h.id DESC
				LIMIT %d OFFSET %d",
				$post_id,
				$post_id,
				$term_id,
				$term_id,
				$strategy,
				$strategy,
				$type_mode,
				$type_mode,
				$type_mode,
				$type_val,
				$type_mode,
				$type_val,
				$status,
				$status,
				$status,
				$status,
				$search_like,
				$search_like,
				$search_like,
				$search_like,
				$search_like,
				$per_page,
				$offset
			),
			ARRAY_A
		);

		return array(
			'items'       => is_array( $items ) ? $items : array(),
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => max( 1, (int) ceil( $total / $per_page ) ),
		);
	}

	/**
	 * Registers the Core Web Vitals Check History metabox on enabled post edit screens.
	 *
	 * @since 1.0.0
	 */
	public function register_history_metabox() {
		$settings = $this->settings->get_settings();
		if ( ! PWL_WVT_Settings::current_user_can_access() || empty( $settings['history_metabox'] ) || empty( $settings['post_types'] ) ) {
			return;
		}

		foreach ( $settings['post_types'] as $post_type ) {
			add_meta_box(
				'pwl-wvt-history-metabox',
				__( 'Core Web Vitals Check History', 'pwl-web-vitals-tracker' ),
				array( $this, 'render_post_history_metabox' ),
				$post_type,
				'normal',
				'default'
			);
		}
	}

	/**
	 * Renders the post edit screen Check History metabox with AJAX pagination and CSV export.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Post $post Current post object.
	 */
	public function render_post_history_metabox( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$result     = $this->query_history(
			array(
				'post_id'  => $post->ID,
				'page'     => 1,
				'per_page' => 10,
			)
		);
		$export_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'pwl_wvt_export_history',
					'post_id' => $post->ID,
				),
				admin_url( 'admin-post.php' )
			),
			'pwl_wvt_export_history'
		);
		?>
		<div class="pwl-wvt-history-metabox" data-post-id="<?php echo esc_attr( $post->ID ); ?>">
			<div class="pwl-wvt-history-toolbar">
				<span class="pwl-wvt-muted-note">
					<?php
					printf(
						/* translators: %d: total logged checks for this post */
						esc_html__( 'Total logged checks: %d', 'pwl-web-vitals-tracker' ),
						absint( $result['total'] )
					);
					?>
				</span>
				<a href="<?php echo esc_url( $export_url ); ?>" class="button button-secondary button-small">
					<?php esc_html_e( 'Export CSV', 'pwl-web-vitals-tracker' ); ?>
				</a>
			</div>

			<div class="pwl-wvt-history-table-wrap">
				<?php echo $this->render_history_rows_html( $result, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX handler returning paginated check history HTML for a post edit metabox.
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_post_history() {
		check_ajax_referer( 'pwl_wvt_ajax_nonce', 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$page    = isset( $_POST['page'] ) ? max( 1, absint( $_POST['page'] ) ) : 1;

		if ( ! $post_id || ! PWL_WVT_Settings::current_user_can_access() || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized request.', 'pwl-web-vitals-tracker' ) ), 403 );
		}

		$result = $this->query_history(
			array(
				'post_id'  => $post_id,
				'page'     => $page,
				'per_page' => 10,
			)
		);

		wp_send_json_success(
			array(
				'html' => $this->render_history_rows_html( $result, false ),
			)
		);
	}

	/**
	 * Renders the HTML table and pagination for history query results.
	 *
	 * @since 1.0.0
	 *
	 * @param array $result          Result from query_history().
	 * @param bool  $show_target     Whether to include URL column (true on global pages, false in post metabox).
	 * @param bool  $show_pagination Whether to render pagination controls.
	 * @param bool  $detailed        Whether to split scores, lab metrics, type, CrUX, and Checked By into separate columns.
	 * @return string Escaped HTML markup.
	 */
	public function render_history_rows_html( array $result, $show_target = true, $show_pagination = true, $detailed = false ) {
		$items       = $result['items'];
		$total       = (int) $result['total'];
		$page        = (int) $result['page'];
		$total_pages = (int) $result['total_pages'];

		ob_start();
		if ( empty( $items ) ) :
			?>
			<p class="pwl-wvt-muted-note pwl-wvt-url-empty">
				<?php esc_html_e( 'No check history recorded yet.', 'pwl-web-vitals-tracker' ); ?>
			</p>
			<?php
		else :
			$user_cache = array();
			?>
			<div class="pwl-wvt-history-table-scroll">
			<table class="widefat striped pwl-wvt-history-table<?php echo $detailed ? ' is-detailed' : ''; ?>">
				<thead>
					<tr>
						<?php if ( $show_target ) : ?>
							<th><?php esc_html_e( 'URL', 'pwl-web-vitals-tracker' ); ?></th>
						<?php endif; ?>
						<?php if ( $detailed ) : ?>
							<th><?php esc_html_e( 'Type', 'pwl-web-vitals-tracker' ); ?></th>
						<?php endif; ?>
						<th><?php esc_html_e( 'Device', 'pwl-web-vitals-tracker' ); ?></th>
						<?php if ( $detailed ) : ?>
							<th><?php esc_html_e( 'Perf', 'pwl-web-vitals-tracker' ); ?></th>
							<th><?php esc_html_e( 'Access', 'pwl-web-vitals-tracker' ); ?></th>
							<th><?php esc_html_e( 'BP', 'pwl-web-vitals-tracker' ); ?></th>
							<th><?php esc_html_e( 'SEO', 'pwl-web-vitals-tracker' ); ?></th>
							<th><?php esc_html_e( 'CrUX', 'pwl-web-vitals-tracker' ); ?></th>
							<th><?php esc_html_e( 'LCP', 'pwl-web-vitals-tracker' ); ?></th>
							<th><?php esc_html_e( 'CLS', 'pwl-web-vitals-tracker' ); ?></th>
							<th><?php esc_html_e( 'TBT', 'pwl-web-vitals-tracker' ); ?></th>
							<th><?php esc_html_e( 'FCP', 'pwl-web-vitals-tracker' ); ?></th>
							<th><?php esc_html_e( 'SI', 'pwl-web-vitals-tracker' ); ?></th>
							<th><?php esc_html_e( 'TTFB', 'pwl-web-vitals-tracker' ); ?></th>
							<th><?php esc_html_e( 'Checked By', 'pwl-web-vitals-tracker' ); ?></th>
						<?php else : ?>
							<th><?php esc_html_e( 'Scores', 'pwl-web-vitals-tracker' ); ?></th>
							<th><?php esc_html_e( 'Lab Metrics', 'pwl-web-vitals-tracker' ); ?></th>
						<?php endif; ?>
						<th><?php esc_html_e( 'Checked At', 'pwl-web-vitals-tracker' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $items as $row ) : ?>
						<?php
						$perf = isset( $row['performance_score'] ) && null !== $row['performance_score'] ? (int) $row['performance_score'] : null;
						$acc  = isset( $row['accessibility_score'] ) && null !== $row['accessibility_score'] ? (int) $row['accessibility_score'] : null;
						$bp   = isset( $row['best_practices_score'] ) && null !== $row['best_practices_score'] ? (int) $row['best_practices_score'] : null;
						$seo  = isset( $row['seo_score'] ) && null !== $row['seo_score'] ? (int) $row['seo_score'] : null;

						$perf_class = 'unknown';
						if ( null !== $perf ) {
							$perf_class = $perf >= 90 ? 'good' : ( $perf >= 50 ? 'needs-improvement' : 'poor' );
						}

						$metrics_parts = array();
						foreach ( array( 'LCP' => 'lcp', 'CLS' => 'cls', 'TBT' => 'tbt', 'TTFB' => 'ttfb' ) as $m_label => $m_key ) {
							if ( isset( $row[ $m_key ] ) && '' !== (string) $row[ $m_key ] ) {
								$metrics_parts[] = $m_label . ' ' . $row[ $m_key ];
							}
						}
						?>
						<tr>
							<?php if ( $show_target ) : ?>
								<td>
									<a href="<?php echo esc_url( $row['target_url'] ); ?>" target="_blank" rel="noopener noreferrer">
										<?php echo esc_html( (string) $row['target_url'] ); ?>
									</a>
								</td>
							<?php endif; ?>
							<?php if ( $detailed ) : ?>
								<td>
									<span class="pwl-wvt-muted-note">
										<?php
										if ( ! empty( $row['post_type'] ) ) {
											$pt_obj = get_post_type_object( (string) $row['post_type'] );
											$pt_lbl = $pt_obj ? $pt_obj->labels->singular_name : $row['post_type'];
											echo esc_html( sprintf( '%s (#%d)', $pt_lbl, (int) $row['post_id'] ) );
										} elseif ( ! empty( $row['taxonomy'] ) ) {
											$tax_obj = get_taxonomy( (string) $row['taxonomy'] );
											$tax_lbl = $tax_obj ? $tax_obj->labels->singular_name : $row['taxonomy'];
											echo esc_html( sprintf( '%s (#%d)', $tax_lbl, (int) $row['term_id'] ) );
										} else {
											esc_html_e( 'Custom URL', 'pwl-web-vitals-tracker' );
										}
										?>
									</span>
								</td>
							<?php endif; ?>
							<td>
								<span class="pwl-wvt-badge pwl-wvt-status-<?php echo esc_attr( $perf_class ); ?>">
									<span class="dashicons <?php echo 'desktop' === $row['strategy'] ? 'dashicons-desktop' : 'dashicons-smartphone'; ?>" aria-hidden="true"></span>
									<span><?php echo 'desktop' === $row['strategy'] ? esc_html__( 'Desktop', 'pwl-web-vitals-tracker' ) : esc_html__( 'Mobile', 'pwl-web-vitals-tracker' ); ?></span>
								</span>
							</td>
							<?php if ( $detailed ) : ?>
								<?php foreach ( array( $perf, $acc, $bp, $seo ) as $cat_score ) : ?>
									<?php
									$cat_cls = 'unknown';
									if ( null !== $cat_score ) {
										$cat_cls = $cat_score >= 90 ? 'good' : ( $cat_score >= 50 ? 'needs-improvement' : 'poor' );
									}
									?>
									<td>
										<?php if ( null !== $cat_score ) : ?>
											<span class="pwl-wvt-badge pwl-wvt-status-<?php echo esc_attr( $cat_cls ); ?>"><?php echo esc_html( (string) $cat_score ); ?></span>
										<?php else : ?>
											<span class="pwl-wvt-muted-note">—</span>
										<?php endif; ?>
									</td>
								<?php endforeach; ?>
								<td>
									<?php
									$crux = (string) ( $row['crux_status'] ?? 'unknown' );
									if ( 'good' === $crux ) {
										echo '<span class="pwl-wvt-badge pwl-wvt-status-good">' . esc_html__( 'Passed', 'pwl-web-vitals-tracker' ) . '</span>';
									} elseif ( 'needs-improvement' === $crux ) {
										echo '<span class="pwl-wvt-badge pwl-wvt-status-needs-improvement">' . esc_html__( 'Needs Imp.', 'pwl-web-vitals-tracker' ) . '</span>';
									} elseif ( 'poor' === $crux ) {
										echo '<span class="pwl-wvt-badge pwl-wvt-status-poor">' . esc_html__( 'Failed', 'pwl-web-vitals-tracker' ) . '</span>';
									} else {
										echo '<span class="pwl-wvt-muted-note">—</span>';
									}
									?>
								</td>
								<?php foreach ( array( 'lcp', 'cls', 'tbt', 'fcp', 'si', 'ttfb' ) as $metric_col ) : ?>
									<?php $metric_val = isset( $row[ $metric_col ] ) ? (string) $row[ $metric_col ] : ''; ?>
									<td>
										<span class="pwl-wvt-muted-note"><?php echo esc_html( '' !== $metric_val ? $metric_val : '—' ); ?></span>
									</td>
								<?php endforeach; ?>
								<td>
									<?php
									$uid = ! empty( $row['checked_by'] ) ? (int) $row['checked_by'] : 0;
									if ( $uid > 0 && ! array_key_exists( $uid, $user_cache ) ) {
										$user_obj           = get_userdata( $uid );
										$user_cache[ $uid ] = $user_obj ? $user_obj->display_name : sprintf( '#%d', $uid );
									}
									?>
									<span><?php echo esc_html( $uid > 0 ? $user_cache[ $uid ] : '—' ); ?></span>
								</td>
							<?php else : ?>
								<td>
									<?php
									$score_parts = array();
									if ( null !== $perf ) {
										$score_parts[] = 'Perf ' . $perf;
									}
									if ( null !== $acc ) {
										$score_parts[] = 'Access ' . $acc;
									}
									if ( null !== $bp ) {
										$score_parts[] = 'BP ' . $bp;
									}
									if ( null !== $seo ) {
										$score_parts[] = 'SEO ' . $seo;
									}
									echo esc_html( ! empty( $score_parts ) ? implode( ' · ', $score_parts ) : '—' );
									?>
								</td>
								<td>
									<span class="pwl-wvt-muted-note">
										<?php echo esc_html( ! empty( $metrics_parts ) ? implode( ' · ', $metrics_parts ) : '—' ); ?>
									</span>
								</td>
							<?php endif; ?>
							<td>
								<span class="pwl-wvt-muted-note">
									<?php
									$formatted_dt = mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (string) $row['checked_at'] );
									echo esc_html( $formatted_dt ? $formatted_dt : (string) $row['checked_at'] );
									?>
								</span>
								<?php if ( ! empty( $row['from_cache'] ) ) : ?>
									<span class="pwl-wvt-muted-note"><?php esc_html_e( '(Cached)', 'pwl-web-vitals-tracker' ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			</div>

			<?php if ( $show_pagination && $total_pages > 1 ) : ?>
				<div class="pwl-wvt-history-pagination" data-total-pages="<?php echo esc_attr( $total_pages ); ?>">
					<span class="pwl-wvt-muted-note">
						<?php
						printf(
							/* translators: 1: current page, 2: total pages, 3: total rows */
							esc_html__( 'Page %1$d of %2$d (%3$d total)', 'pwl-web-vitals-tracker' ),
							absint( $page ),
							absint( $total_pages ),
							absint( $total )
						);
						?>
					</span>
					<div class="pwl-wvt-history-page-btns">
						<?php if ( $show_target ) : ?>
							<?php
							$base_url = remove_query_arg( 'history_page' );
							if ( $page > 1 ) :
								?>
								<a class="button button-small" href="<?php echo esc_url( add_query_arg( 'history_page', $page - 1, $base_url ) ); ?>">&laquo; <?php esc_html_e( 'Previous', 'pwl-web-vitals-tracker' ); ?></a>
							<?php endif; ?>
							<?php if ( $page < $total_pages ) : ?>
								<a class="button button-small" href="<?php echo esc_url( add_query_arg( 'history_page', $page + 1, $base_url ) ); ?>"><?php esc_html_e( 'Next', 'pwl-web-vitals-tracker' ); ?> &raquo;</a>
							<?php endif; ?>
						<?php else : ?>
							<button
								type="button"
								class="button button-small pwl-wvt-history-page-btn"
								data-page="<?php echo esc_attr( max( 1, $page - 1 ) ); ?>"
								<?php disabled( $page <= 1 ); ?>
							>&laquo; <?php esc_html_e( 'Previous', 'pwl-web-vitals-tracker' ); ?></button>
							<button
								type="button"
								class="button button-small pwl-wvt-history-page-btn"
								data-page="<?php echo esc_attr( min( $total_pages, $page + 1 ) ); ?>"
								<?php disabled( $page >= $total_pages ); ?>
							><?php esc_html_e( 'Next', 'pwl-web-vitals-tracker' ); ?> &raquo;</button>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>
			<?php
		endif;
		return (string) ob_get_clean();
	}

	/**
	 * Streams check history as a downloadable CSV file.
	 *
	 * @since 1.0.0
	 */
	public function handle_export_csv() {
		check_admin_referer( 'pwl_wvt_export_history' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;

		if ( ! PWL_WVT_Settings::current_user_can_access() ) {
			wp_die( esc_html__( 'Unauthorized request.', 'pwl-web-vitals-tracker' ), '', array( 'response' => 403 ) );
		}

		if ( $post_id ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				wp_die( esc_html__( 'Unauthorized request.', 'pwl-web-vitals-tracker' ), '', array( 'response' => 403 ) );
			}
		}

		global $wpdb;
		$this->maybe_install_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}pwl_wvt_history WHERE ( %d = 0 OR post_id = %d ) ORDER BY checked_at DESC, id DESC",
				$post_id,
				$post_id
			),
			ARRAY_A
		);

		$filename = $post_id
			? sprintf( 'pwl-wvt-history-post-%d-%s.csv', $post_id, gmdate( 'Y-m-d' ) )
			: sprintf( 'pwl-wvt-history-%s.csv', gmdate( 'Y-m-d' ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );

		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			exit;
		}

		fputcsv(
			$out,
			array(
				'ID',
				'Object Type',
				'Post ID',
				'Term ID',
				'Post Type',
				'Taxonomy',
				'URL',
				'Strategy',
				'Performance',
				'Accessibility',
				'Best Practices',
				'SEO',
				'CrUX Status',
				'LCP',
				'CLS',
				'TBT',
				'FCP',
				'Speed Index',
				'TTFB',
				'From Cache',
				'Checked At',
			)
		);

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				fputcsv(
					$out,
					array(
						(int) $row['id'],
						(string) $row['object_type'],
						(int) $row['post_id'],
						(int) $row['term_id'],
						(string) $row['post_type'],
						(string) $row['taxonomy'],
						self::escape_csv_cell( (string) $row['target_url'] ),
						(string) $row['strategy'],
						null !== $row['performance_score'] ? (int) $row['performance_score'] : '',
						null !== $row['accessibility_score'] ? (int) $row['accessibility_score'] : '',
						null !== $row['best_practices_score'] ? (int) $row['best_practices_score'] : '',
						null !== $row['seo_score'] ? (int) $row['seo_score'] : '',
						(string) $row['crux_status'],
						self::escape_csv_cell( (string) $row['lcp'] ),
						self::escape_csv_cell( (string) $row['cls'] ),
						self::escape_csv_cell( (string) $row['tbt'] ),
						self::escape_csv_cell( (string) $row['fcp'] ),
						self::escape_csv_cell( (string) $row['si'] ),
						self::escape_csv_cell( (string) $row['ttfb'] ),
						! empty( $row['from_cache'] ) ? 'Yes' : 'No',
						(string) $row['checked_at'],
					)
				);
			}
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Resolves an internal URL to a WordPress post or taxonomy term object.
	 *
	 * @since 1.0.0
	 *
	 * @param string $target_url Checked URL.
	 * @return array Array with object_type ('post', 'term', or 'url'), object_id, post_type, taxonomy.
	 */
	public static function resolve_internal_object_from_url( $target_url ) {
		$default = array(
			'object_type' => 'url',
			'object_id'   => 0,
			'post_type'   => '',
			'taxonomy'    => '',
		);

		$target_url = trim( (string) $target_url );
		if ( '' === $target_url ) {
			return $default;
		}

		$prepared_target = trailingslashit( PWL_WVT_API::prepare_target_url( $target_url ) );
		$prepared_home   = trailingslashit( PWL_WVT_API::prepare_target_url( home_url( '/' ) ) );
		$target_host     = wp_parse_url( $prepared_target, PHP_URL_HOST );
		$prepared_host   = wp_parse_url( $prepared_home, PHP_URL_HOST );
		$local_home_host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );

		// Only resolve URLs belonging to this site (live or local host).
		if ( ! $target_host || ( $target_host !== $prepared_host && $target_host !== $local_home_host ) ) {
			return $default;
		}

		$post_id = self::resolve_post_id_from_url( $target_url );
		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( $post instanceof WP_Post ) {
				return array(
					'object_type' => 'post',
					'object_id'   => (int) $post_id,
					'post_type'   => (string) $post->post_type,
					'taxonomy'    => '',
				);
			}
		}

		// Try matching a public taxonomy term archive by slug from the URL path.
		$path = trim( (string) wp_parse_url( $prepared_target, PHP_URL_PATH ), '/' );
		if ( '' !== $path ) {
			$segments = explode( '/', $path );
			$slug     = sanitize_title( end( $segments ) );
			if ( '' !== $slug ) {
				$taxonomies = get_taxonomies( array( 'public' => true ), 'names' );
				foreach ( $taxonomies as $tax_name ) {
					$term = get_term_by( 'slug', $slug, $tax_name );
					if ( $term instanceof WP_Term ) {
						$term_link = get_term_link( $term );
						if ( ! is_wp_error( $term_link ) && trailingslashit( PWL_WVT_API::prepare_target_url( $term_link ) ) === $prepared_target ) {
							return array(
								'object_type' => 'term',
								'object_id'   => (int) $term->term_id,
								'post_type'   => '',
								'taxonomy'    => (string) $term->taxonomy,
							);
						}
					}
				}
			}
		}

		return $default;
	}

	/**
	 * Resolves a post ID from a target URL, including static homepage URLs.
	 *
	 * @since 1.0.0
	 *
	 * @param string $target_url Checked URL.
	 * @return int Post ID or 0 if not matched.
	 */
	private static function resolve_post_id_from_url( $target_url ) {
		$target_url = trim( (string) $target_url );
		if ( '' === $target_url ) {
			return 0;
		}

		$post_id = url_to_postid( $target_url );
		if ( $post_id > 0 ) {
			return (int) $post_id;
		}

		$prepared_home = trailingslashit( PWL_WVT_API::prepare_target_url( home_url( '/' ) ) );
		if ( trailingslashit( $target_url ) === $prepared_home && 'page' === get_option( 'show_on_front' ) ) {
			return absint( get_option( 'page_on_front' ) );
		}

		// Also try mapping rewritten live host back to local home_url() for url_to_postid().
		$home_host     = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$prepared_host = wp_parse_url( $prepared_home, PHP_URL_HOST );
		if ( $home_host && $prepared_host && $home_host !== $prepared_host ) {
			$local_url = str_replace( '://' . $prepared_host, '://' . $home_host, $target_url );
			$post_id   = url_to_postid( $local_url );
			if ( $post_id > 0 ) {
				return (int) $post_id;
			}
		}

		return 0;
	}

	/**
	 * Prefixes formula-like CSV cell values to prevent spreadsheet formula injection.
	 *
	 * @since 1.0.0
	 *
	 * @param string $value Raw cell value.
	 * @return string
	 */
	private static function escape_csv_cell( $value ) {
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@' ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}
}
