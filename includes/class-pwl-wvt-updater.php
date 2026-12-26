<?php
/**
 * GitHub Releases self-updater for PWL Web Vitals Tracker.
 *
 * @package PWL_Web_Vitals_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks GitHub Releases for newer plugin versions and integrates with WordPress core updates.
 *
 * @since 1.0.0
 */
class PWL_WVT_Updater {

	/**
	 * GitHub repository in "owner/repo" format.
	 *
	 * @var string
	 */
	const GITHUB_REPO = 'primeweblabs/pwl-web-vitals-tracker';

	/**
	 * Site transient key for caching the latest GitHub release payload.
	 *
	 * @var string
	 */
	const CACHE_KEY = 'pwl_wvt_github_release';

	/**
	 * Plugin basename (e.g. pwl-web-vitals-tracker/pwl-web-vitals-tracker.php).
	 *
	 * @var string
	 */
	private $plugin_basename;

	/**
	 * Plugin directory slug (e.g. pwl-web-vitals-tracker).
	 *
	 * @var string
	 */
	private $slug;

	/**
	 * Installed plugin version.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Constructor.
	 *
	 * @param string $plugin_file Absolute path to the main plugin file.
	 * @param string $version     Current installed plugin version.
	 */
	public function __construct( $plugin_file, $version ) {
		$this->plugin_basename = plugin_basename( $plugin_file );
		$this->slug            = dirname( $this->plugin_basename );
		$this->version         = (string) $version;
	}

	/**
	 * Registers WordPress update hooks in the admin area.
	 */
	public function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'check_for_update' ) );
		add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( $this, 'fix_source_folder_name' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( $this, 'clear_cache_after_update' ), 10, 2 );
	}

	/**
	 * Injects update data into WordPress's update_plugins transient when a newer GitHub release exists.
	 *
	 * @param object $transient Update transient object.
	 * @return object
	 */
	public function check_for_update( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}

		// Allow manual "Check again" on Dashboard -> Updates to bypass cache.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$force_check = is_admin() && current_user_can( 'update_plugins' ) && ! empty( $_GET['force-check'] );
		$release     = $this->get_latest_release( $force_check );

		if ( ! is_array( $release ) || empty( $release['version'] ) || empty( $release['package'] ) ) {
			return $transient;
		}

		if ( version_compare( $release['version'], $this->version, '>' ) ) {
			$update              = new stdClass();
			$update->slug        = $this->slug;
			$update->plugin      = $this->plugin_basename;
			$update->new_version = $release['version'];
			$update->url         = $release['url'];
			$update->package     = $release['package'];
			$update->tested      = '7.2';

			if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
				$transient->response = array();
			}
			$transient->response[ $this->plugin_basename ] = $update;
		}

		return $transient;
	}

	/**
	 * Populates the "View details" modal in WordPress Admin with GitHub Release notes.
	 *
	 * @param false|object|array $result Existing result.
	 * @param string             $action Requested action.
	 * @param object             $args   Request arguments.
	 * @return false|object|array
	 */
	public function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || empty( $args->slug ) || $this->slug !== $args->slug ) {
			return $result;
		}

		$release = $this->get_latest_release( false );
		if ( ! is_array( $release ) || empty( $release['version'] ) ) {
			return $result;
		}

		$info               = new stdClass();
		$info->name         = 'PWL Web Vitals Tracker';
		$info->slug         = $this->slug;
		$info->version      = $release['version'];
		$info->author       = '<a href="https://primeweblabs.com">Prime Web Labs</a>';
		$info->homepage     = 'https://github.com/' . self::GITHUB_REPO;
		$info->requires     = '6.0';
		$info->tested       = '7.2';
		$info->requires_php = '7.4';
		$info->last_updated = $release['published_at'];
		$info->download_link = $release['package'];

		$changelog = ! empty( $release['body'] )
			? wp_kses_post( wpautop( esc_html( $release['body'] ) ) )
			: '<p>' . esc_html__( 'See the GitHub release page for full release notes.', 'pwl-web-vitals-tracker' ) . '</p>';

		$info->sections = array(
			'description' => '<p>' . esc_html__( 'Monitor Core Web Vitals, Performance, Accessibility, Best Practices, and SEO in WordPress via Google PageSpeed Insights.', 'pwl-web-vitals-tracker' ) . '</p>',
			'changelog'   => $changelog,
		);

		return $info;
	}

	/**
	 * Renames GitHub's extracted archive folder (owner-repo-hash) to match the plugin slug.
	 *
	 * @param string      $source        File source location.
	 * @param string      $remote_source Remote file source location.
	 * @param WP_Upgrader $upgrader      WP_Upgrader instance.
	 * @param array       $hook_extra    Extra arguments passed to hooked filters.
	 * @return string|WP_Error
	 */
	public function fix_source_folder_name( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		global $wp_filesystem;

		if ( empty( $hook_extra['plugin'] ) || $this->plugin_basename !== $hook_extra['plugin'] ) {
			return $source;
		}

		if ( ! $wp_filesystem || ! is_object( $wp_filesystem ) ) {
			return $source;
		}

		$corrected_source = trailingslashit( $remote_source ) . $this->slug . '/';
		if ( trailingslashit( $source ) === $corrected_source ) {
			return $source;
		}

		if ( $wp_filesystem->move( $source, $corrected_source ) ) {
			return $corrected_source;
		}

		return new WP_Error(
			'pwl_wvt_rename_failed',
			__( 'Unable to rename the downloaded GitHub release directory.', 'pwl-web-vitals-tracker' )
		);
	}

	/**
	 * Clears the cached GitHub release transient after a plugin update completes.
	 *
	 * @param WP_Upgrader $upgrader WP_Upgrader instance.
	 * @param array       $options  Array of bulk item update data.
	 */
	public function clear_cache_after_update( $upgrader, $options ) {
		if (
			isset( $options['action'], $options['type'], $options['plugins'] )
			&& 'update' === $options['action']
			&& 'plugin' === $options['type']
			&& is_array( $options['plugins'] )
			&& in_array( $this->plugin_basename, $options['plugins'], true )
		) {
			delete_site_transient( self::CACHE_KEY );
		}
	}

	/**
	 * Fetches and caches the latest release metadata from GitHub Releases API.
	 *
	 * @param bool $force_refresh Whether to bypass the cached transient.
	 * @return array<string, string>|null
	 */
	private function get_latest_release( $force_refresh = false ) {
		if ( ! $force_refresh ) {
			$cached = get_site_transient( self::CACHE_KEY );
			if ( is_array( $cached ) ) {
				return ! empty( $cached['error'] ) ? null : $cached;
			}
		}

		$api_url  = 'https://api.github.com/repos/' . self::GITHUB_REPO . '/releases/latest';
		$response = wp_remote_get(
			$api_url,
			array(
				'timeout' => 15,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url( '/' ),
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			set_site_transient( self::CACHE_KEY, array( 'error' => 1 ), HOUR_IN_SECONDS );
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data['tag_name'] ) ) {
			set_site_transient( self::CACHE_KEY, array( 'error' => 1 ), HOUR_IN_SECONDS );
			return null;
		}

		$package = ! empty( $data['zipball_url'] ) ? (string) $data['zipball_url'] : '';
		if ( ! empty( $data['assets'] ) && is_array( $data['assets'] ) ) {
			foreach ( $data['assets'] as $asset ) {
				if (
					! empty( $asset['browser_download_url'] )
					&& ! empty( $asset['name'] )
					&& '.zip' === strtolower( substr( (string) $asset['name'], -4 ) )
				) {
					$package = (string) $asset['browser_download_url'];
					break;
				}
			}
		}

		$release = array(
			'version'      => ltrim( (string) $data['tag_name'], 'vV' ),
			'url'          => ! empty( $data['html_url'] ) ? esc_url_raw( (string) $data['html_url'] ) : 'https://github.com/' . self::GITHUB_REPO,
			'package'      => esc_url_raw( $package ),
			'body'         => ! empty( $data['body'] ) ? (string) $data['body'] : '',
			'published_at' => ! empty( $data['published_at'] ) ? substr( (string) $data['published_at'], 0, 10 ) : '',
		);

		set_site_transient( self::CACHE_KEY, $release, 12 * HOUR_IN_SECONDS );
		return $release;
	}
}
