( function () {
	'use strict';

	if ( typeof window.pwlWvtConfig === 'undefined' ) {
		return;
	}

	var config = window.pwlWvtConfig;
	var i18n = config.i18n || {};

	var state = {
		objectType: 'post',
		objectId: 0,
		postTitle: '',
		postUrl: '',
		published: false,
		strategy: config.defaultStrategy || 'mobile',
		activeCategory: 'performance',
		cruxScope: 'page',
		loading: false,
		reportCache: {}
	};

	function getCellKey( objectType, objectId ) {
		return ( objectType === 'term' ? 'term' : 'post' ) + '-' + String( objectId );
	}

	function getCacheKey( objectType, objectId ) {
		return ( objectType === 'term' ? 'term' : 'post' ) + ':' + String( objectId );
	}

	function el( tag, className, textContent ) {
		var node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( typeof textContent !== 'undefined' && textContent !== null ) {
			node.textContent = String( textContent );
		}
		return node;
	}

	function isSectionEnabled( sectionKey ) {
		if ( ! Array.isArray( config.reportSections ) ) {
			return true;
		}
		return config.reportSections.indexOf( sectionKey ) !== -1;
	}

	function statusLabel( status ) {
		switch ( status ) {
			case 'good':
				return i18n.good || 'Good';
			case 'needs-improvement':
				return i18n.needsImprovement || 'Needs Improvement';
			case 'poor':
				return i18n.poor || 'Poor';
			case 'informative':
				return 'Info';
			default:
				return i18n.unknown || 'N/A';
		}
	}

	function isSafeHttpUrl( value ) {
		return typeof value === 'string' && /^https?:\/\/\S+$/i.test( value );
	}

	/**
	 * Safely renders text containing Markdown links [label](https://...) into DOM nodes without innerHTML.
	 */
	function appendFormattedText( container, text ) {
		if ( ! text ) {
			return;
		}
		var str = String( text );
		var linkRegex = /\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g;
		var lastIndex = 0;
		var match;

		while ( ( match = linkRegex.exec( str ) ) !== null ) {
			if ( match.index > lastIndex ) {
				container.appendChild( document.createTextNode( str.slice( lastIndex, match.index ) ) );
			}
			var link = document.createElement( 'a' );
			link.href = match[ 2 ];
			link.target = '_blank';
			link.rel = 'noopener noreferrer';
			link.textContent = match[ 1 ];
			container.appendChild( link );
			lastIndex = linkRegex.lastIndex;
		}

		if ( lastIndex < str.length ) {
			container.appendChild( document.createTextNode( str.slice( lastIndex ) ) );
		}
	}

	function initSettingsControls() {
		var settingsTabs = document.querySelectorAll( '.pwl-wvt-settings-tab' );
		var tabPanels = document.querySelectorAll( '.pwl-wvt-tab-panel' );

		var settingsFooter = document.querySelector( '.pwl-wvt-settings-footer' );

		if ( settingsTabs.length > 0 && tabPanels.length > 0 ) {
			var activateTab = function ( tabKey ) {
				settingsTabs.forEach( function ( btn ) {
					var isMatch = btn.getAttribute( 'data-tab' ) === tabKey;
					btn.classList.toggle( 'nav-tab-active', isMatch );
					btn.setAttribute( 'aria-selected', isMatch ? 'true' : 'false' );
				} );
				tabPanels.forEach( function ( panel ) {
					panel.hidden = panel.getAttribute( 'data-tab-panel' ) !== tabKey;
				} );
				if ( settingsFooter ) {
					settingsFooter.hidden = tabKey === 'about';
				}
				try {
					window.sessionStorage.setItem( 'pwlWvtActiveSettingsTab', tabKey );
				} catch ( err ) {
					// Ignore storage access errors.
				}
			};

			try {
				var savedTab = window.sessionStorage.getItem( 'pwlWvtActiveSettingsTab' );
				if ( savedTab && document.querySelector( '.pwl-wvt-settings-tab[data-tab="' + savedTab + '"]' ) ) {
					activateTab( savedTab );
				}
			} catch ( err ) {
				// Ignore storage access errors.
			}

			settingsTabs.forEach( function ( btn ) {
				btn.addEventListener( 'click', function () {
					activateTab( btn.getAttribute( 'data-tab' ) );
				} );
			} );

			var settingsTabList = document.querySelector( '.pwl-wvt-settings-tabs' );
			if ( settingsTabList ) {
				attachTablistKeyboardNav( settingsTabList, '.pwl-wvt-settings-tab' );
			}
		}

		// Select All / Deselect All helpers on settings checkbox groups.
		var settingsForm = document.querySelector( '.pwl-wvt-settings-form' );
		var unsavedBadge = document.getElementById( 'pwl-wvt-unsaved-badge' );
		var markUnsaved = function () {
			if ( unsavedBadge ) {
				unsavedBadge.hidden = false;
			}
		};

		if ( settingsForm ) {
			settingsForm.addEventListener( 'change', markUnsaved );
			settingsForm.addEventListener( 'input', markUnsaved );
		}

		document.querySelectorAll( '.pwl-wvt-bulk-select' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var group = btn.getAttribute( 'data-pwl-wvt-group' );
				var check = btn.getAttribute( 'data-pwl-wvt-check' ) === '1';
				var box = document.querySelector( '[data-pwl-wvt-group-box="' + group + '"]' );
				if ( ! box ) {
					return;
				}
				box.querySelectorAll( 'input[type="checkbox"]' ).forEach( function ( cb ) {
					cb.checked = check;
				} );
				markUnsaved();
			} );
		} );

		var resetBtn = document.querySelector( '.pwl-wvt-reset-btn' );
		if ( resetBtn ) {
			resetBtn.addEventListener( 'click', function ( event ) {
				var msg = resetBtn.getAttribute( 'data-confirm' ) || 'Reset all settings to defaults?';
				if ( ! window.confirm( msg ) ) {
					event.preventDefault();
				}
			} );
		}

		var toggleBtn = document.getElementById( 'pwl-wvt-toggle-key' );
		var keyInput = document.getElementById( 'pwl_wvt_api_key' );
		var testBtn = document.getElementById( 'pwl-wvt-test-api' );
		var testStatus = document.getElementById( 'pwl-wvt-test-api-status' );
		var strategyInput = document.getElementById( 'pwl_wvt_strategy' );

		if ( toggleBtn && keyInput ) {
			toggleBtn.addEventListener( 'click', function () {
				var isPassword = keyInput.getAttribute( 'type' ) === 'password';
				keyInput.setAttribute( 'type', isPassword ? 'text' : 'password' );
				toggleBtn.textContent = isPassword ? ( i18n.hide || 'Hide' ) : ( i18n.show || 'Show' );
			} );
		}

		if ( testBtn && testStatus ) {
			testBtn.addEventListener( 'click', function () {
				testBtn.disabled = true;
				testStatus.className = 'pwl-wvt-test-status';
				testStatus.textContent = i18n.testingConnection || 'Testing connection...';

				var formData = new FormData();
				formData.append( 'action', 'pwl_wvt_test_api' );
				formData.append( 'nonce', config.testApiNonce );
				formData.append( 'api_key', keyInput ? keyInput.value : '' );
				formData.append( 'strategy', strategyInput ? strategyInput.value : ( config.defaultStrategy || 'mobile' ) );

				fetch( config.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: formData
				} )
					.then( function ( response ) {
						return response.json();
					} )
					.then( function ( payload ) {
						testBtn.disabled = false;
						if ( payload && payload.success && payload.data ) {
							testStatus.className = 'pwl-wvt-test-status is-success';
							testStatus.textContent = payload.data.message || 'OK';
						} else {
							testStatus.className = 'pwl-wvt-test-status is-error';
							testStatus.textContent = ( payload && payload.data && payload.data.message )
								? payload.data.message
								: ( i18n.requestFailed || 'Request failed.' );
						}
					} )
					.catch( function () {
						testBtn.disabled = false;
						testStatus.className = 'pwl-wvt-test-status is-error';
						testStatus.textContent = i18n.requestFailed || 'Request failed.';
					} );
			} );
		}
	}

	function getModalElements() {
		return {
			modal: document.getElementById( 'pwl-wvt-modal' ),
			title: document.getElementById( 'pwl-wvt-modal-title' ),
			url: document.getElementById( 'pwl-wvt-modal-url' ),
			body: document.getElementById( 'pwl-wvt-modal-body' ),
			recheckBtn: document.getElementById( 'pwl-wvt-recheck-btn' ),
			copyBtn: document.getElementById( 'pwl-wvt-copy-btn' ),
			externalLink: document.getElementById( 'pwl-wvt-external-link' ),
			tabs: document.querySelectorAll( '.pwl-wvt-strategy-tab' )
		};
	}

	function updateStrategyTabs() {
		var els = getModalElements();
		els.tabs.forEach( function ( tab ) {
			var isActive = tab.getAttribute( 'data-strategy' ) === state.strategy;
			tab.classList.toggle( 'is-active', isActive );
			tab.setAttribute( 'aria-selected', isActive ? 'true' : 'false' );
			tab.disabled = state.loading || ! state.published;
		} );
		if ( els.recheckBtn ) {
			els.recheckBtn.disabled = state.loading || ! state.published;
		}
		if ( els.copyBtn ) {
			els.copyBtn.disabled = state.loading || ! state.published;
		}
	}

	function renderLoading() {
		var els = getModalElements();
		if ( ! els.body ) {
			return;
		}
		els.body.textContent = '';

		var box = el( 'div', 'pwl-wvt-loading-box' );
		var spinner = el( 'span', 'spinner is-active' );
		var msg = el( 'p', '', i18n.loading || 'Running Google PageSpeed Insights check...' );
		box.appendChild( spinner );
		box.appendChild( msg );
		els.body.appendChild( box );
	}

	function renderError( message ) {
		var els = getModalElements();
		if ( ! els.body ) {
			return;
		}
		els.body.textContent = '';

		var notice = el( 'div', 'pwl-wvt-notice is-error' );
		notice.appendChild( el( 'p', '', message || i18n.requestFailed ) );
		els.body.appendChild( notice );
	}

	var METRIC_GUIDES = {
		tbt:  { short: 'TBT', label: 'Total Blocking Time (TBT)', weight: '30%', pass: '≤ 200ms', warn: '200–600ms', fail: '> 600ms' },
		lcp:  { short: 'LCP', label: 'Largest Contentful Paint (LCP)', weight: '25%', pass: '≤ 2.5s', warn: '2.5–4.0s', fail: '> 4.0s' },
		cls:  { short: 'CLS', label: 'Cumulative Layout Shift (CLS)', weight: '25%', pass: '≤ 0.1', warn: '0.1–0.25', fail: '> 0.25' },
		fcp:  { short: 'FCP', label: 'First Contentful Paint (FCP)', weight: '10%', pass: '≤ 1.8s', warn: '1.8–3.0s', fail: '> 3.0s' },
		si:   { short: 'SI', label: 'Speed Index (SI)', weight: '10%', pass: '≤ 3.4s', warn: '3.4–5.8s', fail: '> 5.8s' },
		inp:  { short: 'INP', label: 'Interaction to Next Paint (INP)', weight: '', pass: '≤ 200ms', warn: '200–500ms', fail: '> 500ms' },
		ttfb: { short: 'TTFB', label: 'Time to First Byte (TTFB)', weight: '', pass: '≤ 0.8s', warn: '0.8–1.8s', fail: '> 1.8s' },
		tti:  { short: 'TTI', label: 'Time to Interactive (TTI)', weight: '', pass: '≤ 3.8s', warn: '3.8–7.3s', fail: '> 7.3s' }
	};

	function buildMetricCard( metric, metricKey, isLab ) {
		var status = metric.status || 'unknown';
		var card = el( 'div', 'pwl-wvt-metric-card pwl-wvt-status-' + status );
		var guide = metricKey && METRIC_GUIDES[ metricKey ] ? METRIC_GUIDES[ metricKey ] : null;

		var labelRow = el( 'div', 'pwl-wvt-metric-label-row' );
		var fullName = ( guide && guide.label ) ? guide.label : metric.label;
		var shortName = ( guide && guide.short ) ? guide.short : metric.label;
		var labelEl = el( 'div', 'pwl-wvt-metric-label' );
		var abbrEl = document.createElement( 'abbr' );
		abbrEl.className = 'pwl-wvt-metric-abbr';
		abbrEl.title = fullName;
		abbrEl.textContent = shortName;
		labelEl.appendChild( abbrEl );
		labelRow.appendChild( labelEl );

		if ( isLab && guide && guide.weight ) {
			var weightEl = el( 'span', 'pwl-wvt-weight-text', guide.weight );
			weightEl.title = ( i18n.perfWeightPrefix || 'Performance Score Weight:' ) + ' ' + guide.weight;
			labelRow.appendChild( weightEl );
		}
		card.appendChild( labelRow );

		var displayValue = String( metric.display_value || '' );
		if ( metricKey === 'ttfb' ) {
			displayValue = displayValue.replace( /^Root document took\s+/i, '' );
		}

		var row = el( 'div', 'pwl-wvt-metric-value-row' );
		row.appendChild( el( 'span', 'pwl-wvt-metric-value pwl-wvt-status-' + status, displayValue ) );

		var badge = el(
			'span',
			'pwl-wvt-badge pwl-wvt-status-' + status,
			statusLabel( status )
		);
		if ( guide ) {
			badge.title = ( i18n.passLabel || 'Pass:' ) + ' ' + guide.pass
				+ ' | ' + ( i18n.needsImpLabel || 'Needs Imp:' ) + ' ' + guide.warn
				+ ' | ' + ( i18n.failLabel || 'Fail:' ) + ' ' + guide.fail;
		}
		row.appendChild( badge );
		card.appendChild( row );

		if ( Array.isArray( metric.distributions ) && metric.distributions.length > 0 ) {
			var distWrap = el( 'div', 'pwl-wvt-dist-wrap' );
			var bar = el( 'div', 'pwl-wvt-dist-bar' );
			var legend = el( 'div', 'pwl-wvt-dist-legend' );

			metric.distributions.forEach( function ( seg ) {
				var pct = parseFloat( seg.percentage ) || 0;
				var segment = el( 'span', 'pwl-wvt-dist-seg is-' + seg.bucket );
				segment.style.width = pct + '%';
				segment.title = statusLabel( seg.bucket ) + ': ' + pct + '%';
				bar.appendChild( segment );

				var legItem = el( 'span', 'pwl-wvt-dist-leg-item is-' + seg.bucket, pct + '%' );
				legend.appendChild( legItem );
			} );

			distWrap.appendChild( bar );
			distWrap.appendChild( legend );
			card.appendChild( distWrap );
		}

		return card;
	}

	function buildScoreLegend() {
		var legend = el( 'div', 'pwl-wvt-score-legend' );
		legend.appendChild( el( 'strong', '', i18n.scoreScaleLabel || 'Score Scale:' ) );

		var items = [
			{ cls: 'is-good', text: i18n.scorePassLabel || '90–100 Pass (Good)' },
			{ cls: 'is-warn', text: i18n.scoreWarnLabel || '50–89 Needs Improvement' },
			{ cls: 'is-poor', text: i18n.scoreFailLabel || '0–49 Fail (Poor)' }
		];
		items.forEach( function ( item ) {
			var chip = el( 'span', 'pwl-wvt-legend-item' );
			chip.appendChild( el( 'span', 'pwl-wvt-legend-dot ' + item.cls ) );
			chip.appendChild( document.createTextNode( item.text ) );
			legend.appendChild( chip );
		} );
		return legend;
	}

	function buildScoringGuideSection() {
		var wrap = el( 'section', 'pwl-wvt-report-section' );
		var group = el( 'details', 'pwl-wvt-audit-group pwl-wvt-scoring-guide' );
		group.appendChild( el( 'summary', 'pwl-wvt-audit-group-summary', i18n.scoringGuideTitle || 'Scoring Guide & Component Weightage' ) );

		var inner = el( 'div', 'pwl-wvt-scoring-guide-body' );
		inner.appendChild(
			el(
				'p',
				'pwl-wvt-muted-note',
				i18n.scoringGuideSummary || 'Global Category Scores (Performance, Accessibility, Best Practices, SEO): 90–100 = Pass (Good), 50–89 = Needs Improvement, 0–49 = Fail (Poor).'
			)
		);

		var tableWrap = el( 'div', 'pwl-wvt-audit-table-wrap' );
		var table = document.createElement( 'table' );
		table.className = 'widefat striped pwl-wvt-audit-table';

		var thead = document.createElement( 'thead' );
		var hr = document.createElement( 'tr' );
		[
			i18n.colComponent || 'Component / Metric',
			i18n.colPerfWeight || 'Performance Weight',
			i18n.colPass || 'Pass (Good)',
			i18n.colNeedsImp || 'Needs Improvement',
			i18n.colFail || 'Fail (Poor)'
		].forEach( function ( col ) {
			hr.appendChild( el( 'th', '', col ) );
		} );
		thead.appendChild( hr );
		table.appendChild( thead );

		var tbody = document.createElement( 'tbody' );
		[ 'tbt', 'lcp', 'cls', 'fcp', 'si', 'inp', 'ttfb' ].forEach( function ( key ) {
			var g = METRIC_GUIDES[ key ];
			var tr = document.createElement( 'tr' );
			tr.appendChild( el( 'td', '', g.label ) );
			tr.appendChild( el( 'td', '', g.weight || ( i18n.fieldDiagnostic || 'Field / Diagnostic' ) ) );
			tr.appendChild( el( 'td', 'pwl-wvt-thresh-good', g.pass ) );
			tr.appendChild( el( 'td', 'pwl-wvt-thresh-warn', g.warn ) );
			tr.appendChild( el( 'td', 'pwl-wvt-thresh-poor', g.fail ) );
			tbody.appendChild( tr );
		} );
		table.appendChild( tbody );
		tableWrap.appendChild( table );
		inner.appendChild( tableWrap );
		group.appendChild( inner );
		wrap.appendChild( group );
		return wrap;
	}

	function attachTablistKeyboardNav( container, tabSelector ) {
		container.addEventListener( 'keydown', function ( event ) {
			if ( event.key !== 'ArrowRight' && event.key !== 'ArrowLeft' ) {
				return;
			}
			var tabs = Array.prototype.slice.call( container.querySelectorAll( tabSelector ) );
			var idx = tabs.indexOf( document.activeElement );
			if ( idx === -1 || tabs.length < 2 ) {
				return;
			}
			event.preventDefault();
			var isRtl = document.documentElement.dir === 'rtl';
			var dir = event.key === 'ArrowRight' ? ( isRtl ? -1 : 1 ) : ( isRtl ? 1 : -1 );
			var nextIdx = ( idx + dir + tabs.length ) % tabs.length;
			tabs[ nextIdx ].focus();
			tabs[ nextIdx ].click();
		} );
	}

	function buildCategoryGauges( data ) {
		var categories = data.categories || {};
		var catKeys = Object.keys( categories );
		if ( catKeys.length === 0 ) {
			return null;
		}

		if ( ! categories[ state.activeCategory ] ) {
			state.activeCategory = catKeys[ 0 ];
		}

		var strip = el( 'div', 'pwl-wvt-gauges-strip' );
		strip.setAttribute( 'role', 'tablist' );
		catKeys.forEach( function ( catKey ) {
			var cat = categories[ catKey ];
			var isActive = state.activeCategory === catKey;
			var btn = el( 'button', 'pwl-wvt-gauge-card' + ( isActive ? ' is-active' : '' ) );
			btn.type = 'button';
			btn.setAttribute( 'role', 'tab' );
			btn.setAttribute( 'aria-selected', isActive ? 'true' : 'false' );

			var scoreText = ( cat.score !== null && typeof cat.score !== 'undefined' ) ? String( cat.score ) : '—';
			var circle = el( 'div', 'pwl-wvt-score-circle pwl-wvt-status-' + ( cat.status || 'unknown' ), scoreText );
			btn.appendChild( circle );
			btn.appendChild( el( 'span', 'pwl-wvt-gauge-label', cat.title || catKey ) );

			btn.addEventListener( 'click', function () {
				state.activeCategory = catKey;
				renderReport( data );
			} );

			strip.appendChild( btn );
		} );

		attachTablistKeyboardNav( strip, '.pwl-wvt-gauge-card' );
		return strip;
	}

	function buildCruxSection( data ) {
		var showPage = isSectionEnabled( 'crux_page' );
		var showOrigin = isSectionEnabled( 'crux_origin' );
		if ( ! showPage && ! showOrigin ) {
			return null;
		}

		var fieldData = data.field_data || {};
		var pageExp = fieldData.page || null;
		var originExp = fieldData.origin || null;
		var pageAvailable = Boolean( pageExp && pageExp.available );
		var originAvailable = Boolean( originExp && originExp.available );

		if ( ! showPage && showOrigin ) {
			state.cruxScope = 'origin';
		} else if ( showPage && ! showOrigin ) {
			state.cruxScope = 'page';
		} else if ( state.cruxScope === 'page' && ! pageAvailable && originAvailable ) {
			state.cruxScope = 'origin';
		} else if ( state.cruxScope === 'origin' && ! originAvailable && pageAvailable ) {
			state.cruxScope = 'page';
		}

		var wrap = el( 'section', 'pwl-wvt-report-section' );
		var isExpanded = ( typeof state.cruxExpanded === 'boolean' ) ? state.cruxExpanded : ( pageAvailable || originAvailable );
		var headerRow = el( 'div', 'pwl-wvt-section-header' + ( isExpanded ? '' : ' is-collapsed' ) );
		headerRow.appendChild( el( 'h3', 'pwl-wvt-section-title', i18n.fieldDataTitle || 'CrUX Field Data' ) );

		var headerControls = el( 'div', 'pwl-wvt-scope-wrap' );
		var scopeWrap = null;

		if ( showPage && showOrigin && ( pageAvailable || originAvailable ) ) {
			var thisUrlTip = i18n.thisUrlTooltip || 'Real-user Chrome Core Web Vitals (last 28 days) for this exact page URL.';
			var originTip = i18n.originTooltip || 'Real-user Chrome Core Web Vitals (last 28 days) aggregated across the entire domain/origin.';
			scopeWrap = el( 'div', 'pwl-wvt-scope-wrap' );
			scopeWrap.hidden = ! isExpanded;
			var toggleWrap = el( 'div', 'pwl-wvt-scope-tabs' );
			[
				{ key: 'page', label: i18n.thisUrlTab || 'This URL', tip: thisUrlTip, available: pageAvailable },
				{ key: 'origin', label: i18n.originTab || 'Origin', tip: originTip, available: originAvailable }
			].forEach( function ( item ) {
				var tabBtn = el( 'button', 'button button-small' + ( state.cruxScope === item.key ? ' button-primary' : '' ), item.label );
				tabBtn.type = 'button';
				tabBtn.title = item.available ? item.tip : ( item.label + ' — ' + ( i18n.noFieldDataShort || 'No CrUX data available yet.' ) );
				if ( ! item.available ) {
					tabBtn.disabled = true;
				}
				tabBtn.addEventListener( 'click', function () {
					if ( ! item.available ) {
						return;
					}
					state.cruxScope = item.key;
					renderReport( data );
				} );
				toggleWrap.appendChild( tabBtn );
			} );

			var infoWrap = el( 'div', 'pwl-wvt-info-tip-wrap' );
			var infoTip = el( 'button', 'pwl-wvt-info-tip' );
			infoTip.type = 'button';
			infoTip.setAttribute( 'aria-label', ( i18n.thisUrlTab || 'This URL' ) + ' vs ' + ( i18n.originTab || 'Origin' ) );
			infoTip.appendChild( el( 'span', 'dashicons dashicons-editor-help' ) );

			var popover = el( 'div', 'pwl-wvt-tooltip-popover' );
			popover.setAttribute( 'role', 'tooltip' );

			var row1 = el( 'div', 'pwl-wvt-tooltip-row' );
			row1.appendChild( el( 'strong', '', i18n.thisUrlTab || 'This URL' ) );
			row1.appendChild( el( 'span', '', thisUrlTip ) );
			popover.appendChild( row1 );

			var row2 = el( 'div', 'pwl-wvt-tooltip-row' );
			row2.appendChild( el( 'strong', '', i18n.originTab || 'Origin' ) );
			row2.appendChild( el( 'span', '', originTip ) );
			popover.appendChild( row2 );

			infoWrap.appendChild( infoTip );
			infoWrap.appendChild( popover );

			scopeWrap.appendChild( toggleWrap );
			scopeWrap.appendChild( infoWrap );
			headerControls.appendChild( scopeWrap );
		}

		var cruxBody = el( 'div', 'pwl-wvt-crux-body' );
		cruxBody.hidden = ! isExpanded;

		var cruxToggleBtn = el( 'button', 'button button-small', isExpanded ? ( i18n.hide || 'Hide' ) : ( i18n.show || 'Show' ) );
		cruxToggleBtn.type = 'button';
		cruxToggleBtn.setAttribute( 'aria-expanded', isExpanded ? 'true' : 'false' );
		cruxToggleBtn.addEventListener( 'click', function () {
			isExpanded = ! isExpanded;
			state.cruxExpanded = isExpanded;
			cruxBody.hidden = ! isExpanded;
			if ( scopeWrap ) {
				scopeWrap.hidden = ! isExpanded;
			}
			headerRow.classList.toggle( 'is-collapsed', ! isExpanded );
			cruxToggleBtn.textContent = isExpanded ? ( i18n.hide || 'Hide' ) : ( i18n.show || 'Show' );
			cruxToggleBtn.setAttribute( 'aria-expanded', isExpanded ? 'true' : 'false' );
		} );
		headerControls.appendChild( cruxToggleBtn );
		headerRow.appendChild( headerControls );

		wrap.appendChild( headerRow );

		var activeExp = state.cruxScope === 'origin' ? originExp : pageExp;
		if ( ! activeExp || ! activeExp.available ) {
			var noField = el( 'div', 'pwl-wvt-notice is-info' );
			noField.appendChild( el( 'p', '', i18n.noFieldData ) );
			cruxBody.appendChild( noField );
			wrap.appendChild( cruxBody );
			return wrap;
		}

		if ( activeExp.overall_category ) {
			var assess = el( 'div', 'pwl-wvt-crux-assessment' );
			assess.appendChild( el( 'strong', '', ( i18n.cruxAssessment || 'Core Web Vitals Assessment:' ) + ' ' ) );
			var passed = activeExp.overall_category.toUpperCase() === 'FAST';
			var assessText = passed
				? ( i18n.cruxPassed || 'Passed' )
				: ( activeExp.overall_status === 'needs-improvement'
					? ( i18n.cruxNeedsImprovement || 'Failed — Needs Improvement' )
					: ( i18n.cruxFailed || statusLabel( activeExp.overall_status ) ) );
			var assessBadge = el(
				'span',
				'pwl-wvt-badge pwl-wvt-status-' + ( activeExp.overall_status || 'unknown' ),
				assessText
			);
			assess.appendChild( assessBadge );

			var assessTipWrap = el( 'div', 'pwl-wvt-info-tip-wrap' );
			var assessTipBtn = el( 'button', 'pwl-wvt-info-tip' );
			assessTipBtn.type = 'button';
			assessTipBtn.setAttribute( 'aria-label', i18n.cruxAssessment || 'Core Web Vitals Assessment' );
			assessTipBtn.appendChild( el( 'span', 'dashicons dashicons-editor-help' ) );

			var assessPopover = el( 'div', 'pwl-wvt-tooltip-popover pwl-wvt-tooltip-popover--left' );
			assessPopover.setAttribute( 'role', 'tooltip' );
			var assessRow = el( 'div', 'pwl-wvt-tooltip-row' );
			assessRow.appendChild( el( 'strong', '', ( i18n.cruxAssessment || 'Core Web Vitals Assessment:' ).replace( /:$/, '' ) ) );
			assessRow.appendChild( el( 'span', '', i18n.cruxAssessmentTooltip || 'Based on 28-day real-user CrUX field data. All Core Web Vitals (LCP, INP, CLS) must be Good to pass, separate from the simulated Lighthouse Performance score.' ) );
			assessPopover.appendChild( assessRow );

			assessTipWrap.appendChild( assessTipBtn );
			assessTipWrap.appendChild( assessPopover );
			assess.appendChild( assessTipWrap );
			cruxBody.appendChild( assess );
		}

		var grid = el( 'div', 'pwl-wvt-metrics-grid' );
		Object.keys( activeExp.metrics || {} ).forEach( function ( key ) {
			grid.appendChild( buildMetricCard( activeExp.metrics[ key ], key, false ) );
		} );
		cruxBody.appendChild( grid );
		wrap.appendChild( cruxBody );

		return wrap;
	}

	function buildLabSection( data ) {
		if ( ! isSectionEnabled( 'lab_metrics' ) ) {
			return null;
		}
		var labData = data.lab_data || {};
		var metrics = labData.metrics || {};
		var screenshot = labData.screenshot || '';

		if ( Object.keys( metrics ).length === 0 && ! screenshot ) {
			return null;
		}

		var wrap = el( 'section', 'pwl-wvt-report-section' );
		wrap.appendChild( el( 'h3', 'pwl-wvt-section-title', i18n.labDataTitle || 'Lighthouse Lab Metrics' ) );

		var layout = el( 'div', 'pwl-wvt-lab-layout' );
		var grid = el( 'div', 'pwl-wvt-metrics-grid pwl-wvt-lab-grid' );
		Object.keys( metrics ).forEach( function ( key ) {
			grid.appendChild( buildMetricCard( metrics[ key ], key, true ) );
		} );
		layout.appendChild( grid );

		if ( /^data:image\/(jpeg|png|webp);base64,[A-Za-z0-9+/=]+$/.test( screenshot ) ) {
			var shotWrap = el( 'div', 'pwl-wvt-screenshot-box' );
			var img = document.createElement( 'img' );
			img.src = screenshot;
			img.alt = i18n.finalScreenshot || 'Final Page Screenshot';
			shotWrap.appendChild( img );
			shotWrap.appendChild( el( 'span', 'pwl-wvt-muted-note', i18n.finalScreenshot || 'Final Page Screenshot' ) );
			layout.appendChild( shotWrap );
		}

		wrap.appendChild( layout );
		return wrap;
	}

	function buildAuditDetailsTable( details ) {
		if ( ! details || ! Array.isArray( details.items ) || details.items.length === 0 ) {
			return null;
		}

		var wrap = el( 'div', 'pwl-wvt-audit-table-wrap' );
		var table = el( 'table', 'widefat striped pwl-wvt-audit-table' );
		var headings = Array.isArray( details.headings ) ? details.headings : [];

		if ( headings.length > 0 ) {
			var thead = document.createElement( 'thead' );
			var trHead = document.createElement( 'tr' );
			headings.forEach( function ( h ) {
				trHead.appendChild( el( 'th', '', h.label || h.key ) );
			} );
			thead.appendChild( trHead );
			table.appendChild( thead );
		}

		var tbody = document.createElement( 'tbody' );
		details.items.forEach( function ( row ) {
			var tr = document.createElement( 'tr' );
			var keys = headings.length > 0 ? headings.map( function ( h ) { return h.key; } ) : Object.keys( row );
			keys.forEach( function ( k ) {
				var td = document.createElement( 'td' );
				var val = row[ k ];
				if ( isSafeHttpUrl( val ) ) {
					var a = document.createElement( 'a' );
					a.href = val;
					a.target = '_blank';
					a.rel = 'noopener noreferrer';
					a.textContent = val;
					td.appendChild( a );
				} else {
					td.textContent = ( typeof val !== 'undefined' && val !== null ) ? String( val ) : '—';
				}
				tr.appendChild( td );
			} );
			tbody.appendChild( tr );
		} );
		table.appendChild( tbody );
		wrap.appendChild( table );

		if ( details.total_count && details.total_count > details.items.length ) {
			var noteText = ( i18n.showingFirstRows || 'Showing first %1$d of %2$d items.' )
				.replace( '%1$d', String( details.items.length ) )
				.replace( '%2$d', String( details.total_count ) );
			wrap.appendChild( el( 'p', 'pwl-wvt-muted-note', noteText ) );
		}

		return wrap;
	}

	function buildAuditRow( audit ) {
		var detailsEl = el( 'details', 'pwl-wvt-audit-item pwl-wvt-status-' + ( audit.status || 'unknown' ) );
		var summary = document.createElement( 'summary' );
		summary.className = 'pwl-wvt-audit-summary';

		var left = el( 'span', 'pwl-wvt-audit-title-wrap' );
		left.appendChild( el( 'span', 'pwl-wvt-audit-dot pwl-wvt-status-' + ( audit.status || 'unknown' ) ) );
		left.appendChild( el( 'span', 'pwl-wvt-audit-title', audit.title ) );
		summary.appendChild( left );

		var right = el( 'span', 'pwl-wvt-audit-meta' );
		if ( audit.display_value ) {
			right.appendChild( el( 'span', 'pwl-wvt-audit-display', audit.display_value ) );
		}
		if ( audit.savings_ms && audit.savings_ms > 0 ) {
			right.appendChild(
				el( 'span', 'pwl-wvt-badge pwl-wvt-status-needs-improvement', ( i18n.potentialSavings || 'Est. savings:' ) + ' ' + audit.savings_ms + ' ms' )
			);
		}
		summary.appendChild( right );
		detailsEl.appendChild( summary );

		var body = el( 'div', 'pwl-wvt-audit-body' );
		if ( audit.description ) {
			var desc = el( 'p', 'pwl-wvt-audit-desc' );
			appendFormattedText( desc, audit.description );
			body.appendChild( desc );
		}

		if ( audit.metric_savings && Object.keys( audit.metric_savings ).length > 0 ) {
			var msWrap = el( 'div', 'pwl-wvt-metric-savings-row' );
			Object.keys( audit.metric_savings ).forEach( function ( mKey ) {
				msWrap.appendChild(
					el( 'span', 'pwl-wvt-badge pwl-wvt-status-unknown', mKey + ' saving: ' + audit.metric_savings[ mKey ] )
				);
			} );
			body.appendChild( msWrap );
		}

		var tableWrap = buildAuditDetailsTable( audit.details );
		if ( tableWrap ) {
			body.appendChild( tableWrap );
		}

		detailsEl.appendChild( body );
		return detailsEl;
	}

	function buildCategoryAuditsSection( data ) {
		var categories = data.categories || {};
		var cat = categories[ state.activeCategory ];
		if ( ! cat || ! cat.audits ) {
			return null;
		}

		var wrap = el( 'section', 'pwl-wvt-report-section' );
		var audits = cat.audits;

		if ( isSectionEnabled( 'opportunities_diagnostics' ) ) {
			var issues = Array.isArray( audits.issues ) ? audits.issues : [];
			var headerRow = el( 'div', 'pwl-wvt-section-header' );
			headerRow.appendChild(
				el( 'h3', 'pwl-wvt-section-title', ( cat.title || '' ) + ' — ' + ( i18n.opportunitiesTitle || 'Opportunities & Diagnostics' ) + ' (' + issues.length + ')' )
			);

			if ( issues.length > 0 ) {
				var tools = el( 'div', 'pwl-wvt-audits-toolbar' );
				var issuesList = el( 'div', 'pwl-wvt-audits-list' );
				var onlyActionable = false;

				var searchInput = document.createElement( 'input' );
				searchInput.type = 'search';
				searchInput.className = 'pwl-wvt-audit-search';
				searchInput.placeholder = i18n.searchAudits || 'Filter audits...';
				searchInput.setAttribute( 'aria-label', i18n.searchAudits || 'Filter audits...' );

				function applyAuditFilters() {
					var query = ( searchInput.value || '' ).toLowerCase().trim();
					issuesList.querySelectorAll( '.pwl-wvt-audit-item' ).forEach( function ( item ) {
						var isActionable = item.classList.contains( 'pwl-wvt-status-poor' ) || item.classList.contains( 'pwl-wvt-status-needs-improvement' );
						var titleText = ( item.querySelector( '.pwl-wvt-audit-title' ) ? item.querySelector( '.pwl-wvt-audit-title' ).textContent : '' ).toLowerCase();
						var hideByStatus = onlyActionable && ! isActionable;
						var hideByQuery = query !== '' && titleText.indexOf( query ) === -1;
						item.hidden = hideByStatus || hideByQuery;
					} );
				}

				searchInput.addEventListener( 'input', applyAuditFilters );
				tools.appendChild( searchInput );

				var hasNonActionable = issues.some( function ( a ) {
					return a.status !== 'poor' && a.status !== 'needs-improvement';
				} );

				if ( hasNonActionable ) {
					var filterBtn = el( 'button', 'button button-small', i18n.failedWarningsOnly || 'Failed & Warnings Only' );
					filterBtn.type = 'button';
					filterBtn.setAttribute( 'aria-pressed', 'false' );
					filterBtn.addEventListener( 'click', function () {
						onlyActionable = ! onlyActionable;
						filterBtn.setAttribute( 'aria-pressed', onlyActionable ? 'true' : 'false' );
						filterBtn.classList.toggle( 'button-primary', onlyActionable );
						applyAuditFilters();
					} );
					tools.appendChild( filterBtn );
				}

				var expandBtn = el( 'button', 'button button-small', i18n.expandAll || 'Expand All' );
				expandBtn.type = 'button';
				expandBtn.addEventListener( 'click', function () {
					var allItems = Array.prototype.slice.call( issuesList.querySelectorAll( '.pwl-wvt-audit-item' ) );
					var anyClosed = allItems.some( function ( item ) {
						return ! item.hidden && ! item.open;
					} );
					allItems.forEach( function ( item ) {
						if ( ! item.hidden ) {
							item.open = anyClosed;
						}
					} );
					expandBtn.textContent = anyClosed ? ( i18n.collapseAll || 'Collapse All' ) : ( i18n.expandAll || 'Expand All' );
				} );
				tools.appendChild( expandBtn );
				headerRow.appendChild( tools );
				wrap.appendChild( headerRow );

				issues.forEach( function ( audit ) {
					issuesList.appendChild( buildAuditRow( audit ) );
				} );
				wrap.appendChild( issuesList );
			} else {
				wrap.appendChild( headerRow );
				var okNotice = el( 'div', 'pwl-wvt-notice' );
				okNotice.appendChild( el( 'p', '', i18n.allAuditsPassed || 'No failed audits or opportunities found.' ) );
				wrap.appendChild( okNotice );
			}
		}

		if ( isSectionEnabled( 'passed_audits' ) ) {
			var passed = Array.isArray( audits.passed ) ? audits.passed : [];
			if ( passed.length > 0 ) {
				var passedGroup = el( 'details', 'pwl-wvt-audit-group' );
				var passedSummary = el( 'summary', 'pwl-wvt-audit-group-summary', ( i18n.passedAuditsTitle || 'Passed Audits' ) + ' (' + passed.length + ')' );
				passedGroup.appendChild( passedSummary );

				var passedList = el( 'div', 'pwl-wvt-audits-list' );
				passed.forEach( function ( audit ) {
					passedList.appendChild( buildAuditRow( audit ) );
				} );
				passedGroup.appendChild( passedList );
				wrap.appendChild( passedGroup );
			}
		}

		if ( isSectionEnabled( 'not_applicable_audits' ) ) {
			var naList = Array.isArray( audits.not_applicable ) ? audits.not_applicable : [];
			if ( naList.length > 0 ) {
				var naGroup = el( 'details', 'pwl-wvt-audit-group' );
				var naSummary = el( 'summary', 'pwl-wvt-audit-group-summary', ( i18n.notApplicableTitle || 'Not Applicable & Manual Audits' ) + ' (' + naList.length + ')' );
				naGroup.appendChild( naSummary );

				var naItems = el( 'div', 'pwl-wvt-audits-list' );
				naList.forEach( function ( audit ) {
					naItems.appendChild( buildAuditRow( audit ) );
				} );
				naGroup.appendChild( naItems );
				wrap.appendChild( naGroup );
			}
		}

		return wrap;
	}

	function buildEnvironmentSection( data ) {
		if ( ! isSectionEnabled( 'environment_info' ) || ! data.environment ) {
			return null;
		}

		var env = data.environment;
		var items = [
			{ label: 'Final URL', value: env.final_url },
			{ label: 'Lighthouse Version', value: env.lighthouse_version },
			{ label: 'Form Factor', value: env.form_factor },
			{ label: 'Captured At (UTC)', value: env.analysis_timestamp || env.fetch_time },
			{ label: 'Benchmark Index', value: env.benchmark_index },
			{ label: 'Network User Agent', value: env.network_user_agent }
		].filter( function ( item ) {
			return item.value !== null && typeof item.value !== 'undefined' && item.value !== '';
		} );

		if ( items.length === 0 ) {
			return null;
		}

		var group = el( 'details', 'pwl-wvt-audit-group pwl-wvt-env-group' );
		group.appendChild( el( 'summary', 'pwl-wvt-audit-group-summary', i18n.environmentTitle || 'Analysis Environment & Metadata' ) );

		var grid = el( 'div', 'pwl-wvt-env-grid' );
		items.forEach( function ( item ) {
			var row = el( 'div', 'pwl-wvt-env-row' );
			row.appendChild( el( 'strong', '', item.label ) );
			row.appendChild( el( 'span', '', String( item.value ) ) );
			grid.appendChild( row );
		} );
		group.appendChild( grid );

		return group;
	}

	function setModalUrl( els, url ) {
		var cleanUrl = url ? String( url ).trim() : '';
		if ( ! els.url ) {
			return;
		}
		els.url.textContent = cleanUrl;
		if ( /^https?:\/\//i.test( cleanUrl ) ) {
			els.url.href = cleanUrl;
		} else {
			els.url.removeAttribute( 'href' );
		}
	}

	function buildSummaryText( data ) {
		var lines = [];
		lines.push( 'Core Web Vitals Report: ' + ( data.url || state.postUrl || '' ) );
		lines.push( 'Strategy: ' + ( state.strategy === 'desktop' ? 'Desktop' : 'Mobile' ) );
		if ( data.checked_at_formatted ) {
			lines.push( ( i18n.checkedAt || 'Checked:' ) + ' ' + data.checked_at_formatted );
		}
		var cats = data.categories || {};
		var scoreParts = [];
		Object.keys( cats ).forEach( function ( k ) {
			if ( cats[ k ] && cats[ k ].score !== null && typeof cats[ k ].score !== 'undefined' ) {
				scoreParts.push( ( cats[ k ].title || k ) + ': ' + cats[ k ].score );
			}
		} );
		if ( scoreParts.length > 0 ) {
			lines.push( 'Scores: ' + scoreParts.join( ' | ' ) );
		}
		var labMetrics = ( data.lab_data && data.lab_data.metrics ) ? data.lab_data.metrics : {};
		var labParts = [];
		Object.keys( labMetrics ).forEach( function ( k ) {
			var g = METRIC_GUIDES[ k ];
			labParts.push( ( g ? g.short : k.toUpperCase() ) + ': ' + labMetrics[ k ].display_value );
		} );
		if ( labParts.length > 0 ) {
			lines.push( 'Lab Metrics: ' + labParts.join( ' | ' ) );
		}
		return lines.join( '\n' );
	}

	function renderReport( data ) {
		var els = getModalElements();
		if ( ! els.body ) {
			return;
		}
		els.body.textContent = '';
		els.body.scrollTop = 0;

		if ( data.url ) {
			setModalUrl( els, data.url );
		}
		if ( els.copyBtn ) {
			els.copyBtn.hidden = false;
			els.copyBtn.textContent = i18n.copySummary || 'Copy Summary';
			els.copyBtn.onclick = function () {
				var text = buildSummaryText( data );
				var showCopied = function () {
					els.copyBtn.textContent = i18n.copiedSummary || 'Copied!';
					window.setTimeout( function () {
						els.copyBtn.textContent = i18n.copySummary || 'Copy Summary';
					}, 2000 );
				};
				if ( navigator.clipboard && navigator.clipboard.writeText ) {
					navigator.clipboard.writeText( text ).then( showCopied );
				} else {
					var ta = document.createElement( 'textarea' );
					ta.value = text;
					ta.style.position = 'fixed';
					ta.style.opacity = '0';
					document.body.appendChild( ta );
					ta.select();
					document.execCommand( 'copy' );
					document.body.removeChild( ta );
					showCopied();
				}
			};
		}
		if ( els.externalLink && data.report_url ) {
			els.externalLink.href = data.report_url;
			els.externalLink.hidden = false;
		}

		// Sticky sub-header: date/cache status bar + Category Gauges Strip.
		var stickyTop = el( 'div', 'pwl-wvt-report-sticky-header' );

		var metaBar = el( 'div', 'pwl-wvt-report-meta-bar' );
		var badgeWrap = el( 'div', 'pwl-wvt-meta-badge-wrap' );
		var badgeLabel = data.from_cache ? ( i18n.cachedBadge || 'Cached' ) : ( i18n.liveBadge || 'Live' );
		var badgeTip = data.from_cache
			? ( i18n.cachedBadgeTooltip || 'Loaded from the plugin\'s saved cache to avoid repeated API calls. Click "Re-check (Bypass Cache)" to fetch fresh data.' )
			: ( i18n.liveBadgeTooltip || 'Freshly fetched from the Google PageSpeed Insights API and saved to the plugin cache.' );

		var statusBadge = el( 'span', 'pwl-wvt-badge pwl-wvt-status-unknown', badgeLabel );
		statusBadge.title = badgeTip;
		badgeWrap.appendChild( statusBadge );

		var cacheInfoWrap = el( 'div', 'pwl-wvt-info-tip-wrap' );
		var cacheInfoBtn = el( 'button', 'pwl-wvt-info-tip' );
		cacheInfoBtn.type = 'button';
		cacheInfoBtn.setAttribute( 'aria-label', badgeLabel + ': ' + badgeTip );
		cacheInfoBtn.appendChild( el( 'span', 'dashicons dashicons-editor-help' ) );

		var cachePopover = el( 'div', 'pwl-wvt-tooltip-popover pwl-wvt-tooltip-popover--left' );
		cachePopover.setAttribute( 'role', 'tooltip' );
		var cacheRow = el( 'div', 'pwl-wvt-tooltip-row' );
		cacheRow.appendChild( el( 'strong', '', badgeLabel ) );
		cacheRow.appendChild( el( 'span', '', badgeTip ) );
		cachePopover.appendChild( cacheRow );

		cacheInfoWrap.appendChild( cacheInfoBtn );
		cacheInfoWrap.appendChild( cachePopover );
		badgeWrap.appendChild( cacheInfoWrap );
		metaBar.appendChild( badgeWrap );
		if ( data.checked_at_formatted ) {
			metaBar.appendChild(
				el( 'span', 'pwl-wvt-muted-note', ( i18n.checkedAt || 'Checked:' ) + ' ' + data.checked_at_formatted )
			);
		}
		stickyTop.appendChild( metaBar );

		// Category Gauges Strip (Performance, Accessibility, Best Practices, SEO).
		var gauges = buildCategoryGauges( data );
		if ( gauges ) {
			stickyTop.appendChild( gauges );
			stickyTop.appendChild( buildScoreLegend() );
		}

		els.body.appendChild( stickyTop );

		var showPerfDetails = state.activeCategory === 'performance' || ! ( data.categories && data.categories.performance );

		// Lab Metrics (visible on Performance tab or if Performance isn't enabled).
		if ( showPerfDetails ) {
			var labSection = buildLabSection( data );
			if ( labSection ) {
				els.body.appendChild( labSection );
			}
		}

		// Category-specific Audits (Opportunities, Diagnostics, Passed, N/A).
		var auditsSection = buildCategoryAuditsSection( data );
		if ( auditsSection ) {
			els.body.appendChild( auditsSection );
		}

		// Scoring Guide & Component Weightage.
		els.body.appendChild( buildScoringGuideSection() );

		// CrUX Field Data (visible on Performance tab or if Performance isn't enabled).
		if ( showPerfDetails ) {
			var cruxSection = buildCruxSection( data );
			if ( cruxSection ) {
				els.body.appendChild( cruxSection );
			}
		}

		// Environment Metadata at bottom.
		var envSection = buildEnvironmentSection( data );
		if ( envSection ) {
			els.body.appendChild( envSection );
		}

		// Back to Top action for long audit lists.
		var backTopWrap = el( 'div', 'pwl-wvt-back-to-top-wrap' );
		var backTopBtn = el( 'button', 'button button-link pwl-wvt-back-to-top', '↑ ' + ( i18n.backToTop || 'Back to Top' ) );
		backTopBtn.type = 'button';
		backTopBtn.addEventListener( 'click', function () {
			if ( els.body && typeof els.body.scrollTo === 'function' ) {
				els.body.scrollTo( { top: 0, behavior: 'smooth' } );
			} else if ( els.body ) {
				els.body.scrollTop = 0;
			}
		} );
		backTopWrap.appendChild( backTopBtn );
		els.body.appendChild( backTopWrap );
	}

	function formatBadgeText( strategyText, data, performanceOnly ) {
		var summaryCats = performanceOnly
			? [ 'performance' ]
			: ( Array.isArray( config.summaryCategories ) ? config.summaryCategories : [ 'performance' ] );
		if ( summaryCats.length === 0 ) {
			return null;
		}

		var shortLabels = config.categoryShortLabels || {};
		var fullLabels = config.categoryFullLabels || {};
		var catScores = data.category_scores || {};
		var catStatuses = data.category_statuses || {};

		if ( Object.keys( catScores ).length === 0 && data.performance_score !== null && typeof data.performance_score !== 'undefined' ) {
			catScores.performance = data.performance_score;
			catStatuses.performance = data.performance_status || 'unknown';
		}

		var parts = [];
		var fullParts = [];
		var tooltipLines = [ strategyText ];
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
			return null;
		}

		Object.keys( fullLabels ).forEach( function ( catKey ) {
			var score = catScores[ catKey ];
			if ( score === null || typeof score === 'undefined' ) {
				return;
			}
			var stat = catStatuses[ catKey ] || 'unknown';
			var statText = stat !== 'unknown' ? ' (' + statusLabel( stat ) + ')' : '';
			tooltipLines.push( fullLabels[ catKey ] + ': ' + String( score ) + statText );
		} );

		var overallStatus = ( data.field_data && data.field_data.overall_status ) ? data.field_data.overall_status : ( data.overall_status || 'unknown' );
		if ( overallStatus === 'good' ) {
			tooltipLines.push( 'CrUX Field Data: ' + ( i18n.cruxPassed || 'Passed' ) );
		} else if ( overallStatus === 'needs-improvement' ) {
			tooltipLines.push( 'CrUX Field Data: ' + ( i18n.cruxNeedsImprovement || 'Failed — Needs Improvement' ) );
		} else if ( overallStatus === 'poor' ) {
			tooltipLines.push( 'CrUX Field Data: ' + ( i18n.cruxFailed || 'Failed' ) );
		}

		if ( data.checked_at_formatted ) {
			tooltipLines.push( ( i18n.checkedAt || 'Checked:' ) + ' ' + data.checked_at_formatted );
		}
		tooltipLines.push( 'Click to view full report' );

		return {
			scoreText: parts.join( ' · ' ),
			ariaText: strategyText + ': ' + fullParts.join( ' · ' ),
			tooltipText: tooltipLines.join( '\n' ),
			status: badgeStatus
		};
	}

	function setBadgeContent( badge, strategyKey, formatted ) {
		var iconClass = strategyKey === 'desktop' ? 'dashicons-desktop' : 'dashicons-smartphone';
		badge.className = 'pwl-wvt-badge pwl-wvt-status-' + formatted.status;
		badge.setAttribute( 'role', 'button' );
		badge.setAttribute( 'tabindex', '0' );
		badge.removeAttribute( 'title' );
		badge.setAttribute( 'data-pwl-wvt-tooltip', formatted.tooltipText || formatted.ariaText );
		badge.setAttribute( 'aria-label', formatted.ariaText );
		badge.textContent = '';

		var icon = el( 'span', 'dashicons ' + iconClass );
		icon.setAttribute( 'aria-hidden', 'true' );
		badge.appendChild( icon );
		badge.appendChild( el( 'span', 'pwl-wvt-badge-text', formatted.scoreText ) );
	}

	function ensureCustomUrlRow( urlHash, targetUrl ) {
		if ( ! urlHash || ! targetUrl ) {
			return;
		}
		var cellKey = getCellKey( 'url', urlHash );
		if ( document.querySelector( '[data-pwl-wvt-cell="' + cellKey + '"]' ) ) {
			return;
		}

		var card = document.getElementById( 'pwl-wvt-recent-urls-card' );
		if ( ! card ) {
			return;
		}

		var emptyMsg = card.querySelector( '.pwl-wvt-url-empty' );
		if ( emptyMsg && emptyMsg.parentNode ) {
			emptyMsg.parentNode.removeChild( emptyMsg );
		}

		var table = card.querySelector( '.pwl-wvt-url-table' );
		if ( ! table ) {
			table = el( 'table', 'widefat striped pwl-wvt-url-table' );
			var thead = document.createElement( 'thead' );
			var headRow = document.createElement( 'tr' );
			[ 'URL', 'Scores', 'Last Checked', 'Actions' ].forEach( function ( heading ) {
				headRow.appendChild( el( 'th', '', heading ) );
			} );
			thead.appendChild( headRow );
			table.appendChild( thead );
			table.appendChild( document.createElement( 'tbody' ) );
			card.appendChild( table );
		}

		var tbody = table.querySelector( 'tbody' );
		if ( ! tbody ) {
			return;
		}

		var tr = document.createElement( 'tr' );
		tr.setAttribute( 'data-pwl-wvt-cell', cellKey );
		tr.setAttribute( 'data-url-hash', urlHash );

		var tdUrl = document.createElement( 'td' );
		var link = document.createElement( 'a' );
		link.href = targetUrl;
		link.target = '_blank';
		link.rel = 'noopener noreferrer';
		link.textContent = targetUrl;
		tdUrl.appendChild( link );
		tr.appendChild( tdUrl );

		var tdScores = document.createElement( 'td' );
		tr.appendChild( tdScores );

		var tdTime = document.createElement( 'td' );
		var timeSpan = el( 'span', 'pwl-wvt-muted-note pwl-wvt-last-checked', '—' );
		timeSpan.setAttribute( 'data-pwl-wvt-time', cellKey );
		tdTime.appendChild( timeSpan );
		tr.appendChild( tdTime );

		var tdActions = document.createElement( 'td' );
		var actionsWrap = el( 'div', 'pwl-wvt-action-icons' );

		var recheckBtn = el( 'button', 'button button-small pwl-wvt-trigger pwl-wvt-icon-btn' );
		recheckBtn.type = 'button';
		recheckBtn.setAttribute( 'data-object-type', 'url' );
		recheckBtn.setAttribute( 'data-object-id', urlHash );
		recheckBtn.setAttribute( 'data-post-title', targetUrl );
		recheckBtn.setAttribute( 'data-post-url', targetUrl );
		recheckBtn.setAttribute( 'data-published', '1' );
		recheckBtn.setAttribute( 'data-force-refresh', '1' );
		recheckBtn.title = 'Re-check URL';
		recheckBtn.setAttribute( 'aria-label', 'Re-check URL' );
		var recheckIcon = el( 'span', 'dashicons dashicons-update' );
		recheckIcon.setAttribute( 'aria-hidden', 'true' );
		recheckBtn.appendChild( recheckIcon );
		actionsWrap.appendChild( recheckBtn );

		var delBtn = el( 'button', 'button button-small pwl-wvt-icon-btn pwl-wvt-delete-url' );
		delBtn.type = 'button';
		delBtn.setAttribute( 'data-url-hash', urlHash );
		delBtn.title = 'Remove from list';
		delBtn.setAttribute( 'aria-label', 'Remove from list' );
		var delIcon = el( 'span', 'dashicons dashicons-trash' );
		delIcon.setAttribute( 'aria-hidden', 'true' );
		delBtn.appendChild( delIcon );
		actionsWrap.appendChild( delBtn );

		tdActions.appendChild( actionsWrap );
		tr.appendChild( tdActions );

		tbody.insertBefore( tr, tbody.firstChild );
	}

	function updateInlineBadges( objectType, objectId, data ) {
		if ( objectType === 'url' && data && data.url_hash && data.target_url ) {
			ensureCustomUrlRow( data.url_hash, data.target_url );
		}
		var cellKey = getCellKey( objectType, objectId );
		var cells = document.querySelectorAll( '[data-pwl-wvt-cell="' + cellKey + '"]' );
		var strategyKey = data.strategy === 'desktop' ? 'desktop' : 'mobile';
		var strategyText = strategyKey === 'desktop' ? ( i18n.desktop || 'Desktop' ) : ( i18n.mobile || 'Mobile' );
		var formatted = formatBadgeText( strategyText, data );

		cells.forEach( function ( cell ) {
			var emptyNote = cell.querySelector( '.pwl-wvt-empty-note' );
			if ( emptyNote ) {
				emptyNote.remove();
			}

			var viewBtn = cell.querySelector( '.pwl-wvt-view-trigger' );
			if ( viewBtn ) {
				viewBtn.hidden = false;
			}

			var refreshIconBtn = cell.querySelector( '.pwl-wvt-trigger' );
			if ( refreshIconBtn ) {
				refreshIconBtn.setAttribute( 'data-force-refresh', '1' );
				if ( cell.classList.contains( 'pwl-wvt-homepage-card' ) ) {
					var labelSpan = refreshIconBtn.querySelector( 'span:not(.dashicons)' );
					if ( labelSpan ) {
						labelSpan.textContent = i18n.recheckHomepage || 'Re-check Homepage';
					}
				}
			}

			var isAdminBarCell = cell.classList.contains( 'pwl-wvt-adminbar-wrap' );
			if ( isAdminBarCell ) {
				cell.setAttribute( 'data-has-saved', '1' );
			}
			var cellFormatted = formatted;
			if ( isAdminBarCell ) {
				if ( config.adminBarDisplay === 'label_only' ) {
					cellFormatted = null;
				} else if ( config.adminBarDisplay !== 'summary_categories' ) {
					cellFormatted = formatBadgeText( strategyText, data, true );
				}
			}

			if ( cellFormatted ) {
				var container = cell.querySelector( '.pwl-wvt-badges' );
				if ( ! container ) {
					container = el( 'div', 'pwl-wvt-badges' );
					container.setAttribute( 'data-pwl-wvt-badges', cellKey );
					var summaryTarget =
						cell.querySelector( '.pwl-wvt-column-main' ) ||
						cell.querySelector( '.pwl-wvt-checker-row' ) ||
						cell.querySelector( '.pwl-wvt-submitbox-header' ) ||
						cell.querySelector( '.pwl-wvt-metabox-summary' ) ||
						cell.querySelector( 'td:nth-child(2)' ) ||
						( cell.classList.contains( 'pwl-wvt-adminbar-wrap' ) ? cell : null );
					if ( summaryTarget ) {
						if ( summaryTarget.classList && summaryTarget.classList.contains( 'pwl-wvt-adminbar-wrap' ) ) {
							summaryTarget.appendChild( container );
						} else {
							summaryTarget.insertBefore( container, summaryTarget.firstChild );
						}
					} else {
						cell.insertBefore( container, cell.firstChild );
					}
				}

				var badge = container.querySelector( '.pwl-wvt-badge[data-strategy="' + strategyKey + '"]' );
				if ( ! badge ) {
					badge = el( 'span', 'pwl-wvt-badge' );
					badge.setAttribute( 'data-strategy', strategyKey );
					if ( strategyKey === 'mobile' && container.firstChild ) {
						container.insertBefore( badge, container.firstChild );
					} else {
						container.appendChild( badge );
					}
				}

				setBadgeContent( badge, strategyKey, cellFormatted );
			}

			if ( config.showLastChecked && data.checked_at_formatted && ! cell.classList.contains( 'pwl-wvt-adminbar-wrap' ) ) {
				var timeNode = cell.querySelector( '.pwl-wvt-last-checked' );
				if ( ! timeNode ) {
					timeNode = el( 'span', 'pwl-wvt-muted-note pwl-wvt-last-checked' );
					timeNode.setAttribute( 'data-pwl-wvt-time', cellKey );

					if ( cell.classList.contains( 'pwl-wvt-submitbox-section' ) ) {
						var submitHeader = cell.querySelector( '.pwl-wvt-submitbox-header' );
						if ( submitHeader && submitHeader.parentNode ) {
							submitHeader.parentNode.insertBefore( timeNode, submitHeader.nextSibling );
						} else {
							cell.appendChild( timeNode );
						}
					} else if ( cell.classList.contains( 'pwl-wvt-metabox' ) ) {
						var metaboxSummary = cell.querySelector( '.pwl-wvt-metabox-summary' );
						if ( metaboxSummary ) {
							metaboxSummary.appendChild( timeNode );
						} else {
							cell.appendChild( timeNode );
						}
					} else {
						cell.appendChild( timeNode );
					}
				}
				timeNode.textContent = ( i18n.lastChecked || 'Last checked:' ) + ' ' + data.checked_at_formatted;
			}
		} );
		if ( objectType === 'post' && objectId ) {
			var historyBox = document.querySelector( '.pwl-wvt-history-metabox[data-post-id="' + String( objectId ) + '"]' );
			if ( historyBox ) {
				loadPostHistoryPage( historyBox, 1 );
			}
		}
	}

	function fetchStrategyCheck( objectType, objectId, strategy, forceRefresh, postUrl ) {
		var formData = new FormData();
		formData.append( 'action', 'pwl_wvt_check_post' );
		formData.append( 'nonce', config.checkNonce );
		formData.append( 'object_type', objectType );
		formData.append( 'object_id', String( objectId ) );
		if ( objectType === 'url' && postUrl ) {
			formData.append( 'post_url', postUrl );
		}
		formData.append( 'strategy', strategy );
		formData.append( 'force_refresh', forceRefresh ? '1' : '0' );

		return fetch( config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData
		} ).then( function ( response ) {
			return response.json();
		} );
	}

	function cacheSessionReport( objectType, objectId, strategy, data ) {
		var cacheKey = getCacheKey( objectType, objectId );
		if ( ! state.reportCache[ cacheKey ] ) {
			state.reportCache[ cacheKey ] = {};
		}
		state.reportCache[ cacheKey ][ strategy ] = data;
	}

	function runCheck( forceRefresh, fetchBothStrategies ) {
		var els = getModalElements();
		if ( ! state.published ) {
			updateStrategyTabs();
			if ( els.copyBtn ) {
				els.copyBtn.hidden = true;
			}
			if ( els.externalLink ) {
				els.externalLink.hidden = true;
			}
			renderError( i18n.unpublishedError );
			return;
		}

		var targetType = state.objectType;
		var targetId = state.objectId;
		var cacheKey = getCacheKey( targetType, targetId );
		var activeStrategy = state.strategy;

		if (
			! forceRefresh &&
			state.reportCache[ cacheKey ] &&
			state.reportCache[ cacheKey ][ activeStrategy ]
		) {
			updateStrategyTabs();
			renderReport( state.reportCache[ cacheKey ][ activeStrategy ] );
			return;
		}

		state.loading = true;
		updateStrategyTabs();
		renderLoading();

		fetchStrategyCheck( targetType, targetId, activeStrategy, forceRefresh, state.postUrl )
			.then( function ( payload ) {
				if ( state.objectType !== targetType || state.objectId !== targetId || state.strategy !== activeStrategy ) {
					return;
				}
				state.loading = false;
				updateStrategyTabs();

				if ( payload && payload.success && payload.data ) {
					var resolvedId = ( targetType === 'url' && payload.data.url_hash ) ? payload.data.url_hash : targetId;
					state.objectId = resolvedId;
					cacheSessionReport( targetType, resolvedId, activeStrategy, payload.data );
					renderReport( payload.data );
					updateInlineBadges( targetType, resolvedId, payload.data );
				} else {
					var message = ( payload && payload.data && payload.data.message )
						? payload.data.message
						: ( i18n.requestFailed || 'Request failed.' );
					renderError( message );
				}
			} )
			.catch( function () {
				if ( state.objectType !== targetType || state.objectId !== targetId || state.strategy !== activeStrategy ) {
					return;
				}
				state.loading = false;
				updateStrategyTabs();
				renderError( i18n.requestFailed || 'Request failed.' );
			} );

		if ( fetchBothStrategies ) {
			var otherStrategy = activeStrategy === 'mobile' ? 'desktop' : 'mobile';
			fetchStrategyCheck( targetType, targetId, otherStrategy, forceRefresh, state.postUrl )
				.then( function ( payload ) {
					if ( payload && payload.success && payload.data ) {
						var otherResolvedId = ( targetType === 'url' && payload.data.url_hash ) ? payload.data.url_hash : targetId;
						cacheSessionReport( targetType, otherResolvedId, otherStrategy, payload.data );
						updateInlineBadges( targetType, otherResolvedId, payload.data );
					}
				} )
				.catch( function () {
					// Keep primary modal UX unaffected if secondary background check fails.
				} );
		}
	}

	function prepareModalShell( options ) {
		var els = getModalElements();
		if ( ! els.modal ) {
			return null;
		}

		state.objectType = options.objectType === 'term' ? 'term' : ( options.objectType === 'url' ? 'url' : 'post' );
		state.objectId = state.objectType === 'url' ? String( options.objectId || '' ) : ( parseInt( options.objectId || options.postId, 10 ) || 0 );
		state.postTitle = options.postTitle || '';
		state.postUrl = options.postUrl || '';
		state.published = Boolean( options.published );
		state.strategy = options.strategy || config.defaultStrategy || 'mobile';
		state.activeCategory = ( Array.isArray( config.enabledCategories ) && config.enabledCategories[ 0 ] )
			? config.enabledCategories[ 0 ]
			: 'performance';
		state.cruxScope = 'page';
		state.cruxExpanded = null;

		if ( els.title ) {
			els.title.textContent = ( i18n.panelTitle || 'PWL Web Vitals Tracker' ) + ( state.postTitle ? ' — ' + state.postTitle : '' );
		}
		setModalUrl( els, state.postUrl );
		if ( els.copyBtn ) {
			els.copyBtn.hidden = true;
		}
		if ( els.externalLink ) {
			els.externalLink.hidden = true;
		}

		state.lastTrigger = document.activeElement && document.activeElement.focus ? document.activeElement : null;
		els.modal.hidden = false;
		document.body.style.overflow = 'hidden';
		var closeBtn = els.modal.querySelector( '.pwl-wvt-modal-close' );
		if ( closeBtn ) {
			closeBtn.focus();
		}
		return els;
	}

	function openModal( options ) {
		if ( ! prepareModalShell( options ) ) {
			return;
		}
		runCheck( Boolean( options.forceRefresh ), true );
	}

	function openSavedModal( options ) {
		var els = prepareModalShell( options );
		if ( ! els ) {
			return;
		}

		var targetType = state.objectType;
		var targetId = state.objectId;
		var cacheKey = getCacheKey( targetType, targetId );
		if (
			state.reportCache[ cacheKey ] &&
			state.reportCache[ cacheKey ][ state.strategy ]
		) {
			updateStrategyTabs();
			renderReport( state.reportCache[ cacheKey ][ state.strategy ] );
			return;
		}

		state.loading = true;
		updateStrategyTabs();
		if ( els.body ) {
			els.body.textContent = '';
			var box = el( 'div', 'pwl-wvt-loading-box' );
			box.appendChild( el( 'span', 'spinner is-active' ) );
			box.appendChild( el( 'p', '', i18n.loadingSaved || 'Loading saved report...' ) );
			els.body.appendChild( box );
		}

		var formData = new FormData();
		formData.append( 'action', 'pwl_wvt_get_saved_report' );
		formData.append( 'nonce', config.checkNonce );
		formData.append( 'object_type', targetType );
		formData.append( 'object_id', String( targetId ) );
		if ( targetType === 'url' && state.postUrl ) {
			formData.append( 'post_url', state.postUrl );
		}

		fetch( config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData
		} )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( payload ) {
				if ( state.objectType !== targetType || state.objectId !== targetId ) {
					return;
				}
				state.loading = false;

				if ( payload && payload.success && payload.data && payload.data.reports ) {
					var reports = payload.data.reports;
					Object.keys( reports ).forEach( function ( strat ) {
						cacheSessionReport( targetType, targetId, strat, reports[ strat ] );
					} );

					if ( ! reports[ state.strategy ] ) {
						var keys = Object.keys( reports );
						if ( keys.length > 0 ) {
							state.strategy = keys[ 0 ];
						}
					}

					updateStrategyTabs();
					if ( reports[ state.strategy ] ) {
						renderReport( reports[ state.strategy ] );
					} else {
						renderError( i18n.requestFailed );
					}
				} else {
					updateStrategyTabs();
					var message = ( payload && payload.data && payload.data.message )
						? payload.data.message
						: ( i18n.requestFailed || 'Request failed.' );
					renderError( message );
				}
			} )
			.catch( function () {
				if ( state.objectType !== targetType || state.objectId !== targetId ) {
					return;
				}
				state.loading = false;
				updateStrategyTabs();
				renderError( i18n.requestFailed || 'Request failed.' );
			} );
	}

	function closeModal() {
		var els = getModalElements();
		if ( ! els.modal || els.modal.hidden ) {
			return;
		}
		els.modal.hidden = true;
		document.body.style.overflow = '';
		if ( state.lastTrigger && typeof state.lastTrigger.focus === 'function' ) {
			state.lastTrigger.focus();
		}
		state.lastTrigger = null;
	}

	function initModalEvents() {
		var els = getModalElements();
		if ( ! els.modal ) {
			return;
		}

		var strategyList = els.modal.querySelector( '.pwl-wvt-strategy-tabs' );
		if ( strategyList ) {
			attachTablistKeyboardNav( strategyList, '.pwl-wvt-strategy-tab' );
		}

		document.addEventListener( 'click', function ( event ) {
			var badgeTrigger = event.target.closest ? event.target.closest( '[data-pwl-wvt-cell] .pwl-wvt-badge[data-strategy]' ) : null;
			if ( badgeTrigger ) {
				var badgeCell = badgeTrigger.closest( '[data-pwl-wvt-cell]' );
				var cellTrigger = badgeCell ? ( badgeCell.querySelector( '.pwl-wvt-view-trigger' ) || badgeCell.querySelector( '.pwl-wvt-trigger' ) || badgeCell.querySelector( '[data-object-id]' ) || badgeCell ) : null;
				if ( cellTrigger && cellTrigger.getAttribute( 'data-object-id' ) ) {
					event.preventDefault();
					openSavedModal( {
						objectType: cellTrigger.getAttribute( 'data-object-type' ) || 'post',
						objectId: cellTrigger.getAttribute( 'data-object-id' ) || cellTrigger.getAttribute( 'data-post-id' ),
						postTitle: cellTrigger.getAttribute( 'data-post-title' ),
						postUrl: cellTrigger.getAttribute( 'data-post-url' ),
						published: cellTrigger.getAttribute( 'data-published' ) === '1',
						strategy: badgeTrigger.getAttribute( 'data-strategy' ) || 'mobile'
					} );
					return;
				}
			}

			var adminBarTop = event.target.closest ? event.target.closest( '#wp-admin-bar-pwl_wvt > a.ab-item' ) : null;
			if ( adminBarTop ) {
				var wrapMeta = adminBarTop.querySelector( '.pwl-wvt-adminbar-wrap' );
				if ( wrapMeta ) {
					event.preventDefault();
					var hasSaved = wrapMeta.getAttribute( 'data-has-saved' ) === '1' || Boolean( wrapMeta.querySelector( '.pwl-wvt-badge' ) );
					var modalOpts = {
						objectType: wrapMeta.getAttribute( 'data-object-type' ) || 'url',
						objectId: wrapMeta.getAttribute( 'data-object-id' ) || '',
						postTitle: wrapMeta.getAttribute( 'data-post-title' ) || '',
						postUrl: wrapMeta.getAttribute( 'data-post-url' ) || '',
						published: true,
						forceRefresh: ! hasSaved
					};
					if ( hasSaved ) {
						openSavedModal( modalOpts );
					} else {
						openModal( modalOpts );
					}
					return;
				}
			}

			var viewTrigger = event.target.closest ? event.target.closest( '.pwl-wvt-view-trigger' ) : null;
			if ( viewTrigger ) {
				event.preventDefault();
				openSavedModal( {
					objectType: viewTrigger.getAttribute( 'data-object-type' ) || 'post',
					objectId: viewTrigger.getAttribute( 'data-object-id' ) || viewTrigger.getAttribute( 'data-post-id' ),
					postTitle: viewTrigger.getAttribute( 'data-post-title' ),
					postUrl: viewTrigger.getAttribute( 'data-post-url' ),
					published: viewTrigger.getAttribute( 'data-published' ) === '1'
				} );
				return;
			}

			var trigger = event.target.closest ? event.target.closest( '.pwl-wvt-trigger' ) : null;
			if ( trigger ) {
				event.preventDefault();
				openModal( {
					objectType: trigger.getAttribute( 'data-object-type' ) || 'post',
					objectId: trigger.getAttribute( 'data-object-id' ) || trigger.getAttribute( 'data-post-id' ),
					postTitle: trigger.getAttribute( 'data-post-title' ),
					postUrl: trigger.getAttribute( 'data-post-url' ),
					published: trigger.getAttribute( 'data-published' ) === '1',
					forceRefresh: trigger.getAttribute( 'data-force-refresh' ) === '1'
				} );
				return;
			}

			var closeEl = event.target.closest ? event.target.closest( '[data-pwl-wvt-close="1"]' ) : null;
			if ( closeEl ) {
				event.preventDefault();
				closeModal();
			}
		} );

		document.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Escape' ) {
				closeModal();
				return;
			}
			if ( ( event.key === 'Enter' || event.key === ' ' ) && event.target && event.target.matches && event.target.matches( '[data-pwl-wvt-cell] .pwl-wvt-badge[data-strategy]' ) ) {
				event.preventDefault();
				event.target.click();
			}
		} );

		els.tabs.forEach( function ( tab ) {
			tab.addEventListener( 'click', function () {
				if ( state.loading ) {
					return;
				}
				var nextStrategy = tab.getAttribute( 'data-strategy' );
				if ( nextStrategy && nextStrategy !== state.strategy ) {
					state.strategy = nextStrategy;
					runCheck( false, false );
				}
			} );
		} );

		if ( els.recheckBtn ) {
			els.recheckBtn.addEventListener( 'click', function () {
				if ( ! state.loading ) {
					runCheck( true, true );
				}
			} );
		}
	}

	function initUrlCheckerControls() {
		var form = document.getElementById( 'pwl-wvt-custom-url-form' );
		var input = document.getElementById( 'pwl-wvt-custom-url-input' );
		var errorEl = document.getElementById( 'pwl-wvt-custom-url-error' );

		if ( form && input ) {
			form.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
				var rawUrl = input.value ? input.value.trim() : '';
				if ( errorEl ) {
					errorEl.hidden = true;
					errorEl.textContent = '';
				}
				if ( ! /^https?:\/\/.+/i.test( rawUrl ) ) {
					if ( errorEl ) {
						errorEl.textContent = 'Please enter a valid http:// or https:// URL.';
						errorEl.hidden = false;
					}
					input.focus();
					return;
				}

				openModal( {
					objectType: 'url',
					objectId: '',
					postTitle: rawUrl,
					postUrl: rawUrl,
					published: true,
					forceRefresh: false
				} );
			} );
		}

		document.addEventListener( 'click', function ( event ) {
			var deleteBtn = event.target.closest ? event.target.closest( '.pwl-wvt-delete-url' ) : null;
			if ( ! deleteBtn ) {
				return;
			}
			var urlHash = deleteBtn.getAttribute( 'data-url-hash' );
			if ( ! urlHash ) {
				return;
			}
			deleteBtn.disabled = true;
			var formData = new FormData();
			formData.append( 'action', 'pwl_wvt_delete_url' );
			formData.append( 'nonce', config.checkNonce );
			formData.append( 'url_hash', urlHash );

			fetch( config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: formData
			} )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( payload ) {
					if ( payload && payload.success ) {
						var row = deleteBtn.closest( 'tr' );
						if ( row && row.parentNode ) {
							row.parentNode.removeChild( row );
						}
					} else {
						deleteBtn.disabled = false;
					}
				} )
				.catch( function () {
					deleteBtn.disabled = false;
				} );
		} );
	}

	function loadPostHistoryPage( metabox, page ) {
		if ( ! metabox ) {
			return;
		}
		var postId = metabox.getAttribute( 'data-post-id' );
		var wrap = metabox.querySelector( '.pwl-wvt-history-table-wrap' );
		if ( ! postId || ! wrap ) {
			return;
		}

		metabox.classList.add( 'is-loading' );
		var formData = new FormData();
		formData.append( 'action', 'pwl_wvt_get_post_history' );
		formData.append( 'nonce', config.checkNonce );
		formData.append( 'post_id', String( postId ) );
		formData.append( 'page', String( page || 1 ) );

		fetch( config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData
		} )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( payload ) {
				metabox.classList.remove( 'is-loading' );
				if ( payload && payload.success && payload.data && typeof payload.data.html === 'string' ) {
					wrap.innerHTML = payload.data.html;
				}
			} )
			.catch( function () {
				metabox.classList.remove( 'is-loading' );
			} );
	}

	function initHistoryMetaboxPagination() {
		document.addEventListener( 'click', function ( event ) {
			var pageBtn = event.target.closest ? event.target.closest( '.pwl-wvt-history-page-btn' ) : null;
			if ( ! pageBtn || pageBtn.disabled ) {
				return;
			}
			var metabox = pageBtn.closest( '.pwl-wvt-history-metabox' );
			var page = parseInt( pageBtn.getAttribute( 'data-page' ), 10 ) || 1;
			event.preventDefault();
			loadPostHistoryPage( metabox, page );
		} );
	}

	window.pwlWvtOpenModal = openModal;
	window.pwlWvtOpenSavedModal = openSavedModal;

	document.addEventListener( 'DOMContentLoaded', function () {
		initSettingsControls();
		initModalEvents();
		initUrlCheckerControls();
		initHistoryMetaboxPagination();
	} );
}() );
