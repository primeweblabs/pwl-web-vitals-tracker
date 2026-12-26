( function () {
	'use strict';

	if (
		typeof window.wp === 'undefined' ||
		typeof window.wp.plugins === 'undefined' ||
		typeof window.wp.element === 'undefined' ||
		typeof window.wp.components === 'undefined' ||
		typeof window.wp.data === 'undefined' ||
		typeof window.pwlWvtConfig === 'undefined'
	) {
		return;
	}

	var el = window.wp.element.createElement;
	var registerPlugin = window.wp.plugins.registerPlugin;
	var Button = window.wp.components.Button;
	var useSelect = window.wp.data.useSelect;
	var PluginPostStatusInfo =
		( window.wp.editor && window.wp.editor.PluginPostStatusInfo ) ||
		( window.wp.editPost && window.wp.editPost.PluginPostStatusInfo );

	if ( ! PluginPostStatusInfo ) {
		return;
	}

	var config = window.pwlWvtConfig;
	var i18n = config.i18n || {};

	function renderInitialBadges( postId ) {
		var summaryCats = Array.isArray( config.summaryCategories ) ? config.summaryCategories : [ 'performance' ];
		var shortLabels = config.categoryShortLabels || {};
		var fullLabels = config.categoryFullLabels || {};
		var summaries = ( config.initialPostId === postId && config.initialSummaries ) ? config.initialSummaries : {};
		var badges = [];

		if ( summaryCats.length > 0 ) {
			[ 'mobile', 'desktop' ].forEach( function ( key ) {
				var item = summaries[ key ];
				if ( ! item ) {
					return;
				}
				var catScores = item.category_scores || {};
				var catStatuses = item.category_statuses || {};
				if ( Object.keys( catScores ).length === 0 && item.performance_score !== null && typeof item.performance_score !== 'undefined' ) {
					catScores.performance = item.performance_score;
					catStatuses.performance = item.performance_status || 'unknown';
				}

				var label = key === 'desktop' ? ( i18n.desktop || 'Desktop' ) : ( i18n.mobile || 'Mobile' );
				var parts = [];
				var fullParts = [];
				var tooltipLines = [ label ];
				var badgeStatus = 'unknown';
				summaryCats.forEach( function ( catKey ) {
					var score = catScores[ catKey ];
					if ( score === null || typeof score === 'undefined' ) {
						return;
					}
					if ( badgeStatus === 'unknown' ) {
						badgeStatus = catStatuses[ catKey ] || 'unknown';
					}
					var fullLabel = fullLabels[ catKey ] || shortLabels[ catKey ] || catKey;
					fullParts.push( fullLabel + ' ' + String( score ) );
					if ( summaryCats.length === 1 && catKey === 'performance' ) {
						parts.push( String( score ) );
					} else {
						parts.push( ( shortLabels[ catKey ] || catKey ) + ' ' + String( score ) );
					}
				} );

				if ( parts.length === 0 ) {
					return;
				}

				var statusMap = {
					good: i18n.good || 'Good',
					'needs-improvement': i18n.needsImprovement || 'Needs Improvement',
					poor: i18n.poor || 'Poor'
				};
				Object.keys( fullLabels ).forEach( function ( catKey ) {
					var score = catScores[ catKey ];
					if ( score === null || typeof score === 'undefined' ) {
						return;
					}
					var stat = catStatuses[ catKey ] || 'unknown';
					var statText = statusMap[ stat ] ? ' (' + statusMap[ stat ] + ')' : '';
					tooltipLines.push( fullLabels[ catKey ] + ': ' + String( score ) + statText );
				} );
				if ( item.overall_status === 'good' ) {
					tooltipLines.push( 'CrUX Field Data: ' + ( i18n.cruxPassed || 'Passed' ) );
				} else if ( item.overall_status === 'needs-improvement' ) {
					tooltipLines.push( 'CrUX Field Data: ' + ( i18n.cruxNeedsImprovement || 'Failed — Needs Improvement' ) );
				} else if ( item.overall_status === 'poor' ) {
					tooltipLines.push( 'CrUX Field Data: ' + ( i18n.cruxFailed || 'Failed' ) );
				}
				if ( item.checked_at_formatted ) {
					tooltipLines.push( ( i18n.checkedAt || 'Checked:' ) + ' ' + item.checked_at_formatted );
				}
				tooltipLines.push( 'Click to view full report' );

				var iconClass = key === 'desktop' ? 'dashicons-desktop' : 'dashicons-smartphone';
				var scoreText = parts.join( ' · ' );
				var ariaLabel = label + ': ' + fullParts.join( ' · ' );
				var tooltipText = tooltipLines.join( '\n' );
				badges.push(
					el(
						'span',
						{
							key: key,
							className: 'pwl-wvt-badge pwl-wvt-status-' + badgeStatus,
							'data-strategy': key,
							role: 'button',
							tabIndex: 0,
							'data-pwl-wvt-tooltip': tooltipText,
							'aria-label': ariaLabel
						},
						el( 'span', { className: 'dashicons ' + iconClass, 'aria-hidden': 'true' } ),
						el( 'span', { className: 'pwl-wvt-badge-text' }, scoreText )
					)
				);
			} );
		}

		return el(
			'div',
			{
				className: 'pwl-wvt-badges',
				'data-pwl-wvt-badges': 'post-' + String( postId )
			},
			badges
		);
	}

	function getInitialLatestTime( postId ) {
		if ( ! config.showLastChecked || config.initialPostId !== postId || ! config.initialSummaries ) {
			return '';
		}

		var latestTs = 0;
		var latestFormatted = '';
		[ 'mobile', 'desktop' ].forEach( function ( key ) {
			var item = config.initialSummaries[ key ];
			if ( item && item.checked_at_formatted ) {
				var ts = parseInt( item.checked_at, 10 ) || 0;
				if ( ts >= latestTs ) {
					latestTs = ts;
					latestFormatted = item.checked_at_formatted;
				}
			}
		} );

		return latestFormatted;
	}

	function PwlWvtPostStatusControl() {
		var postData = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			if ( ! editor ) {
				return {
					postId: 0,
					status: '',
					title: '',
					permalink: ''
				};
			}

			return {
				postId: editor.getCurrentPostId(),
				status: editor.getEditedPostAttribute( 'status' ),
				title: editor.getEditedPostAttribute( 'title' ),
				permalink: editor.getPermalink()
			};
		}, [] );

		var isPublished = postData.status === 'publish';
		var initialLatestTime = getInitialLatestTime( postData.postId );
		var hasSavedReport = Boolean( config.initialPostId === postData.postId && config.initialHasSaved );

		function handleClick() {
			if ( typeof window.pwlWvtOpenModal === 'function' ) {
				window.pwlWvtOpenModal( {
					objectType: 'post',
					objectId: postData.postId,
					postTitle: postData.title,
					postUrl: postData.permalink,
					published: isPublished
				} );
			}
		}

		function handleViewClick() {
			if ( typeof window.pwlWvtOpenSavedModal === 'function' ) {
				window.pwlWvtOpenSavedModal( {
					objectType: 'post',
					objectId: postData.postId,
					postTitle: postData.title,
					postUrl: postData.permalink,
					published: isPublished
				} );
			}
		}

		var hasCheckLabel = typeof config.buttonLabel === 'string' && config.buttonLabel.length > 0;
		var hasViewLabel = typeof config.viewButtonLabel === 'string' && config.viewButtonLabel.length > 0;
		var showViewBtn = ! Array.isArray( config.summaryCategories ) || config.summaryCategories.length === 0;
		var checkAriaLabel = hasCheckLabel ? config.buttonLabel : ( i18n.checkDefaultLabel || 'Check Core Web Vitals' );
		var viewAriaLabel = hasViewLabel ? config.viewButtonLabel : ( i18n.viewPreviousReport || 'View previous report' );

		return el(
			PluginPostStatusInfo,
			{ className: 'pwl-wvt-block-status-panel' },
			el(
				'div',
				{ className: 'pwl-wvt-block-status-row', 'data-pwl-wvt-cell': 'post-' + String( postData.postId ) },
				renderInitialBadges( postData.postId ),
				initialLatestTime
					? el(
						'span',
						{
							className: 'pwl-wvt-muted-note pwl-wvt-last-checked',
							'data-pwl-wvt-time': 'post-' + String( postData.postId )
						},
						( i18n.lastChecked || 'Last checked:' ) + ' ' + initialLatestTime
					)
					: null,
				el(
					'div',
					{ className: 'pwl-wvt-action-icons', style: { width: '100%' } },
					el(
						Button,
						{
							variant: 'secondary',
							className: ( hasCheckLabel ? 'pwl-wvt-labeled-btn' : 'pwl-wvt-icon-btn' ),
							onClick: handleClick,
							'data-object-type': 'post',
							'data-object-id': String( postData.postId ),
							'data-post-title': postData.title || '',
							'data-post-url': postData.permalink || '',
							'data-published': isPublished ? '1' : '0',
							title: checkAriaLabel,
							'aria-label': checkAriaLabel
						},
						el( 'span', { className: 'dashicons dashicons-update', 'aria-hidden': 'true' } ),
						hasCheckLabel ? el( 'span', { className: 'pwl-wvt-btn-text' }, config.buttonLabel ) : null
					),
					showViewBtn
						? el(
							'button',
							{
								type: 'button',
								className: 'button button-secondary pwl-wvt-view-trigger ' + ( hasViewLabel ? 'pwl-wvt-labeled-btn' : 'pwl-wvt-icon-btn' ),
								hidden: ! hasSavedReport,
								onClick: handleViewClick,
								title: viewAriaLabel,
								'aria-label': viewAriaLabel
							},
							el( 'span', { className: 'dashicons dashicons-visibility', 'aria-hidden': 'true' } ),
							hasViewLabel ? el( 'span', { className: 'pwl-wvt-btn-text' }, config.viewButtonLabel ) : null
						)
						: null
				),
				! isPublished
					? el(
						'span',
						{ className: 'pwl-wvt-muted-note' },
						i18n.unpublishedShort || 'Publish to check'
					)
					: null
			)
		);
	}

	registerPlugin( 'pwl-web-vitals-tracker-status-info', {
		render: PwlWvtPostStatusControl
	} );
}() );
