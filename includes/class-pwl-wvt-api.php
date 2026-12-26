<?php
/**
 * Google PageSpeed Insights API client for PWL Web Vitals Tracker.
 *
 * @package PWL_Web_Vitals_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles requests to the Google PageSpeed Insights v5 API and normalizes Core Web Vitals and Lighthouse data.
 *
 * @since 1.0.0
 */
class PWL_WVT_API {

	/**
	 * Google PageSpeed Insights v5 endpoint.
	 *
	 * @var string
	 */
	const API_ENDPOINT = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

	/**
	 * Valid Lighthouse category slugs supported by PageSpeed Insights v5.
	 *
	 * @var string[]
	 */
	const VALID_CATEGORIES = array( 'performance', 'accessibility', 'best-practices', 'seo' );

	/**
	 * Temporarily maps the local testing domain to the public domain for PageSpeed API checks.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url Source URL.
	 * @return string Mapped URL.
	 */
	public static function prepare_target_url( $url ) {
		/**
		 * Filters the target URL before sending it to the Google PageSpeed Insights API.
		 *
		 * @since 1.0.0
		 *
		 * @param string $url Target URL.
		 */
		return (string) apply_filters( 'pwl_wvt_target_url', (string) $url );
	}

	/**
	 * Runs a PageSpeed Insights check for a URL or returns a cached result.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $url            Target public URL to inspect.
	 * @param string   $strategy       Device strategy ('mobile' or 'desktop').
	 * @param string   $api_key        Optional Google PageSpeed Insights API key.
	 * @param int      $cache_duration Cache duration in minutes (0 disables caching).
	 * @param bool     $force_refresh  Whether to bypass transient cache.
	 * @param string[] $categories     Lighthouse categories to request.
	 * @param bool     $use_transient  Whether to read/write wp_options transients.
	 * @return array|WP_Error Normalized Core Web Vitals and Lighthouse report array or WP_Error on failure.
	 */
	public function analyze_url( $url, $strategy = 'mobile', $api_key = '', $cache_duration = 60, $force_refresh = false, $categories = array( 'performance' ), $use_transient = true ) {
		$url = esc_url_raw( self::prepare_target_url( $url ) );
		if ( empty( $url ) || ! wp_http_validate_url( $url ) ) {
			return new WP_Error(
				'pwl_wvt_invalid_url',
				__( 'The target URL is invalid or not publicly formatted.', 'pwl-web-vitals-tracker' )
			);
		}

		$strategy       = ( 'desktop' === $strategy ) ? 'desktop' : 'mobile';
		$cache_duration = absint( $cache_duration );
		$categories     = $this->sanitize_categories( $categories );
		$cache_key      = $this->get_cache_key( $url, $strategy, $categories );

		if ( $use_transient && ! $force_refresh && $cache_duration > 0 ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				$cached['from_cache'] = true;
				return $cached;
			}
		}

		$request_url = $this->build_request_url( $url, $strategy, $api_key, $categories );

		$response = wp_remote_get(
			$request_url,
			array(
				'timeout' => 60,
				'headers' => array(
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'pwl_wvt_request_failed',
				sprintf(
					/* translators: %s: HTTP error message */
					__( 'Could not connect to Google PageSpeed Insights API: %s', 'pwl-web-vitals-tracker' ),
					$response->get_error_message()
				)
			);
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$raw_body    = wp_remote_retrieve_body( $response );
		$decoded     = json_decode( $raw_body, true );

		if ( 200 !== (int) $status_code || ! is_array( $decoded ) ) {
			$api_error_message = $this->extract_api_error_message( $decoded, $status_code );
			return new WP_Error( 'pwl_wvt_api_error', $api_error_message );
		}

		$normalized = $this->normalize_response( $decoded, $url, $strategy, $categories );

		if ( $use_transient && $cache_duration > 0 ) {
			set_transient( $cache_key, $normalized, $cache_duration * MINUTE_IN_SECONDS );
		}

		return $normalized;
	}

	/**
	 * Sanitizes and normalizes requested Lighthouse category slugs.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $categories Candidate categories array.
	 * @return string[] Validated list of category slugs.
	 */
	private function sanitize_categories( $categories ) {
		if ( ! is_array( $categories ) ) {
			$categories = array( 'performance' );
		}

		$filtered = array_values( array_intersect( self::VALID_CATEGORIES, array_map( 'sanitize_key', $categories ) ) );
		return ! empty( $filtered ) ? $filtered : array( 'performance' );
	}

	/**
	 * Builds the PageSpeed Insights v5 request URL with repeated category parameters.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $url        Target URL.
	 * @param string   $strategy   Device strategy.
	 * @param string   $api_key    Optional API key.
	 * @param string[] $categories Validated category slugs.
	 * @return string Full request URL.
	 */
	private function build_request_url( $url, $strategy, $api_key, array $categories ) {
		$query_args = array(
			'url'      => $url,
			'strategy' => $strategy,
		);

		if ( ! empty( $api_key ) ) {
			$query_args['key'] = $api_key;
		}

		$request_url = add_query_arg( $query_args, self::API_ENDPOINT );

		foreach ( $categories as $category ) {
			$request_url .= '&category=' . rawurlencode( $category );
		}

		return $request_url;
	}

	/**
	 * Builds a deterministic transient key for a URL, strategy, and category set.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $url        Target URL.
	 * @param string   $strategy   Device strategy.
	 * @param string[] $categories Requested categories.
	 * @return string Transient key.
	 */
	private function get_cache_key( $url, $strategy, array $categories ) {
		return 'pwl_wvt_' . md5( $url . '|' . $strategy . '|' . implode( ',', $categories ) );
	}

	/**
	 * Extracts a human-readable error message from a Google API error payload.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $decoded     Decoded JSON body.
	 * @param int   $status_code HTTP status code.
	 * @return string Translated error message.
	 */
	private function extract_api_error_message( $decoded, $status_code ) {
		if ( is_array( $decoded ) && isset( $decoded['error']['message'] ) && is_string( $decoded['error']['message'] ) ) {
			return sprintf(
				/* translators: 1: HTTP status code, 2: Google API error message */
				__( 'PageSpeed Insights API error (%1$d): %2$s', 'pwl-web-vitals-tracker' ),
				(int) $status_code,
				sanitize_text_field( $decoded['error']['message'] )
			);
		}

		return sprintf(
			/* translators: %d: HTTP status code */
			__( 'PageSpeed Insights API returned unexpected HTTP status %d.', 'pwl-web-vitals-tracker' ),
			(int) $status_code
		);
	}

	/**
	 * Normalizes raw PageSpeed Insights v5 JSON into a comprehensive structured report.
	 *
	 * @since 1.0.0
	 *
	 * @param array    $data       Decoded API response.
	 * @param string   $url        Checked URL.
	 * @param string   $strategy   Checked strategy.
	 * @param string[] $categories Requested categories.
	 * @return array Normalized result array.
	 */
	private function normalize_response( array $data, $url, $strategy, array $categories ) {
		$lighthouse = isset( $data['lighthouseResult'] ) && is_array( $data['lighthouseResult'] )
			? $data['lighthouseResult']
			: array();

		$raw_categories = isset( $lighthouse['categories'] ) && is_array( $lighthouse['categories'] )
			? $lighthouse['categories']
			: array();
		$raw_audits     = isset( $lighthouse['audits'] ) && is_array( $lighthouse['audits'] )
			? $lighthouse['audits']
			: array();

		$normalized_categories = $this->extract_categories( $raw_categories, $raw_audits, $categories );

		$perf_score  = $normalized_categories['performance']['score'] ?? null;
		$perf_status = $normalized_categories['performance']['status'] ?? $this->score_to_status( $perf_score );

		$page_crux   = $this->extract_crux_experience( $data['loadingExperience'] ?? array() );
		$origin_crux = $this->extract_crux_experience( $data['originLoadingExperience'] ?? array() );

		$primary_crux    = $page_crux['available'] ? $page_crux : $origin_crux;
		$origin_fallback = ! $page_crux['available'] && $origin_crux['available'];

		$lab_metrics = $this->extract_lab_metrics( $raw_audits );
		$screenshot  = $this->extract_final_screenshot( $raw_audits );
		$environment = $this->extract_environment_info( $data, $lighthouse );

		$checked_at = time();
		$report_url = add_query_arg(
			array(
				'url'         => $url,
				'form_factor' => $strategy,
			),
			'https://pagespeed.web.dev/analysis'
		);

		$category_scores   = array();
		$category_statuses = array();
		foreach ( $normalized_categories as $cat_id => $cat_data ) {
			$category_scores[ $cat_id ]   = $cat_data['score'];
			$category_statuses[ $cat_id ] = $cat_data['status'];
		}

		return array(
			'url'                  => $url,
			'strategy'             => $strategy,
			'checked_at'           => $checked_at,
			'checked_at_formatted' => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $checked_at ),
			'from_cache'           => false,
			'report_url'           => $report_url,
			'performance_score'    => $perf_score,
			'performance_status'   => $perf_status,
			'category_scores'      => $category_scores,
			'category_statuses'    => $category_statuses,
			'categories'           => $normalized_categories,
			'field_data'           => array(
				'available'        => $primary_crux['available'],
				'origin_fallback'  => $origin_fallback,
				'overall_category' => $primary_crux['overall_category'],
				'overall_status'   => $primary_crux['overall_status'],
				'metrics'          => $primary_crux['metrics'],
				'page'             => $page_crux,
				'origin'           => $origin_crux,
			),
			'lab_data'             => array(
				'metrics'    => $lab_metrics,
				'screenshot' => $screenshot,
			),
			'environment'          => $environment,
		);
	}

	/**
	 * Extracts all Lighthouse categories and their categorized audit lists.
	 *
	 * @since 1.0.0
	 *
	 * @param array    $raw_categories Lighthouse categories map.
	 * @param array    $raw_audits     Lighthouse audits map.
	 * @param string[] $requested      Requested category order.
	 * @return array Normalized categories map.
	 */
	private function extract_categories( array $raw_categories, array $raw_audits, array $requested ) {
		$default_titles = array(
			'performance'    => __( 'Performance', 'pwl-web-vitals-tracker' ),
			'accessibility'  => __( 'Accessibility', 'pwl-web-vitals-tracker' ),
			'best-practices' => __( 'Best Practices', 'pwl-web-vitals-tracker' ),
			'seo'            => __( 'SEO', 'pwl-web-vitals-tracker' ),
		);

		$output = array();

		foreach ( $requested as $cat_id ) {
			if ( empty( $raw_categories[ $cat_id ] ) || ! is_array( $raw_categories[ $cat_id ] ) ) {
				continue;
			}

			$cat       = $raw_categories[ $cat_id ];
			$score_raw = isset( $cat['score'] ) && is_numeric( $cat['score'] ) ? (float) $cat['score'] : null;
			$score     = null !== $score_raw ? (int) round( $score_raw * 100 ) : null;
			$title     = isset( $cat['title'] ) && is_string( $cat['title'] )
				? sanitize_text_field( $cat['title'] )
				: ( $default_titles[ $cat_id ] ?? $cat_id );

			$audit_refs = isset( $cat['auditRefs'] ) && is_array( $cat['auditRefs'] ) ? $cat['auditRefs'] : array();
			$grouped    = $this->extract_category_audits( $audit_refs, $raw_audits );

			$output[ $cat_id ] = array(
				'id'          => $cat_id,
				'title'       => $title,
				'description' => isset( $cat['description'] ) && is_string( $cat['description'] ) ? sanitize_text_field( $cat['description'] ) : '',
				'score'       => $score,
				'status'      => $this->score_to_status( $score ),
				'audits'      => $grouped,
			);
		}

		return $output;
	}

	/**
	 * Groups audits belonging to a category into failed/opportunities, passed, and not-applicable/manual.
	 *
	 * @since 1.0.0
	 *
	 * @param array $audit_refs Category auditRefs array.
	 * @param array $raw_audits Full Lighthouse audits map.
	 * @return array Grouped audits array.
	 */
	private function extract_category_audits( array $audit_refs, array $raw_audits ) {
		$issues         = array();
		$passed         = array();
		$not_applicable = array();
		$seen           = array();

		foreach ( $audit_refs as $ref ) {
			if ( empty( $ref['id'] ) || ! is_string( $ref['id'] ) ) {
				continue;
			}

			$audit_id = sanitize_key( $ref['id'] );
			if ( isset( $seen[ $audit_id ] ) || empty( $raw_audits[ $ref['id'] ] ) || ! is_array( $raw_audits[ $ref['id'] ] ) ) {
				continue;
			}
			$seen[ $audit_id ] = true;

			$raw_audit = $raw_audits[ $ref['id'] ];
			$group     = isset( $ref['group'] ) && is_string( $ref['group'] ) ? sanitize_key( $ref['group'] ) : '';
			$mode      = isset( $raw_audit['scoreDisplayMode'] ) ? sanitize_text_field( $raw_audit['scoreDisplayMode'] ) : 'binary';

			// Metrics and screenshot thumbnails are already rendered in dedicated sections.
			if ( in_array( $audit_id, array( 'final-screenshot', 'screenshot-thumbnails', 'metrics' ), true ) ) {
				continue;
			}

			$normalized_audit = $this->normalize_single_audit( $ref['id'], $raw_audit, $group, $mode );

			if ( in_array( $mode, array( 'notApplicable', 'manual' ), true ) ) {
				$not_applicable[] = $normalized_audit;
				continue;
			}

			if ( 'informative' === $mode ) {
				$has_items = ! empty( $normalized_audit['details']['items'] );
				if ( $has_items || ! empty( $normalized_audit['display_value'] ) ) {
					$issues[] = $normalized_audit;
				} else {
					$not_applicable[] = $normalized_audit;
				}
				continue;
			}

			$raw_score = isset( $raw_audit['score'] ) && is_numeric( $raw_audit['score'] ) ? (float) $raw_audit['score'] : null;
			if ( null !== $raw_score && $raw_score >= 0.9 ) {
				$passed[] = $normalized_audit;
			} else {
				$issues[] = $normalized_audit;
			}
		}

		// Prioritize opportunities / lowest-scoring issues first.
		usort(
			$issues,
			static function ( $a, $b ) {
				$a_savings = (float) ( $a['savings_ms'] ?? 0 );
				$b_savings = (float) ( $b['savings_ms'] ?? 0 );
				if ( $a_savings !== $b_savings ) {
					return $b_savings <=> $a_savings;
				}

				$a_score = null === $a['score'] ? 999 : (int) $a['score'];
				$b_score = null === $b['score'] ? 999 : (int) $b['score'];
				return $a_score <=> $b_score;
			}
		);

		return array(
			'issues'         => $issues,
			'passed'         => $passed,
			'not_applicable' => $not_applicable,
		);
	}

	/**
	 * Normalizes a single Lighthouse audit entry including savings and detail items.
	 *
	 * @since 1.0.0
	 *
	 * @param string $audit_id  Raw audit identifier.
	 * @param array  $raw_audit Raw Lighthouse audit array.
	 * @param string $group     Audit group key.
	 * @param string $mode      Score display mode.
	 * @return array Normalized audit structure.
	 */
	private function normalize_single_audit( $audit_id, array $raw_audit, $group, $mode ) {
		$score_raw = isset( $raw_audit['score'] ) && is_numeric( $raw_audit['score'] ) ? (float) $raw_audit['score'] : null;
		$score     = null !== $score_raw ? (int) round( $score_raw * 100 ) : null;

		$status = 'unknown';
		if ( in_array( $mode, array( 'informative', 'notApplicable', 'manual' ), true ) ) {
			$status = 'informative';
		} elseif ( null !== $score ) {
			$status = $this->score_to_status( $score );
		}

		$raw_details   = isset( $raw_audit['details'] ) && is_array( $raw_audit['details'] ) ? $raw_audit['details'] : array();
		$savings_ms    = isset( $raw_details['overallSavingsMs'] ) && is_numeric( $raw_details['overallSavingsMs'] ) ? round( (float) $raw_details['overallSavingsMs'] ) : 0;
		$savings_bytes = isset( $raw_details['overallSavingsBytes'] ) && is_numeric( $raw_details['overallSavingsBytes'] ) ? (int) $raw_details['overallSavingsBytes'] : 0;

		$metric_savings = array();
		if ( ! empty( $raw_audit['metricSavings'] ) && is_array( $raw_audit['metricSavings'] ) ) {
			foreach ( $raw_audit['metricSavings'] as $metric_key => $val ) {
				if ( is_numeric( $val ) && (float) $val > 0 ) {
					$metric_savings[ sanitize_text_field( $metric_key ) ] = round( (float) $val, 2 );
				}
			}
		}

		return array(
			'id'             => sanitize_text_field( $audit_id ),
			'title'          => isset( $raw_audit['title'] ) ? sanitize_text_field( $raw_audit['title'] ) : sanitize_text_field( $audit_id ),
			'description'    => isset( $raw_audit['description'] ) ? sanitize_text_field( $raw_audit['description'] ) : '',
			'display_value'  => isset( $raw_audit['displayValue'] ) ? sanitize_text_field( $raw_audit['displayValue'] ) : '',
			'score'          => $score,
			'mode'           => $mode,
			'status'         => $status,
			'group'          => $group,
			'savings_ms'     => $savings_ms,
			'savings_bytes'  => $savings_bytes,
			'metric_savings' => $metric_savings,
			'details'        => $this->normalize_audit_details( $raw_details ),
		);
	}

	/**
	 * Normalizes Lighthouse audit detail tables/lists into a safe, compact tabular structure.
	 *
	 * @since 1.0.0
	 *
	 * @param array $raw_details Raw audit `details` payload.
	 * @return array Normalized headings and rows.
	 */
	private function normalize_audit_details( array $raw_details ) {
		$type = isset( $raw_details['type'] ) && is_string( $raw_details['type'] ) ? sanitize_key( $raw_details['type'] ) : '';
		if ( empty( $raw_details['items'] ) || ! is_array( $raw_details['items'] ) ) {
			return array(
				'type'     => $type,
				'headings' => array(),
				'items'    => array(),
			);
		}

		$headings = array();
		if ( ! empty( $raw_details['headings'] ) && is_array( $raw_details['headings'] ) ) {
			foreach ( $raw_details['headings'] as $heading ) {
				if ( ! is_array( $heading ) ) {
					continue;
				}
				$key   = isset( $heading['key'] ) && is_string( $heading['key'] ) ? $heading['key'] : '';
				$label = isset( $heading['label'] ) && is_string( $heading['label'] )
					? sanitize_text_field( $heading['label'] )
					: ( isset( $heading['text'] ) && is_string( $heading['text'] ) ? sanitize_text_field( $heading['text'] ) : '' );
				$vtype = isset( $heading['valueType'] ) && is_string( $heading['valueType'] ) ? sanitize_key( $heading['valueType'] ) : 'text';

				if ( '' !== $key ) {
					$headings[] = array(
						'key'        => sanitize_text_field( $key ),
						'label'      => '' !== $label ? $label : sanitize_text_field( $key ),
						'value_type' => $vtype,
					);
				}
			}
		}

		$items     = array();
		$max_items = 25;
		foreach ( array_slice( $raw_details['items'], 0, $max_items ) as $raw_item ) {
			if ( ! is_array( $raw_item ) ) {
				continue;
			}

			$row = array();
			if ( ! empty( $headings ) ) {
				foreach ( $headings as $heading ) {
					$col_key         = $heading['key'];
					$row[ $col_key ] = $this->format_detail_cell_value( $raw_item[ $col_key ] ?? null, $heading['value_type'] );
				}
			} else {
				foreach ( $raw_item as $k => $v ) {
					if ( is_scalar( $v ) || is_array( $v ) ) {
						$row[ sanitize_text_field( (string) $k ) ] = $this->format_detail_cell_value( $v, 'text' );
					}
				}
			}

			if ( ! empty( $row ) ) {
				$items[] = $row;
			}
		}

		return array(
			'type'        => $type,
			'headings'    => $headings,
			'items'       => $items,
			'total_count' => count( $raw_details['items'] ),
		);
	}

	/**
	 * Formats a single Lighthouse audit detail cell into a clean human-readable string.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed  $value      Raw cell value.
	 * @param string $value_type Lighthouse heading valueType.
	 * @return string Formatted value.
	 */
	private function format_detail_cell_value( $value, $value_type ) {
		if ( null === $value || '' === $value ) {
			return '—';
		}

		if ( is_array( $value ) ) {
			if ( isset( $value['snippet'] ) && is_string( $value['snippet'] ) ) {
				return sanitize_text_field( $value['snippet'] );
			}
			if ( isset( $value['selector'] ) && is_string( $value['selector'] ) ) {
				return sanitize_text_field( $value['selector'] );
			}
			if ( isset( $value['url'] ) && is_string( $value['url'] ) ) {
				return esc_url_raw( $value['url'] );
			}
			if ( isset( $value['value'] ) && is_scalar( $value['value'] ) ) {
				return sanitize_text_field( (string) $value['value'] );
			}
			if ( isset( $value['text'] ) && is_scalar( $value['text'] ) ) {
				return sanitize_text_field( (string) $value['text'] );
			}
			return sanitize_text_field( wp_json_encode( $value ) );
		}

		if ( 'bytes' === $value_type && is_numeric( $value ) ) {
			$bytes = (float) $value;
			if ( $bytes >= 1048576 ) {
				return number_format_i18n( $bytes / 1048576, 2 ) . ' MB';
			}
			if ( $bytes >= 1024 ) {
				return number_format_i18n( $bytes / 1024, 1 ) . ' KiB';
			}
			return number_format_i18n( $bytes, 0 ) . ' B';
		}

		if ( in_array( $value_type, array( 'ms', 'timespanMs' ), true ) && is_numeric( $value ) ) {
			return number_format_i18n( (float) $value, 0 ) . ' ms';
		}

		if ( 'numeric' === $value_type && is_numeric( $value ) ) {
			return number_format_i18n( (float) $value, 2 );
		}

		if ( 'url' === $value_type && is_string( $value ) ) {
			return esc_url_raw( $value );
		}

		return sanitize_text_field( (string) $value );
	}

	/**
	 * Extracts a CrUX loadingExperience / originLoadingExperience object with metric distributions.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $experience Raw CrUX experience array.
	 * @return array Normalized CrUX structure.
	 */
	private function extract_crux_experience( $experience ) {
		if ( ! is_array( $experience ) || empty( $experience['metrics'] ) || ! is_array( $experience['metrics'] ) ) {
			return array(
				'available'        => false,
				'overall_category' => '',
				'overall_status'   => 'unknown',
				'metrics'          => array(),
			);
		}

		$overall_category = isset( $experience['overall_category'] ) ? sanitize_text_field( $experience['overall_category'] ) : '';

		return array(
			'available'        => true,
			'overall_category' => $overall_category,
			'overall_status'   => $this->crux_category_to_status( $overall_category ),
			'metrics'          => $this->extract_field_metrics( $experience['metrics'] ),
		);
	}

	/**
	 * Extracts CrUX field Core Web Vitals metrics and Good/NI/Poor distributions.
	 *
	 * @since 1.0.0
	 *
	 * @param array $metrics Raw CrUX metrics array.
	 * @return array Normalized field metrics.
	 */
	private function extract_field_metrics( array $metrics ) {
		if ( empty( $metrics ) ) {
			return array();
		}

		$definitions = array(
			'LARGEST_CONTENTFUL_PAINT_MS'     => array(
				'key'   => 'lcp',
				'label' => __( 'Largest Contentful Paint (LCP)', 'pwl-web-vitals-tracker' ),
				'unit'  => 's',
			),
			'INTERACTION_TO_NEXT_PAINT'       => array(
				'key'   => 'inp',
				'label' => __( 'Interaction to Next Paint (INP)', 'pwl-web-vitals-tracker' ),
				'unit'  => 'ms',
			),
			'CUMULATIVE_LAYOUT_SHIFT_SCORE'   => array(
				'key'   => 'cls',
				'label' => __( 'Cumulative Layout Shift (CLS)', 'pwl-web-vitals-tracker' ),
				'unit'  => 'cls',
			),
			'FIRST_CONTENTFUL_PAINT_MS'       => array(
				'key'   => 'fcp',
				'label' => __( 'First Contentful Paint (FCP)', 'pwl-web-vitals-tracker' ),
				'unit'  => 's',
			),
			'EXPERIMENTAL_TIME_TO_FIRST_BYTE' => array(
				'key'   => 'ttfb',
				'label' => __( 'Time to First Byte (TTFB)', 'pwl-web-vitals-tracker' ),
				'unit'  => 's',
			),
		);

		$extracted = array();

		foreach ( $definitions as $api_key => $meta ) {
			if ( empty( $metrics[ $api_key ] ) || ! is_array( $metrics[ $api_key ] ) ) {
				continue;
			}

			$raw_metric = $metrics[ $api_key ];
			$percentile = isset( $raw_metric['percentile'] ) ? (float) $raw_metric['percentile'] : null;
			$category   = isset( $raw_metric['category'] ) ? sanitize_text_field( $raw_metric['category'] ) : '';

			$distributions = array();
			if ( ! empty( $raw_metric['distributions'] ) && is_array( $raw_metric['distributions'] ) ) {
				foreach ( array_slice( $raw_metric['distributions'], 0, 3 ) as $idx => $dist ) {
					$proportion      = isset( $dist['proportion'] ) && is_numeric( $dist['proportion'] ) ? round( (float) $dist['proportion'] * 100, 1 ) : 0;
					$distributions[] = array(
						'bucket'     => 0 === $idx ? 'good' : ( 1 === $idx ? 'needs-improvement' : 'poor' ),
						'percentage' => $proportion,
					);
				}
			}

			$extracted[ $meta['key'] ] = array(
				'key'           => $meta['key'],
				'label'         => $meta['label'],
				'display_value' => $this->format_crux_value( $percentile, $meta['unit'] ),
				'category'      => $category,
				'status'        => $this->crux_category_to_status( $category ),
				'distributions' => $distributions,
			);
		}

		return $extracted;
	}

	/**
	 * Extracts Lighthouse lab metrics from the PageSpeed response.
	 *
	 * @since 1.0.0
	 *
	 * @param array $audits Raw Lighthouse audits array.
	 * @return array Normalized lab metrics.
	 */
	private function extract_lab_metrics( array $audits ) {
		$definitions = array(
			'first-contentful-paint'   => array(
				'key'   => 'fcp',
				'label' => __( 'First Contentful Paint (FCP)', 'pwl-web-vitals-tracker' ),
			),
			'largest-contentful-paint' => array(
				'key'   => 'lcp',
				'label' => __( 'Largest Contentful Paint (LCP)', 'pwl-web-vitals-tracker' ),
			),
			'total-blocking-time'      => array(
				'key'   => 'tbt',
				'label' => __( 'Total Blocking Time (TBT)', 'pwl-web-vitals-tracker' ),
			),
			'cumulative-layout-shift'  => array(
				'key'   => 'cls',
				'label' => __( 'Cumulative Layout Shift (CLS)', 'pwl-web-vitals-tracker' ),
			),
			'speed-index'              => array(
				'key'   => 'si',
				'label' => __( 'Speed Index', 'pwl-web-vitals-tracker' ),
			),
			'interactive'              => array(
				'key'   => 'tti',
				'label' => __( 'Time to Interactive (TTI)', 'pwl-web-vitals-tracker' ),
			),
			'server-response-time'     => array(
				'key'   => 'ttfb',
				'label' => __( 'Server Response Time (TTFB)', 'pwl-web-vitals-tracker' ),
			),
		);

		$extracted = array();

		foreach ( $definitions as $audit_id => $meta ) {
			if ( empty( $audits[ $audit_id ] ) || ! is_array( $audits[ $audit_id ] ) ) {
				continue;
			}

			$audit         = $audits[ $audit_id ];
			$score_raw     = isset( $audit['score'] ) && is_numeric( $audit['score'] ) ? (float) $audit['score'] : null;
			$score_percent = null !== $score_raw ? (int) round( $score_raw * 100 ) : null;
			$display_value = isset( $audit['displayValue'] ) ? sanitize_text_field( $audit['displayValue'] ) : __( 'N/A', 'pwl-web-vitals-tracker' );
			if ( 'ttfb' === $meta['key'] && 0 === stripos( $display_value, 'Root document took ' ) ) {
				$display_value = trim( substr( $display_value, strlen( 'Root document took ' ) ) );
			}

			$extracted[ $meta['key'] ] = array(
				'key'           => $meta['key'],
				'label'         => $meta['label'],
				'display_value' => $display_value,
				'score'         => $score_percent,
				'status'        => $this->score_to_status( $score_percent ),
			);
		}

		return $extracted;
	}

	/**
	 * Extracts a validated data URI screenshot thumbnail from Lighthouse final-screenshot audit.
	 *
	 * @since 1.0.0
	 *
	 * @param array $audits Raw Lighthouse audits array.
	 * @return string Base64 image data URI or empty string.
	 */
	private function extract_final_screenshot( array $audits ) {
		$raw_data = $audits['final-screenshot']['details']['data'] ?? '';
		if ( ! is_string( $raw_data ) ) {
			return '';
		}

		if ( preg_match( '/^data:image\/(jpeg|png|webp);base64,[A-Za-z0-9+\/=]+$/', $raw_data ) ) {
			return $raw_data;
		}

		return '';
	}

	/**
	 * Extracts Lighthouse runtime and environment metadata.
	 *
	 * @since 1.0.0
	 *
	 * @param array $data       Full API response.
	 * @param array $lighthouse Lighthouse result array.
	 * @return array Normalized environment details.
	 */
	private function extract_environment_info( array $data, array $lighthouse ) {
		$env      = isset( $lighthouse['environment'] ) && is_array( $lighthouse['environment'] ) ? $lighthouse['environment'] : array();
		$settings = isset( $lighthouse['configSettings'] ) && is_array( $lighthouse['configSettings'] ) ? $lighthouse['configSettings'] : array();

		return array(
			'final_url'          => isset( $lighthouse['finalDisplayedUrl'] )
				? esc_url_raw( $lighthouse['finalDisplayedUrl'] )
				: ( isset( $lighthouse['finalUrl'] ) ? esc_url_raw( $lighthouse['finalUrl'] ) : '' ),
			'lighthouse_version' => isset( $lighthouse['lighthouseVersion'] ) ? sanitize_text_field( $lighthouse['lighthouseVersion'] ) : '',
			'fetch_time'         => isset( $lighthouse['fetchTime'] ) ? sanitize_text_field( $lighthouse['fetchTime'] ) : '',
			'form_factor'        => isset( $settings['emulatedFormFactor'] ) ? sanitize_text_field( $settings['emulatedFormFactor'] ) : '',
			'host_user_agent'    => isset( $env['hostUserAgent'] ) ? sanitize_text_field( $env['hostUserAgent'] ) : '',
			'network_user_agent' => isset( $env['networkUserAgent'] ) ? sanitize_text_field( $env['networkUserAgent'] ) : '',
			'benchmark_index'    => isset( $env['benchmarkIndex'] ) && is_numeric( $env['benchmarkIndex'] ) ? round( (float) $env['benchmarkIndex'], 0 ) : null,
			'analysis_timestamp' => isset( $data['analysisUTCTimestamp'] ) ? sanitize_text_field( $data['analysisUTCTimestamp'] ) : '',
		);
	}

	/**
	 * Formats a raw CrUX percentile number for human display.
	 *
	 * @since 1.0.0
	 *
	 * @param float|null $value Raw percentile value.
	 * @param string     $unit  Target display unit ('s', 'ms', or 'cls').
	 * @return string Formatted metric string.
	 */
	private function format_crux_value( $value, $unit ) {
		if ( null === $value ) {
			return __( 'N/A', 'pwl-web-vitals-tracker' );
		}

		if ( 'cls' === $unit ) {
			return number_format_i18n( $value / 100, 2 );
		}

		if ( 'ms' === $unit ) {
			return sprintf(
				/* translators: %s: milliseconds value */
				__( '%s ms', 'pwl-web-vitals-tracker' ),
				number_format_i18n( $value, 0 )
			);
		}

		return sprintf(
			/* translators: %s: seconds value */
			__( '%s s', 'pwl-web-vitals-tracker' ),
			number_format_i18n( $value / 1000, 1 )
		);
	}

	/**
	 * Maps a 0-100 Lighthouse score to a status slug.
	 *
	 * @since 1.0.0
	 *
	 * @param int|null $score Score from 0 to 100.
	 * @return string Status slug ('good', 'needs-improvement', 'poor', or 'unknown').
	 */
	private function score_to_status( $score ) {
		if ( null === $score ) {
			return 'unknown';
		}

		if ( $score >= 90 ) {
			return 'good';
		}

		if ( $score >= 50 ) {
			return 'needs-improvement';
		}

		return 'poor';
	}

	/**
	 * Maps a CrUX category string to a status slug.
	 *
	 * @since 1.0.0
	 *
	 * @param string $category CrUX category ('FAST', 'AVERAGE', 'SLOW').
	 * @return string Status slug ('good', 'needs-improvement', 'poor', or 'unknown').
	 */
	private function crux_category_to_status( $category ) {
		switch ( strtoupper( (string) $category ) ) {
			case 'FAST':
				return 'good';
			case 'AVERAGE':
				return 'needs-improvement';
			case 'SLOW':
				return 'poor';
			default:
				return 'unknown';
		}
	}
}
