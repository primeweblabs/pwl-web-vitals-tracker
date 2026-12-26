<?php
/**
 * Plugin settings management for PWL Web Vitals Tracker.
 *
 * @package PWL_Web_Vitals_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles plugin settings registration, sanitization, and the tabbed settings admin page.
 *
 * @since 1.0.0
 */
class PWL_WVT_Settings {

	/**
	 * Settings page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'pwl-wvt-settings';

	/**
	 * Tools URL Checker page slug.
	 *
	 * @var string
	 */
	const CHECKER_PAGE_SLUG = 'pwl-wvt-checker';

	/**
	 * Logs subpage slug.
	 *
	 * @var string
	 */
	const LOGS_PAGE_SLUG = 'pwl-wvt-logs';

	/**
	 * About subpage slug.
	 *
	 * @var string
	 */
	const ABOUT_PAGE_SLUG = 'pwl-wvt-about';

	/**
	 * Option group name for the Settings API.
	 *
	 * @var string
	 */
	const OPTION_GROUP = 'pwl_wvt_settings_group';

	/**
	 * Prefix used to identify encrypted API key payloads stored in wp_options.
	 *
	 * @var string
	 */
	const ENCRYPTED_PREFIX = 'enc:v1:';

	/**
	 * Fallback OpenSSL prefix when libsodium is unavailable.
	 *
	 * @var string
	 */
	const OPENSSL_PREFIX = 'enc:v1o:';

	/**
	 * Registers admin hooks for the settings page and plugin action links.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_pwl_wvt_clear_cache', array( $this, 'handle_clear_cache' ) );
		add_action( 'admin_post_pwl_wvt_reset_settings', array( $this, 'handle_reset_settings' ) );
		add_action( 'admin_notices', array( $this, 'render_action_notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PWL_WVT_PLUGIN_FILE ), array( $this, 'add_plugin_action_links' ) );
	}

	/**
	 * Clears all cached PageSpeed transients and saved post/term CWV summaries.
	 */
	public function handle_clear_cache() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'pwl-web-vitals-tracker' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'pwl_wvt_clear_cache' );

		global $wpdb;
		$like_val     = $wpdb->esc_like( '_transient_pwl_wvt_' ) . '%';
		$like_timeout = $wpdb->esc_like( '_transient_timeout_pwl_wvt_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $like_val, $like_timeout ) );

		PWL_WVT_History::clear_all_results();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => self::PAGE_SLUG,
					'pwl_wvt_notice' => 'cache_cleared',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Resets plugin settings back to defaults while preserving any saved API key.
	 */
	public function handle_reset_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'pwl-web-vitals-tracker' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'pwl_wvt_reset_settings' );

		$existing = get_option( PWL_WVT_OPTION_NAME, array() );
		$defaults = self::get_default_settings();
		if ( is_array( $existing ) && ! empty( $existing['api_key'] ) ) {
			$defaults['api_key'] = $existing['api_key'];
		}
		update_option( PWL_WVT_OPTION_NAME, $defaults, false );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => self::PAGE_SLUG,
					'pwl_wvt_notice' => 'settings_reset',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Displays admin notices after Clear Cache or Reset to Defaults actions.
	 */
	public function render_action_notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$notice = isset( $_GET['pwl_wvt_notice'] ) ? sanitize_key( wp_unslash( $_GET['pwl_wvt_notice'] ) ) : '';
		if ( self::PAGE_SLUG !== $page || '' === $notice ) {
			return;
		}

		if ( 'cache_cleared' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'All cached Core Web Vitals reports have been cleared.', 'pwl-web-vitals-tracker' ) . '</p></div>';
		} elseif ( 'settings_reset' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings have been reset to defaults (existing API key preserved).', 'pwl-web-vitals-tracker' ) . '</p></div>';
		}
	}

	/**
	 * Returns default settings for the plugin.
	 *
	 * @since 1.0.0
	 *
	 * @return array Default settings array.
	 */
	public static function get_default_settings() {
		return array(
			'api_key'            => '',
			'strategy'           => 'mobile',
			'cache_duration'     => 60,
			'categories'         => array( 'performance', 'accessibility', 'best-practices', 'seo' ),
			'report_sections'    => array(
				'crux_page',
				'crux_origin',
				'lab_metrics',
				'opportunities_diagnostics',
				'passed_audits',
				'not_applicable_audits',
				'environment_info',
			),
			'post_types'         => array( 'post', 'page' ),
			'taxonomies'         => array( 'category', 'post_tag' ),
			'listing_placements' => array( 'column' ),
			'editor_placements'  => array( 'below_url' ),
			'summary_categories' => array( 'performance' ),
			'show_last_checked'  => true,
			'admin_bar_enabled'  => true,
			'admin_bar_display'  => 'cwv_only',
			'log_history'            => true,
			'history_metabox'        => true,
			'history_retention_days' => 90,
			'allowed_roles'          => array( 'administrator' ),
			'button_label'       => '',
			'view_button_label'  => '',
		);
	}

	/**
	 * Retrieves merged plugin settings with defaults and legacy key migration applied.
	 *
	 * @since 1.0.0
	 *
	 * @return array Sanitized settings array.
	 */
	public function get_settings() {
		$defaults = self::get_default_settings();
		$saved    = get_option( PWL_WVT_OPTION_NAME, array() );

		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		// Migrate legacy single editor_placement string or old pre-1.0 keys to editor_placements array.
		if ( ! isset( $saved['editor_placements'] ) && isset( $saved['editor_placement'] ) && is_string( $saved['editor_placement'] ) ) {
			$saved['editor_placements'] = array( $saved['editor_placement'] );
		}

		$settings = wp_parse_args( $saved, $defaults );

		if ( ! is_array( $settings['editor_placements'] ) ) {
			$settings['editor_placements'] = array();
		} else {
			$valid_editor                  = array_keys( self::get_editor_placement_options() );
			$migrated                      = array();
			foreach ( $settings['editor_placements'] as $place_key ) {
				if ( 'near_permalink' === $place_key ) {
					$migrated[] = 'below_url';
				} elseif ( 'submitbox' === $place_key ) {
					$migrated[] = 'above_update';
				} elseif ( in_array( $place_key, $valid_editor, true ) ) {
					$migrated[] = $place_key;
				}
			}
			$settings['editor_placements'] = array_values( array_unique( $migrated ) );
		}
		if ( ! is_array( $settings['categories'] ) || empty( $settings['categories'] ) ) {
			$settings['categories'] = $defaults['categories'];
		}
		if ( ! is_array( $settings['report_sections'] ) ) {
			$settings['report_sections'] = array();
		}
		if ( ! is_array( $settings['summary_categories'] ) ) {
			$settings['summary_categories'] = $defaults['summary_categories'];
		}
		if ( ! is_array( $settings['post_types'] ) ) {
			$settings['post_types'] = $defaults['post_types'];
		}
		if ( ! is_array( $settings['taxonomies'] ) ) {
			$settings['taxonomies'] = $defaults['taxonomies'];
		}
		if ( ! is_array( $settings['listing_placements'] ) ) {
			$settings['listing_placements'] = array();
		}

		$settings['button_label']      = is_string( $settings['button_label'] ) ? $settings['button_label'] : '';
		$settings['view_button_label'] = is_string( $settings['view_button_label'] ) ? $settings['view_button_label'] : '';
		$settings['api_key']           = $this->resolve_api_key( is_string( $settings['api_key'] ) ? $settings['api_key'] : '' );

		return $settings;
	}

	/**
	 * Checks whether the API key is defined via the PWL_WVT_API_KEY constant in wp-config.php.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function has_constant_api_key() {
		return defined( 'PWL_WVT_API_KEY' ) && is_string( PWL_WVT_API_KEY ) && '' !== trim( PWL_WVT_API_KEY );
	}

	/**
	 * Returns the active decrypted API key (constant override takes precedence over encrypted DB value).
	 *
	 * @since 1.0.0
	 *
	 * @return string Plaintext API key or empty string.
	 */
	public function get_api_key() {
		if ( self::has_constant_api_key() ) {
			return trim( PWL_WVT_API_KEY );
		}

		$saved = get_option( PWL_WVT_OPTION_NAME, array() );
		$raw   = ( is_array( $saved ) && isset( $saved['api_key'] ) && is_string( $saved['api_key'] ) ) ? $saved['api_key'] : '';

		return self::decrypt_api_key( $raw );
	}

	/**
	 * Returns a masked representation of the active API key for safe display in admin UI.
	 *
	 * @since 1.0.0
	 *
	 * @return string Masked key (e.g., '••••••••1234') or empty string if no key is set.
	 */
	public function get_masked_api_key() {
		$key = $this->get_api_key();
		if ( '' === $key ) {
			return '';
		}

		if ( strlen( $key ) <= 6 ) {
			return '••••';
		}

		return '••••••••' . substr( $key, -4 );
	}

	/**
	 * Resolves the effective API key from constant override or encrypted stored value.
	 *
	 * @since 1.0.0
	 *
	 * @param string $stored_value Raw stored api_key option value.
	 * @return string Plaintext API key for server-side requests.
	 */
	private function resolve_api_key( $stored_value ) {
		if ( self::has_constant_api_key() ) {
			return trim( PWL_WVT_API_KEY );
		}

		return self::decrypt_api_key( $stored_value );
	}

	/**
	 * Ensures WordPress's sodium_compat library is loaded if PHP's native sodium extension is absent.
	 *
	 * @since 1.0.0
	 */
	private static function ensure_sodium_loaded() {
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			return;
		}

		if ( defined( 'ABSPATH' ) && defined( 'WPINC' ) ) {
			$compat_file = ABSPATH . WPINC . '/sodium_compat/autoload.php';
			if ( file_exists( $compat_file ) ) {
				require_once $compat_file;
			}
		}
	}

	/**
	 * Derives a 32-byte encryption key from WordPress authentication salts.
	 *
	 * @since 1.0.0
	 *
	 * @return string 32-byte binary key.
	 */
	private static function derive_encryption_key() {
		$salt = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : ( defined( 'AUTH_KEY' ) ? AUTH_KEY : 'pwl-wvt-fallback' );
		return hash( 'sha256', $salt . '|pwl_wvt_api_key', true );
	}

	/**
	 * Encrypts a plaintext API key for database storage.
	 *
	 * @since 1.0.0
	 *
	 * @param string $plain_key Plaintext API key.
	 * @return string Encrypted payload or empty string.
	 */
	public static function encrypt_api_key( $plain_key ) {
		$plain_key = trim( (string) $plain_key );
		if ( '' === $plain_key ) {
			return '';
		}

		if ( 0 === strpos( $plain_key, self::ENCRYPTED_PREFIX ) || 0 === strpos( $plain_key, self::OPENSSL_PREFIX ) ) {
			return $plain_key;
		}

		self::ensure_sodium_loaded();
		$key = self::derive_encryption_key();

		if ( function_exists( 'sodium_crypto_secretbox' ) && defined( 'SODIUM_CRYPTO_SECRETBOX_NONCEBYTES' ) ) {
			try {
				$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
				$cipher = sodium_crypto_secretbox( $plain_key, $nonce, $key );
				return self::ENCRYPTED_PREFIX . base64_encode( $nonce . $cipher );
			} catch ( Throwable $e ) {
				// Fall through to OpenSSL fallback.
			}
		}

		if ( function_exists( 'openssl_encrypt' ) && in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
			try {
				$iv     = random_bytes( 12 );
				$tag    = '';
				$cipher = openssl_encrypt( $plain_key, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16 );
				if ( false !== $cipher && 16 === strlen( $tag ) ) {
					return self::OPENSSL_PREFIX . base64_encode( $iv . $tag . $cipher );
				}
			} catch ( Throwable $e ) {
				// Ignore failure and return plaintext fallback below.
			}
		}

		return $plain_key;
	}

	/**
	 * Decrypts an encrypted API key from database storage (passes through legacy plaintext values).
	 *
	 * @since 1.0.0
	 *
	 * @param string $stored_value Raw stored value.
	 * @return string Plaintext API key or empty string on decryption failure.
	 */
	public static function decrypt_api_key( $stored_value ) {
		if ( ! is_string( $stored_value ) || '' === $stored_value ) {
			return '';
		}

		if ( 0 === strpos( $stored_value, self::ENCRYPTED_PREFIX ) ) {
			self::ensure_sodium_loaded();
			if ( ! function_exists( 'sodium_crypto_secretbox_open' ) || ! defined( 'SODIUM_CRYPTO_SECRETBOX_NONCEBYTES' ) ) {
				return '';
			}

			$raw = base64_decode( substr( $stored_value, strlen( self::ENCRYPTED_PREFIX ) ), true );
			if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
				return '';
			}

			$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

			try {
				$plain = sodium_crypto_secretbox_open( $cipher, $nonce, self::derive_encryption_key() );
				return is_string( $plain ) ? $plain : '';
			} catch ( Throwable $e ) {
				return '';
			}
		}

		if ( 0 === strpos( $stored_value, self::OPENSSL_PREFIX ) ) {
			if ( ! function_exists( 'openssl_decrypt' ) ) {
				return '';
			}

			$raw = base64_decode( substr( $stored_value, strlen( self::OPENSSL_PREFIX ) ), true );
			if ( false === $raw || strlen( $raw ) <= 28 ) {
				return '';
			}

			$iv     = substr( $raw, 0, 12 );
			$tag    = substr( $raw, 12, 16 );
			$cipher = substr( $raw, 28 );

			$plain = openssl_decrypt( $cipher, 'aes-256-gcm', self::derive_encryption_key(), OPENSSL_RAW_DATA, $iv, $tag );
			return is_string( $plain ) ? $plain : '';
		}

		return $stored_value;
	}

	/**
	 * Returns a single setting value by key.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value if key is missing.
	 * @return mixed
	 */
	public function get_setting( $key, $default = null ) {
		$settings = $this->get_settings();
		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $default;
	}

	/**
	 * Adds a Settings link on the Plugins list screen.
	 *
	 * @since 1.0.0
	 *
	 * @param array $links Existing plugin action links.
	 * @return array Modified action links.
	 */
	public function add_plugin_action_links( $links ) {
		$settings_url  = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		$settings_link = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'pwl-web-vitals-tracker' ) . '</a>';
		$links[]       = $settings_link;
		return $links;
	}

	/**
	 * Registers the plugin settings page under Settings.
	 *
	 * @since 1.0.0
	 */
	public function register_settings_page() {
		$can_access = self::current_user_can_access();

		if ( $can_access ) {
			add_menu_page(
				__( 'PWL Web Vitals Tracker', 'pwl-web-vitals-tracker' ),
				__( 'PWL Web Vitals', 'pwl-web-vitals-tracker' ),
				'read',
				self::CHECKER_PAGE_SLUG,
				array( $this, 'render_checker_page' ),
				'dashicons-performance',
				81
			);

			add_submenu_page(
				self::CHECKER_PAGE_SLUG,
				__( 'PWL Web Vitals Tracker', 'pwl-web-vitals-tracker' ),
				__( 'Check CWV Score', 'pwl-web-vitals-tracker' ),
				'read',
				self::CHECKER_PAGE_SLUG,
				array( $this, 'render_checker_page' )
			);

			add_submenu_page(
				self::CHECKER_PAGE_SLUG,
				__( 'PWL Web Vitals Logs', 'pwl-web-vitals-tracker' ),
				__( 'Logs', 'pwl-web-vitals-tracker' ),
				'read',
				self::LOGS_PAGE_SLUG,
				array( $this, 'render_logs_page' )
			);

			add_submenu_page(
				self::CHECKER_PAGE_SLUG,
				__( 'PWL Web Vitals Tracker Settings', 'pwl-web-vitals-tracker' ),
				__( 'Settings', 'pwl-web-vitals-tracker' ),
				'manage_options',
				self::PAGE_SLUG,
				array( $this, 'render_settings_page' )
			);

			add_submenu_page(
				self::CHECKER_PAGE_SLUG,
				__( 'About PWL Web Vitals Tracker', 'pwl-web-vitals-tracker' ),
				__( 'About', 'pwl-web-vitals-tracker' ),
				'read',
				self::ABOUT_PAGE_SLUG,
				array( $this, 'render_about_page' )
			);
		}
	}

	/**
	 * Returns all registered WordPress user roles as role_slug => role_name.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function get_available_roles() {
		$wp_roles = wp_roles();
		if ( ! $wp_roles instanceof WP_Roles ) {
			return array( 'administrator' => __( 'Administrator', 'pwl-web-vitals-tracker' ) );
		}

		$roles = array();
		foreach ( $wp_roles->get_names() as $role_slug => $role_name ) {
			$roles[ sanitize_key( $role_slug ) ] = translate_user_role( $role_name );
		}
		return $roles;
	}

	/**
	 * Checks whether the current logged-in user has access to PWL Web Vitals Tracker features.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function current_user_can_access() {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		$user = wp_get_current_user();
		if ( ! $user instanceof WP_User || empty( $user->roles ) ) {
			return false;
		}

		$raw = get_option( PWL_WVT_OPTION_NAME, array() );
		$allowed_roles = ( is_array( $raw ) && isset( $raw['allowed_roles'] ) && is_array( $raw['allowed_roles'] ) )
			? $raw['allowed_roles']
			: array( 'administrator' );

		return ! empty( array_intersect( (array) $user->roles, $allowed_roles ) );
	}

	/**
	 * Registers settings via the WordPress Settings API.
	 *
	 * @since 1.0.0
	 */
	public function register_settings() {
		register_setting(
			self::OPTION_GROUP,
			PWL_WVT_OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => self::get_default_settings(),
			)
		);
	}

	/**
	 * Returns all supported Google PageSpeed Insights Lighthouse categories.
	 *
	 * @since 1.0.0
	 *
	 * @return array Category slug => array( 'label' => ..., 'short' => ..., 'description' => ... ).
	 */
	public static function get_available_categories() {
		return array(
			'performance'    => array(
				'label'       => __( 'Performance', 'pwl-web-vitals-tracker' ),
				'short'       => __( 'Perf', 'pwl-web-vitals-tracker' ),
				'description' => __( 'Core Web Vitals (CrUX field data), Lighthouse speed metrics, opportunities, and diagnostics.', 'pwl-web-vitals-tracker' ),
			),
			'accessibility'  => array(
				'label'       => __( 'Accessibility', 'pwl-web-vitals-tracker' ),
				'short'       => __( 'Access', 'pwl-web-vitals-tracker' ),
				'description' => __( 'Contrast, ARIA attributes, labels, keyboard navigation, and screen-reader checks.', 'pwl-web-vitals-tracker' ),
			),
			'best-practices' => array(
				'label'       => __( 'Best Practices', 'pwl-web-vitals-tracker' ),
				'short'       => __( 'BP', 'pwl-web-vitals-tracker' ),
				'description' => __( 'HTTPS usage, console errors, deprecated APIs, image aspect ratios, and security checks.', 'pwl-web-vitals-tracker' ),
			),
			'seo'            => array(
				'label'       => __( 'SEO', 'pwl-web-vitals-tracker' ),
				'short'       => __( 'SEO', 'pwl-web-vitals-tracker' ),
				'description' => __( 'Meta descriptions, crawlability, canonical links, structured data, and mobile friendliness.', 'pwl-web-vitals-tracker' ),
			),
		);
	}

	/**
	 * Returns configurable report detail sections for the results modal.
	 *
	 * @since 1.0.0
	 *
	 * @return array Section key => array( 'label' => ..., 'description' => ... ).
	 */
	public static function get_report_section_options() {
		return array(
			'crux_page'                 => array(
				'label'       => __( 'CrUX Field Data (This URL)', 'pwl-web-vitals-tracker' ),
				'description' => __( 'Real-user Core Web Vitals (LCP, INP, CLS, FCP, TTFB) with distribution bars.', 'pwl-web-vitals-tracker' ),
			),
			'crux_origin'               => array(
				'label'       => __( 'CrUX Origin Summary (Domain)', 'pwl-web-vitals-tracker' ),
				'description' => __( 'Domain-wide Chrome UX Report field metrics switcher alongside This URL.', 'pwl-web-vitals-tracker' ),
			),
			'lab_metrics'               => array(
				'label'       => __( 'Lab Metrics & Screenshot', 'pwl-web-vitals-tracker' ),
				'description' => __( 'Lighthouse lab metrics (FCP, LCP, TBT, CLS, Speed Index, TTI, TTFB) and page thumbnail.', 'pwl-web-vitals-tracker' ),
			),
			'opportunities_diagnostics' => array(
				'label'       => __( 'Opportunities & Diagnostics', 'pwl-web-vitals-tracker' ),
				'description' => __( 'Actionable audits, time/byte savings, and expandable resource detail tables.', 'pwl-web-vitals-tracker' ),
			),
			'passed_audits'             => array(
				'label'       => __( 'Passed Audits', 'pwl-web-vitals-tracker' ),
				'description' => __( 'Collapsible list of passed audits per category.', 'pwl-web-vitals-tracker' ),
			),
			'not_applicable_audits'     => array(
				'label'       => __( 'Not Applicable & Manual Audits', 'pwl-web-vitals-tracker' ),
				'description' => __( 'Collapsible list of audits marked Not Applicable, Informative, or Manual.', 'pwl-web-vitals-tracker' ),
			),
			'environment_info'          => array(
				'label'       => __( 'Environment & Metadata', 'pwl-web-vitals-tracker' ),
				'description' => __( 'Final URL, capture time, Lighthouse version, user agent, and device emulation details.', 'pwl-web-vitals-tracker' ),
			),
		);
	}

	/**
	 * Returns all public post types eligible for Core Web Vitals checks.
	 *
	 * @since 1.0.0
	 *
	 * @return WP_Post_Type[] Associative array of post type objects keyed by name.
	 */
	public static function get_available_post_types() {
		$post_types = get_post_types(
			array(
				'public'  => true,
				'show_ui' => true,
			),
			'objects'
		);

		unset( $post_types['attachment'] );

		return $post_types;
	}

	/**
	 * Returns all public taxonomies eligible for Core Web Vitals checks.
	 *
	 * @since 1.0.0
	 *
	 * @return WP_Taxonomy[] Associative array of taxonomy objects keyed by name.
	 */
	public static function get_available_taxonomies() {
		$taxonomies = get_taxonomies(
			array(
				'public'  => true,
				'show_ui' => true,
			),
			'objects'
		);

		unset( $taxonomies['post_format'] );

		return $taxonomies;
	}

	/**
	 * Returns available placement choices for listing pages.
	 *
	 * @since 1.0.0
	 *
	 * @return array Placement key => array( 'label' => ..., 'description' => ... ).
	 */
	public static function get_listing_placement_options() {
		return array(
			'row_actions' => array(
				'label'       => __( 'Post / Page Row Actions', 'pwl-web-vitals-tracker' ),
				'description' => __( 'Adds check and view links below each item title on listing screens.', 'pwl-web-vitals-tracker' ),
			),
			'column'      => array(
				'label'       => __( 'Core Web Vitals Table Column', 'pwl-web-vitals-tracker' ),
				'description' => __( 'Adds a dedicated column showing Mobile & Desktop scores, last checked time, and Check / View buttons.', 'pwl-web-vitals-tracker' ),
			),
		);
	}

	/**
	 * Returns the two single-select placement choices for editing pages.
	 *
	 * @since 1.0.0
	 *
	 * @return array Placement key => array( 'label' => ..., 'description' => ... ).
	 */
	public static function get_editor_placement_options() {
		return array(
			'below_url'    => array(
				'label'       => __( 'Below URL / Permalink', 'pwl-web-vitals-tracker' ),
				'description' => __( 'Places scores and Check / View buttons right below the Permalink field in Classic Editor and in the Document Summary panel in Block Editor.', 'pwl-web-vitals-tracker' ),
			),
			'above_update' => array(
				'label'       => __( 'Above Update / Publish Button', 'pwl-web-vitals-tracker' ),
				'description' => __( 'Places scores and Check / View buttons inside the Publish box directly above the Update / Publish button.', 'pwl-web-vitals-tracker' ),
			),
		);
	}

	/**
	 * Sanitizes all plugin settings before saving to the database.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $input Raw submitted settings array.
	 * @return array Sanitized settings array.
	 */
	public function sanitize_settings( $input ) {
		$defaults = self::get_default_settings();

		if ( ! is_array( $input ) ) {
			return $defaults;
		}

		$sanitized = array();
		$existing  = get_option( PWL_WVT_OPTION_NAME, array() );
		$prev_raw  = ( is_array( $existing ) && isset( $existing['api_key'] ) && is_string( $existing['api_key'] ) ) ? $existing['api_key'] : '';

		$submitted_key = isset( $input['api_key'] )
			? sanitize_text_field( wp_unslash( $input['api_key'] ) )
			: '';
		$clear_key     = ! empty( $input['clear_api_key'] );

		if ( $clear_key ) {
			$sanitized['api_key'] = '';
		} elseif ( '' !== $submitted_key ) {
			$sanitized['api_key'] = self::encrypt_api_key( $submitted_key );
		} elseif ( '' !== $prev_raw ) {
			$sanitized['api_key'] = self::encrypt_api_key( $prev_raw );
		} else {
			$sanitized['api_key'] = '';
		}

		$strategy              = isset( $input['strategy'] ) ? sanitize_key( wp_unslash( $input['strategy'] ) ) : 'mobile';
		$sanitized['strategy'] = in_array( $strategy, array( 'mobile', 'desktop' ), true ) ? $strategy : 'mobile';

		$cache_duration              = isset( $input['cache_duration'] ) ? absint( $input['cache_duration'] ) : 60;
		$sanitized['cache_duration'] = min( 10080, $cache_duration );

		$valid_categories        = array_keys( self::get_available_categories() );
		$submitted_categories    = isset( $input['categories'] ) && is_array( $input['categories'] )
			? array_map( 'sanitize_key', wp_unslash( $input['categories'] ) )
			: array();
		$sanitized['categories'] = array_values( array_intersect( $submitted_categories, $valid_categories ) );
		if ( empty( $sanitized['categories'] ) ) {
			$sanitized['categories'] = array( 'performance' );
		}

		$valid_sections               = array_keys( self::get_report_section_options() );
		$submitted_sections           = isset( $input['report_sections'] ) && is_array( $input['report_sections'] )
			? array_map( 'sanitize_key', wp_unslash( $input['report_sections'] ) )
			: array();
		$sanitized['report_sections'] = array_values( array_intersect( $submitted_sections, $valid_sections ) );

		$submitted_summary_cats          = isset( $input['summary_categories'] ) && is_array( $input['summary_categories'] )
			? array_map( 'sanitize_key', wp_unslash( $input['summary_categories'] ) )
			: array();
		$sanitized['summary_categories'] = array_values( array_intersect( $submitted_summary_cats, $valid_categories ) );

		$available_post_types    = array_keys( self::get_available_post_types() );
		$submitted_post_types    = isset( $input['post_types'] ) && is_array( $input['post_types'] )
			? array_map( 'sanitize_key', wp_unslash( $input['post_types'] ) )
			: array();
		$sanitized['post_types'] = array_values( array_intersect( $submitted_post_types, $available_post_types ) );

		$available_taxonomies    = array_keys( self::get_available_taxonomies() );
		$submitted_taxonomies    = isset( $input['taxonomies'] ) && is_array( $input['taxonomies'] )
			? array_map( 'sanitize_key', wp_unslash( $input['taxonomies'] ) )
			: array();
		$sanitized['taxonomies'] = array_values( array_intersect( $submitted_taxonomies, $available_taxonomies ) );

		$valid_listing_keys              = array_keys( self::get_listing_placement_options() );
		$submitted_listing               = isset( $input['listing_placements'] ) && is_array( $input['listing_placements'] )
			? array_map( 'sanitize_key', wp_unslash( $input['listing_placements'] ) )
			: array();
		$sanitized['listing_placements'] = array_values( array_intersect( $submitted_listing, $valid_listing_keys ) );

		$valid_editor_keys              = array_keys( self::get_editor_placement_options() );
		$submitted_editor               = isset( $input['editor_placements'] ) && is_array( $input['editor_placements'] )
			? array_map( 'sanitize_key', wp_unslash( $input['editor_placements'] ) )
			: array();
		$sanitized['editor_placements'] = array_values( array_intersect( $submitted_editor, $valid_editor_keys ) );

		$sanitized['show_last_checked'] = ! empty( $input['show_last_checked'] );
		$sanitized['admin_bar_enabled'] = ! empty( $input['admin_bar_enabled'] );
		$sanitized['log_history']            = ! empty( $input['log_history'] );
		$sanitized['history_metabox']        = ! empty( $input['history_metabox'] );
		$retention_days                      = isset( $input['history_retention_days'] ) ? absint( $input['history_retention_days'] ) : 90;
		$sanitized['history_retention_days'] = in_array( $retention_days, array( 0, 30, 90, 180, 365 ), true ) ? $retention_days : 90;

		$valid_roles                = array_keys( self::get_available_roles() );
		$submitted_roles            = isset( $input['allowed_roles'] ) && is_array( $input['allowed_roles'] )
			? array_map( 'sanitize_key', wp_unslash( $input['allowed_roles'] ) )
			: array();
		$allowed_roles              = array_values( array_intersect( $submitted_roles, $valid_roles ) );
		if ( ! in_array( 'administrator', $allowed_roles, true ) ) {
			array_unshift( $allowed_roles, 'administrator' );
		}
		$sanitized['allowed_roles'] = $allowed_roles;

		$valid_bar_displays             = array( 'cwv_only', 'summary_categories', 'label_only' );
		$bar_display                    = isset( $input['admin_bar_display'] ) ? sanitize_key( wp_unslash( $input['admin_bar_display'] ) ) : 'cwv_only';
		$sanitized['admin_bar_display'] = in_array( $bar_display, $valid_bar_displays, true ) ? $bar_display : 'cwv_only';

		$sanitized['button_label'] = isset( $input['button_label'] )
			? sanitize_text_field( wp_unslash( $input['button_label'] ) )
			: '';

		$sanitized['view_button_label'] = isset( $input['view_button_label'] )
			? sanitize_text_field( wp_unslash( $input['view_button_label'] ) )
			: '';

		return $sanitized;
	}

	/**
	 * Renders the complete revamped tabbed settings page HTML.
	 *
	 * @since 1.0.0
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings       = $this->get_settings();
		$editor_options = self::get_editor_placement_options();
		$active_ed_list = array();
		foreach ( $settings['editor_placements'] as $ed_key ) {
			if ( isset( $editor_options[ $ed_key ]['label'] ) ) {
				$active_ed_list[] = $editor_options[ $ed_key ]['label'];
			}
		}
		$active_ed_lbl = ! empty( $active_ed_list ) ? implode( ', ', $active_ed_list ) : __( 'None', 'pwl-web-vitals-tracker' );
		$has_api_key   = ! empty( $settings['api_key'] );
		$cat_count     = count( $settings['categories'] );
		?>
		<div class="wrap pwl-wvt-settings-wrap">
			<div class="pwl-wvt-settings-hero">
				<div>
					<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
					<p class="pwl-wvt-settings-subtitle">
						<?php esc_html_e( 'Configure your Google PageSpeed Insights API, choose where Core Web Vitals controls appear, and customize button labels and report details.', 'pwl-web-vitals-tracker' ); ?>
					</p>
				</div>
				<div class="pwl-wvt-summary-pills">
					<span class="pwl-wvt-summary-pill <?php echo $has_api_key ? 'is-ok' : 'is-warn'; ?>">
						<?php echo $has_api_key ? esc_html__( 'API Key: Configured', 'pwl-web-vitals-tracker' ) : esc_html__( 'API Key: Not Set', 'pwl-web-vitals-tracker' ); ?>
					</span>
					<span class="pwl-wvt-summary-pill">
						<?php
						printf(
							/* translators: %s: active edit page placement label */
							esc_html__( 'Edit Placement: %s', 'pwl-web-vitals-tracker' ),
							esc_html( $active_ed_lbl )
						);
						?>
					</span>
					<span class="pwl-wvt-summary-pill">
						<?php
						printf(
							/* translators: %d: count of enabled Lighthouse categories */
							esc_html__( 'Categories: %d / 4', 'pwl-web-vitals-tracker' ),
							absint( $cat_count )
						);
						?>
					</span>
				</div>
			</div>

			<nav class="nav-tab-wrapper pwl-wvt-settings-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Settings Sections', 'pwl-web-vitals-tracker' ); ?>">
				<button type="button" class="nav-tab nav-tab-active pwl-wvt-settings-tab" data-tab="api" role="tab" aria-selected="true" aria-controls="pwl-wvt-panel-api">
					<span class="dashicons dashicons-admin-network" aria-hidden="true"></span>
					<?php esc_html_e( 'API & General', 'pwl-web-vitals-tracker' ); ?>
				</button>
				<button type="button" class="nav-tab pwl-wvt-settings-tab" data-tab="placements" role="tab" aria-selected="false" aria-controls="pwl-wvt-panel-placements">
					<span class="dashicons dashicons-layout" aria-hidden="true"></span>
					<?php esc_html_e( 'Placements & Buttons', 'pwl-web-vitals-tracker' ); ?>
				</button>
				<button type="button" class="nav-tab pwl-wvt-settings-tab" data-tab="report" role="tab" aria-selected="false" aria-controls="pwl-wvt-panel-report">
					<span class="dashicons dashicons-chart-bar" aria-hidden="true"></span>
					<?php esc_html_e( 'Report Details', 'pwl-web-vitals-tracker' ); ?>
				</button>
			</nav>

			<form method="post" action="options.php" class="pwl-wvt-settings-form">
				<?php settings_fields( self::OPTION_GROUP ); ?>

				<div id="pwl-wvt-panel-api" class="pwl-wvt-tab-panel" data-tab-panel="api" role="tabpanel">
					<?php $this->render_api_tab_panel( $settings ); ?>
				</div>

				<div id="pwl-wvt-panel-placements" class="pwl-wvt-tab-panel" data-tab-panel="placements" role="tabpanel" hidden>
					<?php $this->render_placements_tab_panel( $settings ); ?>
				</div>

				<div id="pwl-wvt-panel-report" class="pwl-wvt-tab-panel" data-tab-panel="report" role="tabpanel" hidden>
					<?php $this->render_report_tab_panel( $settings ); ?>
				</div>

				<div class="pwl-wvt-settings-footer">
					<div class="pwl-wvt-settings-footer-left">
						<?php submit_button( __( 'Save Settings', 'pwl-web-vitals-tracker' ), 'primary', 'submit', false ); ?>
						<span id="pwl-wvt-unsaved-badge" class="pwl-wvt-badge pwl-wvt-status-needs-improvement" hidden>
							<?php esc_html_e( 'Unsaved changes', 'pwl-web-vitals-tracker' ); ?>
						</span>
					</div>
					<a
						href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pwl_wvt_reset_settings' ), 'pwl_wvt_reset_settings' ) ); ?>"
						class="button button-secondary pwl-wvt-reset-btn"
						data-confirm="<?php echo esc_attr__( 'Reset all settings to defaults? Your API key will be preserved.', 'pwl-web-vitals-tracker' ); ?>"
					>
						<?php esc_html_e( 'Reset to Defaults', 'pwl-web-vitals-tracker' ); ?>
					</a>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Renders the API & General settings tab panel.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Current merged settings.
	 */
	private function render_api_tab_panel( array $settings ) {
		$post_types      = self::get_available_post_types();
		$taxonomies      = self::get_available_taxonomies();
		$is_constant_key = self::has_constant_api_key();
		$masked_key      = $this->get_masked_api_key();
		?>
		<div class="pwl-wvt-card">
			<div class="pwl-wvt-card-header">
				<h2><?php esc_html_e( 'Google PageSpeed Insights API', 'pwl-web-vitals-tracker' ); ?></h2>
				<p><?php esc_html_e( 'Connect your Google Cloud PageSpeed Insights API key to avoid rate limits and test connectivity.', 'pwl-web-vitals-tracker' ); ?></p>
			</div>

			<div class="pwl-wvt-field-row">
				<label class="pwl-wvt-field-label" for="pwl_wvt_api_key">
					<?php esc_html_e( 'API Key', 'pwl-web-vitals-tracker' ); ?>
				</label>
				<div class="pwl-wvt-field-control">
					<?php if ( $is_constant_key ) : ?>
						<div class="pwl-wvt-key-status-bar">
							<span class="pwl-wvt-summary-pill is-ok">
								<?php
								printf(
									/* translators: %s: masked API key */
									esc_html__( 'Managed via PWL_WVT_API_KEY in wp-config.php (%s)', 'pwl-web-vitals-tracker' ),
									esc_html( $masked_key )
								);
								?>
							</span>
							<button type="button" class="button button-secondary" id="pwl-wvt-test-api">
								<?php esc_html_e( 'Test API Connection', 'pwl-web-vitals-tracker' ); ?>
							</button>
							<span id="pwl-wvt-test-api-status" class="pwl-wvt-test-status" aria-live="polite"></span>
						</div>
					<?php else : ?>
						<?php if ( '' !== $masked_key ) : ?>
							<div class="pwl-wvt-key-status-bar">
								<span class="pwl-wvt-summary-pill is-ok">
									<?php
									printf(
										/* translators: %s: masked API key */
										esc_html__( 'Encrypted key saved (%s)', 'pwl-web-vitals-tracker' ),
										esc_html( $masked_key )
									);
									?>
								</span>
								<label class="pwl-wvt-choice-inline">
									<input
										type="checkbox"
										id="pwl_wvt_clear_api_key"
										name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[clear_api_key]"
										value="1"
									/>
									<span><?php esc_html_e( 'Clear saved API key', 'pwl-web-vitals-tracker' ); ?></span>
								</label>
							</div>
						<?php endif; ?>

						<div class="pwl-wvt-api-key-wrap">
							<input
								type="password"
								id="pwl_wvt_api_key"
								name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[api_key]"
								value=""
								class="regular-text"
								autocomplete="new-password"
								placeholder="<?php echo '' !== $masked_key ? esc_attr__( 'Enter a new API key to replace the saved one', 'pwl-web-vitals-tracker' ) : esc_attr__( 'Enter your Google PageSpeed Insights API key', 'pwl-web-vitals-tracker' ); ?>"
							/>
							<button type="button" class="button button-secondary" id="pwl-wvt-toggle-key">
								<?php esc_html_e( 'Show', 'pwl-web-vitals-tracker' ); ?>
							</button>
							<button type="button" class="button button-secondary" id="pwl-wvt-test-api">
								<?php esc_html_e( 'Test API Connection', 'pwl-web-vitals-tracker' ); ?>
							</button>
							<span id="pwl-wvt-test-api-status" class="pwl-wvt-test-status" aria-live="polite"></span>
						</div>
					<?php endif; ?>
					<p class="description">
						<?php
						printf(
							/* translators: 1: Google PageSpeed Insights API documentation URL, 2: constant name */
							esc_html__( 'Stored encrypted in the database (never echoed back to HTML). For added security, restrict your key in Google Cloud Console to PageSpeed Insights API + your server IP (%1$s), or define %2$s in wp-config.php.', 'pwl-web-vitals-tracker' ),
							'<a href="' . esc_url( 'https://developers.google.com/speed/docs/insights/v5/get-started' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'API guide', 'pwl-web-vitals-tracker' ) . '</a>',
							'<code>PWL_WVT_API_KEY</code>'
						);
						?>
					</p>
				</div>
			</div>

			<div class="pwl-wvt-two-col">
				<div class="pwl-wvt-field-row">
					<label class="pwl-wvt-field-label" for="pwl_wvt_strategy">
						<?php esc_html_e( 'Default Device Strategy', 'pwl-web-vitals-tracker' ); ?>
					</label>
					<div class="pwl-wvt-field-control">
						<select id="pwl_wvt_strategy" name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[strategy]">
							<option value="mobile" <?php selected( $settings['strategy'], 'mobile' ); ?>>
								<?php esc_html_e( 'Mobile (Recommended)', 'pwl-web-vitals-tracker' ); ?>
							</option>
							<option value="desktop" <?php selected( $settings['strategy'], 'desktop' ); ?>>
								<?php esc_html_e( 'Desktop', 'pwl-web-vitals-tracker' ); ?>
							</option>
						</select>
						<p class="description">
							<?php esc_html_e( 'Initial tab shown when opening a report. Both Mobile and Desktop are fetched and displayed.', 'pwl-web-vitals-tracker' ); ?>
						</p>
					</div>
				</div>

				<div class="pwl-wvt-field-row">
					<label class="pwl-wvt-field-label" for="pwl_wvt_cache_duration">
						<?php esc_html_e( 'Cache Duration', 'pwl-web-vitals-tracker' ); ?>
					</label>
					<div class="pwl-wvt-field-control">
						<div class="pwl-wvt-inline-input">
							<input
								type="number"
								id="pwl_wvt_cache_duration"
								name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[cache_duration]"
								value="<?php echo esc_attr( absint( $settings['cache_duration'] ) ); ?>"
								min="0"
								max="10080"
								step="1"
								class="small-text"
							/>
							<span><?php esc_html_e( 'minutes', 'pwl-web-vitals-tracker' ); ?></span>
							<a
								href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pwl_wvt_clear_cache' ), 'pwl_wvt_clear_cache' ) ); ?>"
								class="button button-secondary"
							>
								<?php esc_html_e( 'Clear All Cached Reports', 'pwl-web-vitals-tracker' ); ?>
							</a>
						</div>
						<p class="description">
							<?php esc_html_e( 'Caches API responses in transients (0 disables caching; max 10080 minutes).', 'pwl-web-vitals-tracker' ); ?>
						</p>
					</div>
				</div>
			</div>
		</div>

		<div class="pwl-wvt-card">
			<div class="pwl-wvt-card-header">
				<h2><?php esc_html_e( 'Enabled Post Types & Taxonomies', 'pwl-web-vitals-tracker' ); ?></h2>
				<p><?php esc_html_e( 'Select which content types and taxonomy archives display Core Web Vitals controls on listing and editing pages.', 'pwl-web-vitals-tracker' ); ?></p>
			</div>

			<div class="pwl-wvt-field-row">
				<span class="pwl-wvt-field-label"><?php esc_html_e( 'Post Types', 'pwl-web-vitals-tracker' ); ?></span>
				<div>
					<div class="pwl-wvt-bulk-actions">
						<button type="button" class="button-link pwl-wvt-bulk-select" data-pwl-wvt-group="post_types" data-pwl-wvt-check="1"><?php esc_html_e( 'Select All', 'pwl-web-vitals-tracker' ); ?></button>
						<span aria-hidden="true">·</span>
						<button type="button" class="button-link pwl-wvt-bulk-select" data-pwl-wvt-group="post_types" data-pwl-wvt-check="0"><?php esc_html_e( 'Deselect All', 'pwl-web-vitals-tracker' ); ?></button>
					</div>
					<div class="pwl-wvt-pill-grid" data-pwl-wvt-group-box="post_types">
						<?php foreach ( $post_types as $post_type_slug => $post_type_obj ) : ?>
							<label class="pwl-wvt-choice-pill">
								<input
									type="checkbox"
									name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[post_types][]"
									value="<?php echo esc_attr( $post_type_slug ); ?>"
									<?php checked( in_array( $post_type_slug, $settings['post_types'], true ) ); ?>
								/>
								<span><?php echo esc_html( $post_type_obj->labels->name ); ?></span>
								<code><?php echo esc_html( $post_type_slug ); ?></code>
							</label>
						<?php endforeach; ?>
					</div>
				</div>
			</div>

			<div class="pwl-wvt-field-row">
				<span class="pwl-wvt-field-label"><?php esc_html_e( 'Taxonomies', 'pwl-web-vitals-tracker' ); ?></span>
				<div>
					<div class="pwl-wvt-bulk-actions">
						<button type="button" class="button-link pwl-wvt-bulk-select" data-pwl-wvt-group="taxonomies" data-pwl-wvt-check="1"><?php esc_html_e( 'Select All', 'pwl-web-vitals-tracker' ); ?></button>
						<span aria-hidden="true">·</span>
						<button type="button" class="button-link pwl-wvt-bulk-select" data-pwl-wvt-group="taxonomies" data-pwl-wvt-check="0"><?php esc_html_e( 'Deselect All', 'pwl-web-vitals-tracker' ); ?></button>
					</div>
					<div class="pwl-wvt-pill-grid" data-pwl-wvt-group-box="taxonomies">
						<?php foreach ( $taxonomies as $tax_slug => $tax_obj ) : ?>
							<label class="pwl-wvt-choice-pill">
								<input
									type="checkbox"
									name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[taxonomies][]"
									value="<?php echo esc_attr( $tax_slug ); ?>"
									<?php checked( in_array( $tax_slug, $settings['taxonomies'], true ) ); ?>
								/>
								<span><?php echo esc_html( $tax_obj->labels->name ); ?></span>
								<code><?php echo esc_html( $tax_slug ); ?></code>
							</label>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
		</div>

		<div class="pwl-wvt-card">
			<div class="pwl-wvt-card-header">
				<h2><?php esc_html_e( 'Role-Based Access Control', 'pwl-web-vitals-tracker' ); ?></h2>
				<p><?php esc_html_e( 'Choose which WordPress user roles can access Core Web Vitals scores, checks, logs, and the frontend admin bar. Only Administrators can modify plugin settings.', 'pwl-web-vitals-tracker' ); ?></p>
			</div>

			<div class="pwl-wvt-field-row">
				<span class="pwl-wvt-field-label"><?php esc_html_e( 'Allowed Roles', 'pwl-web-vitals-tracker' ); ?></span>
				<div class="pwl-wvt-field-control">
					<div class="pwl-wvt-pill-grid">
						<?php
						$available_roles = self::get_available_roles();
						$allowed_roles   = isset( $settings['allowed_roles'] ) && is_array( $settings['allowed_roles'] ) ? $settings['allowed_roles'] : array( 'administrator' );
						foreach ( $available_roles as $role_slug => $role_label ) :
							$is_admin_role = ( 'administrator' === $role_slug );
							$is_checked    = $is_admin_role || in_array( $role_slug, $allowed_roles, true );
							?>
							<label class="pwl-wvt-choice-pill">
								<input
									type="checkbox"
									name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[allowed_roles][]"
									value="<?php echo esc_attr( $role_slug ); ?>"
									<?php checked( $is_checked ); ?>
									<?php disabled( $is_admin_role ); ?>
								/>
								<?php if ( $is_admin_role ) : ?>
									<input type="hidden" name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[allowed_roles][]" value="administrator" />
								<?php endif; ?>
								<span><?php echo esc_html( $role_label ); ?></span>
								<code><?php echo esc_html( $role_slug ); ?></code>
							</label>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the Placements & Buttons tab panel.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Current merged settings.
	 */
	private function render_placements_tab_panel( array $settings ) {
		$editor_options  = self::get_editor_placement_options();
		$listing_options = self::get_listing_placement_options();
		$categories      = self::get_available_categories();
		?>
		<div class="pwl-wvt-card">
			<div class="pwl-wvt-card-header">
				<h2><?php esc_html_e( 'Editing Page Placement', 'pwl-web-vitals-tracker' ); ?></h2>
				<p><?php esc_html_e( 'Choose where Core Web Vitals scores and action buttons appear on the post/page edit screen (select one or both).', 'pwl-web-vitals-tracker' ); ?></p>
			</div>
			<div class="pwl-wvt-option-cards">
				<?php foreach ( $editor_options as $key => $option ) : ?>
					<label class="pwl-wvt-option-card">
						<input
							type="checkbox"
							name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[editor_placements][]"
							value="<?php echo esc_attr( $key ); ?>"
							<?php checked( in_array( $key, $settings['editor_placements'], true ) ); ?>
						/>
						<div>
							<strong><?php echo esc_html( $option['label'] ); ?></strong>
							<span class="pwl-wvt-option-desc"><?php echo esc_html( $option['description'] ); ?></span>
						</div>
					</label>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="pwl-wvt-card">
			<div class="pwl-wvt-card-header">
				<h2><?php esc_html_e( 'Listing Page Placement', 'pwl-web-vitals-tracker' ); ?></h2>
				<p><?php esc_html_e( 'Choose where Core Web Vitals controls appear on the Posts, Pages, and custom post type list screens.', 'pwl-web-vitals-tracker' ); ?></p>
			</div>
			<div class="pwl-wvt-option-cards">
				<?php foreach ( $listing_options as $key => $option ) : ?>
					<label class="pwl-wvt-option-card">
						<input
							type="checkbox"
							name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[listing_placements][]"
							value="<?php echo esc_attr( $key ); ?>"
							<?php checked( in_array( $key, $settings['listing_placements'], true ) ); ?>
						/>
						<div>
							<strong><?php echo esc_html( $option['label'] ); ?></strong>
							<span class="pwl-wvt-option-desc"><?php echo esc_html( $option['description'] ); ?></span>
						</div>
					</label>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="pwl-wvt-card">
			<div class="pwl-wvt-card-header">
				<h2><?php esc_html_e( 'Button Labels & Inline Display', 'pwl-web-vitals-tracker' ); ?></h2>
				<p><?php esc_html_e( 'Customize button text or leave a label empty to display only the icon.', 'pwl-web-vitals-tracker' ); ?></p>
			</div>

			<div class="pwl-wvt-two-col">
				<div class="pwl-wvt-field-row">
					<label class="pwl-wvt-field-label" for="pwl_wvt_button_label">
						<?php esc_html_e( 'Check / Refresh Button Text', 'pwl-web-vitals-tracker' ); ?>
					</label>
					<div class="pwl-wvt-field-control">
						<input
							type="text"
							id="pwl_wvt_button_label"
							name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[button_label]"
							value="<?php echo esc_attr( $settings['button_label'] ); ?>"
							class="regular-text"
							placeholder="<?php esc_attr_e( 'Leave empty for refresh icon only', 'pwl-web-vitals-tracker' ); ?>"
						/>
						<p class="description">
							<?php esc_html_e( 'If empty, only the refresh icon is shown. If filled, both icon and text appear.', 'pwl-web-vitals-tracker' ); ?>
						</p>
					</div>
				</div>

				<div class="pwl-wvt-field-row">
					<label class="pwl-wvt-field-label" for="pwl_wvt_view_button_label">
						<?php esc_html_e( 'View Report Button Text', 'pwl-web-vitals-tracker' ); ?>
					</label>
					<div class="pwl-wvt-field-control">
						<input
							type="text"
							id="pwl_wvt_view_button_label"
							name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[view_button_label]"
							value="<?php echo esc_attr( $settings['view_button_label'] ); ?>"
							class="regular-text"
							placeholder="<?php esc_attr_e( 'Leave empty for view icon only', 'pwl-web-vitals-tracker' ); ?>"
						/>
						<p class="description">
							<?php esc_html_e( 'If empty, only the view (eye) icon is shown. If filled, both icon and text appear.', 'pwl-web-vitals-tracker' ); ?>
						</p>
					</div>
				</div>
			</div>

			<div class="pwl-wvt-field-row">
				<span class="pwl-wvt-field-label"><?php esc_html_e( 'Last Checked Date & Time', 'pwl-web-vitals-tracker' ); ?></span>
				<div class="pwl-wvt-field-control">
					<label class="pwl-wvt-choice-inline">
						<input
							type="checkbox"
							id="pwl_wvt_show_last_checked"
							name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[show_last_checked]"
							value="1"
							<?php checked( (bool) $settings['show_last_checked'] ); ?>
						/>
						<span><?php esc_html_e( 'Show last checked date and time on listing and editing pages', 'pwl-web-vitals-tracker' ); ?></span>
					</label>
				</div>
			</div>

			<div class="pwl-wvt-field-row">
				<span class="pwl-wvt-field-label"><?php esc_html_e( 'Frontend Admin Bar', 'pwl-web-vitals-tracker' ); ?></span>
				<div class="pwl-wvt-field-control">
					<label class="pwl-wvt-choice-inline">
						<input
							type="checkbox"
							id="pwl_wvt_admin_bar_enabled"
							name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[admin_bar_enabled]"
							value="1"
							<?php checked( ! empty( $settings['admin_bar_enabled'] ) ); ?>
						/>
						<span><?php esc_html_e( 'Show Mobile & Desktop score badges and one-click Check in the frontend WordPress Admin Bar for admins', 'pwl-web-vitals-tracker' ); ?></span>
					</label>
				</div>
			</div>

			<div class="pwl-wvt-field-row">
				<label class="pwl-wvt-field-label" for="pwl_wvt_admin_bar_display">
					<?php esc_html_e( 'Admin Bar Display', 'pwl-web-vitals-tracker' ); ?>
				</label>
				<div class="pwl-wvt-field-control">
					<select id="pwl_wvt_admin_bar_display" name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[admin_bar_display]">
						<option value="cwv_only" <?php selected( $settings['admin_bar_display'] ?? 'cwv_only', 'cwv_only' ); ?>>
							<?php esc_html_e( 'Performance (CWV) score only', 'pwl-web-vitals-tracker' ); ?>
						</option>
						<option value="summary_categories" <?php selected( $settings['admin_bar_display'] ?? 'cwv_only', 'summary_categories' ); ?>>
							<?php esc_html_e( 'Match Inline Score Badges setting', 'pwl-web-vitals-tracker' ); ?>
						</option>
						<option value="label_only" <?php selected( $settings['admin_bar_display'] ?? 'cwv_only', 'label_only' ); ?>>
							<?php esc_html_e( 'Label only (hide score pills)', 'pwl-web-vitals-tracker' ); ?>
						</option>
					</select>
				</div>
			</div>

			<div class="pwl-wvt-field-row">
				<span class="pwl-wvt-field-label"><?php esc_html_e( 'Inline Score Badges', 'pwl-web-vitals-tracker' ); ?></span>
				<div class="pwl-wvt-field-control">
					<div class="pwl-wvt-pill-grid">
						<?php foreach ( $categories as $key => $option ) : ?>
							<label class="pwl-wvt-choice-pill">
								<input
									type="checkbox"
									name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[summary_categories][]"
									value="<?php echo esc_attr( $key ); ?>"
									<?php checked( in_array( $key, $settings['summary_categories'], true ) ); ?>
								/>
								<span><?php echo esc_html( $option['label'] ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
					<p class="description">
						<?php esc_html_e( 'Choose which category scores appear inside the compact Mobile and Desktop badges on listing and editing pages.', 'pwl-web-vitals-tracker' ); ?>
					</p>
				</div>
			</div>
		</div>

		<div class="pwl-wvt-card">
			<div class="pwl-wvt-card-header">
				<h2><?php esc_html_e( 'History & Logs', 'pwl-web-vitals-tracker' ); ?></h2>
				<p><?php esc_html_e( 'Control check history recording and the post edit history metabox.', 'pwl-web-vitals-tracker' ); ?></p>
			</div>

			<div class="pwl-wvt-field-row">
				<span class="pwl-wvt-field-label"><?php esc_html_e( 'Check History Logging', 'pwl-web-vitals-tracker' ); ?></span>
				<div class="pwl-wvt-field-control">
					<label class="pwl-wvt-choice-inline">
						<input
							type="checkbox"
							id="pwl_wvt_log_history"
							name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[log_history]"
							value="1"
							<?php checked( ! empty( $settings['log_history'] ) ); ?>
						/>
						<span><?php esc_html_e( 'Log every Core Web Vitals check request in the custom history table', 'pwl-web-vitals-tracker' ); ?></span>
					</label>
				</div>
			</div>

			<div class="pwl-wvt-field-row">
				<span class="pwl-wvt-field-label"><?php esc_html_e( 'Post History Metabox', 'pwl-web-vitals-tracker' ); ?></span>
				<div class="pwl-wvt-field-control">
					<label class="pwl-wvt-choice-inline">
						<input
							type="checkbox"
							id="pwl_wvt_history_metabox"
							name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[history_metabox]"
							value="1"
							<?php checked( ! empty( $settings['history_metabox'] ) ); ?>
						/>
						<span><?php esc_html_e( 'Show Check History metabox with AJAX pagination and CSV export on enabled post edit screens', 'pwl-web-vitals-tracker' ); ?></span>
					</label>
				</div>
			</div>

			<div class="pwl-wvt-field-row">
				<label class="pwl-wvt-field-label" for="pwl_wvt_history_retention_days">
					<?php esc_html_e( 'History Retention', 'pwl-web-vitals-tracker' ); ?>
				</label>
				<div class="pwl-wvt-field-control">
					<select id="pwl_wvt_history_retention_days" name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[history_retention_days]">
						<option value="30" <?php selected( (int) ( $settings['history_retention_days'] ?? 90 ), 30 ); ?>><?php esc_html_e( 'Keep last 30 days', 'pwl-web-vitals-tracker' ); ?></option>
						<option value="90" <?php selected( (int) ( $settings['history_retention_days'] ?? 90 ), 90 ); ?>><?php esc_html_e( 'Keep last 90 days (Recommended)', 'pwl-web-vitals-tracker' ); ?></option>
						<option value="180" <?php selected( (int) ( $settings['history_retention_days'] ?? 90 ), 180 ); ?>><?php esc_html_e( 'Keep last 180 days', 'pwl-web-vitals-tracker' ); ?></option>
						<option value="365" <?php selected( (int) ( $settings['history_retention_days'] ?? 90 ), 365 ); ?>><?php esc_html_e( 'Keep last 365 days', 'pwl-web-vitals-tracker' ); ?></option>
						<option value="0" <?php selected( (int) ( $settings['history_retention_days'] ?? 90 ), 0 ); ?>><?php esc_html_e( 'Unlimited (keep all logs)', 'pwl-web-vitals-tracker' ); ?></option>
					</select>
					<p class="description">
						<?php esc_html_e( 'Automatically prunes older check history rows once per day to keep the database table fast.', 'pwl-web-vitals-tracker' ); ?>
					</p>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the Report Details tab panel.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Current merged settings.
	 */
	private function render_report_tab_panel( array $settings ) {
		$categories = self::get_available_categories();
		$sections   = self::get_report_section_options();
		?>
		<div class="pwl-wvt-card">
			<div class="pwl-wvt-card-header">
				<h2><?php esc_html_e( 'Lighthouse Categories to Analyze', 'pwl-web-vitals-tracker' ); ?></h2>
				<p><?php esc_html_e( 'Select which Google PageSpeed Insights / Lighthouse audit categories are requested and displayed in the report modal.', 'pwl-web-vitals-tracker' ); ?></p>
			</div>
			<div class="pwl-wvt-bulk-actions">
				<button type="button" class="button-link pwl-wvt-bulk-select" data-pwl-wvt-group="categories" data-pwl-wvt-check="1"><?php esc_html_e( 'Select All', 'pwl-web-vitals-tracker' ); ?></button>
				<span aria-hidden="true">·</span>
				<button type="button" class="button-link pwl-wvt-bulk-select" data-pwl-wvt-group="categories" data-pwl-wvt-check="0"><?php esc_html_e( 'Deselect All', 'pwl-web-vitals-tracker' ); ?></button>
			</div>
			<div class="pwl-wvt-option-cards" data-pwl-wvt-group-box="categories">
				<?php foreach ( $categories as $key => $option ) : ?>
					<label class="pwl-wvt-option-card">
						<input
							type="checkbox"
							name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[categories][]"
							value="<?php echo esc_attr( $key ); ?>"
							<?php checked( in_array( $key, $settings['categories'], true ) ); ?>
						/>
						<div>
							<strong><?php echo esc_html( $option['label'] ); ?></strong>
							<span class="pwl-wvt-option-desc"><?php echo esc_html( $option['description'] ); ?></span>
						</div>
					</label>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="pwl-wvt-card">
			<div class="pwl-wvt-card-header">
				<h2><?php esc_html_e( 'Visible Report Sections', 'pwl-web-vitals-tracker' ); ?></h2>
				<p><?php esc_html_e( 'Toggle individual PageSpeed report components inside the results modal.', 'pwl-web-vitals-tracker' ); ?></p>
			</div>
			<div class="pwl-wvt-bulk-actions">
				<button type="button" class="button-link pwl-wvt-bulk-select" data-pwl-wvt-group="report_sections" data-pwl-wvt-check="1"><?php esc_html_e( 'Select All', 'pwl-web-vitals-tracker' ); ?></button>
				<span aria-hidden="true">·</span>
				<button type="button" class="button-link pwl-wvt-bulk-select" data-pwl-wvt-group="report_sections" data-pwl-wvt-check="0"><?php esc_html_e( 'Deselect All', 'pwl-web-vitals-tracker' ); ?></button>
			</div>
			<div class="pwl-wvt-option-cards" data-pwl-wvt-group-box="report_sections">
				<?php foreach ( $sections as $key => $option ) : ?>
					<label class="pwl-wvt-option-card">
						<input
							type="checkbox"
							name="<?php echo esc_attr( PWL_WVT_OPTION_NAME ); ?>[report_sections][]"
							value="<?php echo esc_attr( $key ); ?>"
							<?php checked( in_array( $key, $settings['report_sections'], true ) ); ?>
						/>
						<div>
							<strong><?php echo esc_html( $option['label'] ); ?></strong>
							<span class="pwl-wvt-option-desc"><?php echo esc_html( $option['description'] ); ?></span>
						</div>
					</label>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the dedicated About subpage from its editable template file.
	 *
	 * @since 1.0.0
	 */
	public function render_about_page() {
		if ( ! self::current_user_can_access() ) {
			return;
		}

		$about_template = PWL_WVT_PLUGIN_DIR . 'includes/views/about-page.php';
		if ( file_exists( $about_template ) ) {
			include $about_template;
		}
	}

	/**
	 * Renders the Tools → Core Web Vitals URL Checker screen.
	 *
	 * @since 1.0.0
	 */
	public function render_checker_page() {
		if ( ! self::current_user_can_access() ) {
			return;
		}

		$settings  = $this->get_settings();
		$home_url  = PWL_WVT_API::prepare_target_url( home_url( '/' ) );
		$home_hash = md5( $home_url );
		$home_sums = PWL_WVT_History::get_latest_summaries( 'url', $home_hash );
		$home_cell = 'url-' . $home_hash;

		$settings_url = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		$about_url    = admin_url( 'admin.php?page=' . self::ABOUT_PAGE_SLUG );
		?>
		<div class="wrap pwl-wvt-settings-wrap">
			<div class="pwl-wvt-settings-hero">
				<div>
					<h1><?php esc_html_e( 'PWL Web Vitals Tracker', 'pwl-web-vitals-tracker' ); ?></h1>
					<p class="pwl-wvt-settings-subtitle">
						<?php esc_html_e( 'Audit your Homepage, post-type archives, custom routes, or any public URL using Google PageSpeed Insights.', 'pwl-web-vitals-tracker' ); ?>
					</p>
				</div>
				<div class="pwl-wvt-summary-pills">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::LOGS_PAGE_SLUG ) ); ?>" class="button button-secondary">
						<?php esc_html_e( 'Logs', 'pwl-web-vitals-tracker' ); ?>
					</a>
					<?php if ( current_user_can( 'manage_options' ) ) : ?>
						<a href="<?php echo esc_url( $settings_url ); ?>" class="button button-secondary">
							<?php esc_html_e( 'Settings', 'pwl-web-vitals-tracker' ); ?>
						</a>
					<?php endif; ?>
					<a href="<?php echo esc_url( $about_url ); ?>" class="button button-secondary">
						<?php esc_html_e( 'About', 'pwl-web-vitals-tracker' ); ?>
					</a>
				</div>
			</div>

			<div class="pwl-wvt-checker-grid">
				<div class="pwl-wvt-card pwl-wvt-homepage-card" data-pwl-wvt-cell="<?php echo esc_attr( $home_cell ); ?>">
					<div class="pwl-wvt-card-header">
						<h2><?php esc_html_e( 'Homepage', 'pwl-web-vitals-tracker' ); ?></h2>
						<p>
							<a href="<?php echo esc_url( $home_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $home_url ); ?></a>
						</p>
					</div>
					<div class="pwl-wvt-checker-row">
						<?php PWL_WVT_Placements::render_summary_badges_markup( $home_cell, $home_sums, $settings ); ?>
						<?php if ( empty( $home_sums ) ) : ?>
							<span class="pwl-wvt-muted-note pwl-wvt-empty-note"><?php esc_html_e( 'Not checked yet', 'pwl-web-vitals-tracker' ); ?></span>
						<?php endif; ?>
						<div class="pwl-wvt-action-icons">
							<button
								type="button"
								class="button button-primary pwl-wvt-trigger"
								data-object-type="url"
								data-object-id="<?php echo esc_attr( $home_hash ); ?>"
								data-post-title="<?php esc_attr_e( 'Homepage', 'pwl-web-vitals-tracker' ); ?>"
								data-post-url="<?php echo esc_url( $home_url ); ?>"
								data-published="1"
								<?php echo ! empty( $home_sums ) ? 'data-force-refresh="1"' : ''; ?>
							>
								<span class="dashicons dashicons-update" aria-hidden="true"></span>
								<span><?php echo ! empty( $home_sums ) ? esc_html__( 'Re-check Homepage', 'pwl-web-vitals-tracker' ) : esc_html__( 'Check Homepage', 'pwl-web-vitals-tracker' ); ?></span>
							</button>
						</div>
					</div>
					<?php
					$home_latest = self::get_latest_url_checked_time( $home_sums );
					if ( ! empty( $home_latest ) ) :
						?>
						<span class="pwl-wvt-muted-note pwl-wvt-last-checked" data-pwl-wvt-time="<?php echo esc_attr( $home_cell ); ?>">
							<?php
							printf(
								/* translators: %s: formatted check timestamp */
								esc_html__( 'Last checked: %s', 'pwl-web-vitals-tracker' ),
								esc_html( $home_latest )
							);
							?>
						</span>
					<?php endif; ?>
				</div>

				<div class="pwl-wvt-card">
					<div class="pwl-wvt-card-header">
						<h2><?php esc_html_e( 'Check Any URL', 'pwl-web-vitals-tracker' ); ?></h2>
						<p><?php esc_html_e( 'Enter any public URL (archive, custom landing page, or external page) to run a live PageSpeed Insights audit.', 'pwl-web-vitals-tracker' ); ?></p>
					</div>
					<form id="pwl-wvt-custom-url-form" class="pwl-wvt-url-form-row" novalidate>
						<label for="pwl-wvt-custom-url-input" class="screen-reader-text"><?php esc_html_e( 'Target URL', 'pwl-web-vitals-tracker' ); ?></label>
						<input
							type="url"
							id="pwl-wvt-custom-url-input"
							class="regular-text"
							placeholder="<?php echo esc_attr( trailingslashit( $home_url ) . 'custom-page/' ); ?>"
							required
						/>
						<button type="submit" class="button button-primary">
							<?php esc_html_e( 'Check URL', 'pwl-web-vitals-tracker' ); ?>
						</button>
					</form>
					<p id="pwl-wvt-custom-url-error" class="pwl-wvt-muted-note pwl-wvt-error-text" hidden></p>
				</div>
			</div>

			<?php
			$history_service = new PWL_WVT_History( $this );
			$history_result  = $history_service->query_history(
				array(
					'page'     => 1,
					'per_page' => 20,
				)
			);
			$logs_url        = admin_url( 'admin.php?page=' . self::LOGS_PAGE_SLUG );
			$export_all_url  = wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'pwl_wvt_export_history',
					),
					admin_url( 'admin-post.php' )
				),
				'pwl_wvt_export_history'
			);
			?>
			<div class="pwl-wvt-card">
				<div class="pwl-wvt-card-header pwl-wvt-history-card-header">
					<div>
						<h2><?php esc_html_e( 'Recent Checks', 'pwl-web-vitals-tracker' ); ?></h2>
						<p><?php esc_html_e( 'Latest 20 recorded Mobile and Desktop PageSpeed Insights checks.', 'pwl-web-vitals-tracker' ); ?></p>
					</div>
					<a href="<?php echo esc_url( $export_all_url ); ?>" class="button button-secondary">
						<?php esc_html_e( 'Export CSV', 'pwl-web-vitals-tracker' ); ?>
					</a>
				</div>
				<?php echo $history_service->render_history_rows_html( $history_result, true, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php if ( ! empty( $history_result['total'] ) ) : ?>
					<div class="pwl-wvt-view-all-wrap">
						<a href="<?php echo esc_url( $logs_url ); ?>" class="button button-secondary">
							<?php
							printf(
								/* translators: %d: total logged checks */
								esc_html__( 'View All Logs (%d) →', 'pwl-web-vitals-tracker' ),
								absint( $history_result['total'] )
							);
							?>
						</a>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the full Check Logs subpage with search, filters, pagination, and CSV export.
	 *
	 * @since 1.0.0
	 */
	public function render_logs_page() {
		if ( ! self::current_user_can_access() ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$search      = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$strategy    = isset( $_GET['strategy'] ) ? sanitize_key( wp_unslash( $_GET['strategy'] ) ) : '';
		$target_type = isset( $_GET['target_type'] ) ? sanitize_text_field( wp_unslash( $_GET['target_type'] ) ) : '';
		$status      = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$page        = isset( $_GET['history_page'] ) ? max( 1, absint( $_GET['history_page'] ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$history_service = new PWL_WVT_History( $this );
		$history_result  = $history_service->query_history(
			array(
				'search'      => $search,
				'strategy'    => $strategy,
				'target_type' => $target_type,
				'status'      => $status,
				'page'        => $page,
				'per_page'    => 25,
			)
		);

		$post_types = self::get_available_post_types();
		$taxonomies = self::get_available_taxonomies();
		$logs_url   = admin_url( 'admin.php?page=' . self::LOGS_PAGE_SLUG );
		$export_url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'pwl_wvt_export_history',
				),
				admin_url( 'admin-post.php' )
			),
			'pwl_wvt_export_history'
		);
		$clear_url  = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'pwl_wvt_clear_history',
				),
				admin_url( 'admin-post.php' )
			),
			'pwl_wvt_clear_history'
		);
		$has_filter = ( '' !== $search || '' !== $strategy || '' !== $target_type || '' !== $status );
		?>
		<div class="wrap pwl-wvt-settings-wrap pwl-wvt-logs-wrap">
			<div class="pwl-wvt-settings-hero">
				<div>
					<h1><?php esc_html_e( 'PWL Web Vitals Logs', 'pwl-web-vitals-tracker' ); ?></h1>
					<p class="pwl-wvt-settings-subtitle">
						<?php esc_html_e( 'Search, filter, and export all recorded Mobile and Desktop PageSpeed Insights check logs.', 'pwl-web-vitals-tracker' ); ?>
					</p>
				</div>
				<div class="pwl-wvt-summary-pills">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::CHECKER_PAGE_SLUG ) ); ?>" class="button button-secondary">
						<?php esc_html_e( 'Check CWV Score', 'pwl-web-vitals-tracker' ); ?>
					</a>
					<?php if ( current_user_can( 'manage_options' ) ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ); ?>" class="button button-secondary">
							<?php esc_html_e( 'Settings', 'pwl-web-vitals-tracker' ); ?>
						</a>
					<?php endif; ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::ABOUT_PAGE_SLUG ) ); ?>" class="button button-secondary">
						<?php esc_html_e( 'About', 'pwl-web-vitals-tracker' ); ?>
					</a>
					<a href="<?php echo esc_url( $export_url ); ?>" class="button button-primary">
						<?php esc_html_e( 'Export CSV', 'pwl-web-vitals-tracker' ); ?>
					</a>
					<?php if ( current_user_can( 'manage_options' ) && ! empty( $history_result['total'] ) ) : ?>
						<a
							href="<?php echo esc_url( $clear_url ); ?>"
							class="button button-secondary"
							onclick="return window.confirm('<?php echo esc_js( __( 'Clear all recorded check history logs? This cannot be undone.', 'pwl-web-vitals-tracker' ) ); ?>');"
						>
							<?php esc_html_e( 'Clear Logs', 'pwl-web-vitals-tracker' ); ?>
						</a>
					<?php endif; ?>
				</div>
			</div>

			<div class="pwl-wvt-card">
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="pwl-wvt-logs-filters">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::LOGS_PAGE_SLUG ); ?>" />
					<input
						type="search"
						name="s"
						value="<?php echo esc_attr( $search ); ?>"
						placeholder="<?php esc_attr_e( 'Search URL, post type, taxonomy...', 'pwl-web-vitals-tracker' ); ?>"
					/>
					<select name="strategy">
						<option value=""><?php esc_html_e( 'All Devices', 'pwl-web-vitals-tracker' ); ?></option>
						<option value="mobile" <?php selected( $strategy, 'mobile' ); ?>><?php esc_html_e( 'Mobile', 'pwl-web-vitals-tracker' ); ?></option>
						<option value="desktop" <?php selected( $strategy, 'desktop' ); ?>><?php esc_html_e( 'Desktop', 'pwl-web-vitals-tracker' ); ?></option>
					</select>
					<select name="target_type">
						<option value=""><?php esc_html_e( 'All Content Types', 'pwl-web-vitals-tracker' ); ?></option>
						<option value="custom_url" <?php selected( $target_type, 'custom_url' ); ?>><?php esc_html_e( 'Custom URL', 'pwl-web-vitals-tracker' ); ?></option>
						<?php foreach ( $post_types as $pt_slug => $pt_obj ) : ?>
							<option value="<?php echo esc_attr( $pt_slug ); ?>" <?php selected( $target_type, $pt_slug ); ?>>
								<?php echo esc_html( $pt_obj->labels->singular_name ); ?>
							</option>
						<?php endforeach; ?>
						<?php foreach ( $taxonomies as $tax_slug => $tax_obj ) : ?>
							<option value="<?php echo esc_attr( 'tax:' . $tax_slug ); ?>" <?php selected( $target_type, 'tax:' . $tax_slug ); ?>>
								<?php echo esc_html( $tax_obj->labels->singular_name ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<select name="status">
						<option value=""><?php esc_html_e( 'All Performance Statuses', 'pwl-web-vitals-tracker' ); ?></option>
						<option value="good" <?php selected( $status, 'good' ); ?>><?php esc_html_e( 'Good (90–100)', 'pwl-web-vitals-tracker' ); ?></option>
						<option value="needs-improvement" <?php selected( $status, 'needs-improvement' ); ?>><?php esc_html_e( 'Needs Improvement (50–89)', 'pwl-web-vitals-tracker' ); ?></option>
						<option value="poor" <?php selected( $status, 'poor' ); ?>><?php esc_html_e( 'Poor (0–49)', 'pwl-web-vitals-tracker' ); ?></option>
					</select>
					<button type="submit" class="button button-secondary"><?php esc_html_e( 'Filter', 'pwl-web-vitals-tracker' ); ?></button>
					<?php if ( $has_filter ) : ?>
						<a href="<?php echo esc_url( $logs_url ); ?>" class="button button-link"><?php esc_html_e( 'Reset', 'pwl-web-vitals-tracker' ); ?></a>
					<?php endif; ?>
				</form>

				<?php echo $history_service->render_history_rows_html( $history_result, true, true, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Returns the most recent formatted check timestamp from a URL summary map.
	 *
	 * @since 1.0.0
	 *
	 * @param array $summaries Strategy summaries.
	 * @return string
	 */
	private static function get_latest_url_checked_time( array $summaries ) {
		$latest_ts   = 0;
		$latest_text = '';

		foreach ( $summaries as $summary ) {
			if ( ! is_array( $summary ) ) {
				continue;
			}
			$ts = isset( $summary['checked_at'] ) ? (int) $summary['checked_at'] : 0;
			if ( $ts >= $latest_ts && ! empty( $summary['checked_at_formatted'] ) ) {
				$latest_ts   = $ts;
				$latest_text = (string) $summary['checked_at_formatted'];
			}
		}

		return $latest_text;
	}
}
