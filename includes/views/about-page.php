<?php
/**
 * Dedicated About subpage template for PWL Web Vitals Tracker.
 *
 * Edit this file directly to update plugin details, developer/agency bio,
 * or external links shown on Core Web Vitals -> About.
 *
 * @package PWL_Web_Vitals_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pwl_wvt_checker_url  = admin_url( 'admin.php?page=' . PWL_WVT_Settings::CHECKER_PAGE_SLUG );
$pwl_wvt_logs_url     = admin_url( 'admin.php?page=' . PWL_WVT_Settings::LOGS_PAGE_SLUG );
$pwl_wvt_settings_url = admin_url( 'admin.php?page=' . PWL_WVT_Settings::PAGE_SLUG );
?>
<div class="wrap pwl-wvt-settings-wrap">
	<div class="pwl-wvt-settings-hero">
		<div>
			<h1><?php esc_html_e( 'About PWL Web Vitals Tracker', 'pwl-web-vitals-tracker' ); ?></h1>
			<p class="pwl-wvt-settings-subtitle">
				<?php esc_html_e( 'Monitor Core Web Vitals, Performance, Accessibility, Best Practices, and SEO directly inside WordPress.', 'pwl-web-vitals-tracker' ); ?>
			</p>
		</div>
		<div class="pwl-wvt-summary-pills">
			<a href="<?php echo esc_url( $pwl_wvt_checker_url ); ?>" class="button button-secondary">
				<?php esc_html_e( 'Check CWV Score', 'pwl-web-vitals-tracker' ); ?>
			</a>
			<a href="<?php echo esc_url( $pwl_wvt_logs_url ); ?>" class="button button-secondary">
				<?php esc_html_e( 'Logs', 'pwl-web-vitals-tracker' ); ?>
			</a>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<a href="<?php echo esc_url( $pwl_wvt_settings_url ); ?>" class="button button-secondary">
					<?php esc_html_e( 'Settings', 'pwl-web-vitals-tracker' ); ?>
				</a>
			<?php endif; ?>
		</div>
	</div>

	<div class="pwl-wvt-card">
		<div class="pwl-wvt-card-header">
			<h2><?php esc_html_e( 'About Prime Web Labs', 'pwl-web-vitals-tracker' ); ?></h2>
			<p><?php esc_html_e( 'Technology and digital engineering agency building high-performance WordPress solutions, custom software, cloud infrastructure, and performance optimization.', 'pwl-web-vitals-tracker' ); ?></p>
		</div>

		<div class="pwl-wvt-about-grid">
			<div class="pwl-wvt-about-box">
				<h3><?php esc_html_e( 'Plugin Information', 'pwl-web-vitals-tracker' ); ?></h3>
				<ul class="pwl-wvt-about-list">
					<li>
						<strong><?php esc_html_e( 'Plugin:', 'pwl-web-vitals-tracker' ); ?></strong>
						<span><?php esc_html_e( 'PWL Web Vitals Tracker', 'pwl-web-vitals-tracker' ); ?></span>
					</li>
					<li>
						<strong><?php esc_html_e( 'Version:', 'pwl-web-vitals-tracker' ); ?></strong>
						<span><?php echo esc_html( PWL_WVT_VERSION ); ?></span>
					</li>
					<li>
						<strong><?php esc_html_e( 'License:', 'pwl-web-vitals-tracker' ); ?></strong>
						<span><?php esc_html_e( 'GPLv2 or later', 'pwl-web-vitals-tracker' ); ?></span>
					</li>
					<li>
						<strong><?php esc_html_e( 'Data Source:', 'pwl-web-vitals-tracker' ); ?></strong>
						<span><?php esc_html_e( 'Google PageSpeed Insights API v5 (CrUX & Lighthouse)', 'pwl-web-vitals-tracker' ); ?></span>
					</li>
				</ul>
			</div>

			<div class="pwl-wvt-about-box">
				<h3><?php esc_html_e( 'Developer & Agency', 'pwl-web-vitals-tracker' ); ?></h3>
				<p class="pwl-wvt-about-desc">
					<?php esc_html_e( 'Developed and maintained by Prime Web Labs. We specialize in WordPress engineering, Core Web Vitals optimization, custom plugins, and scalable web architectures.', 'pwl-web-vitals-tracker' ); ?>
				</p>
				<div class="pwl-wvt-about-actions">
					<a href="https://primeweblabs.com" target="_blank" rel="noopener noreferrer" class="button button-primary">
						<?php esc_html_e( 'Visit Prime Web Labs', 'pwl-web-vitals-tracker' ); ?>
					</a>
					<a href="https://github.com/primeweblabs/pwl-web-vitals-tracker" target="_blank" rel="noopener noreferrer" class="button button-secondary">
						<?php esc_html_e( 'View on GitHub', 'pwl-web-vitals-tracker' ); ?>
					</a>
				</div>
			</div>
		</div>
	</div>
</div>
