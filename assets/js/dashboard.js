/**
 * KMBK Metric Engine Interactive Analytics Dashboard (Zero external chart dependencies).
 */
(function () {
	'use strict';

	var app = document.getElementById('kmbkmt-app');
	var cfg = window.kmbkMetricEngineAdmin;
	if (!app || !cfg || !cfg.statsUrl) {
		return;
	}

	var state = {
		tab: app.getAttribute('data-active-tab') || 'overview',
		range: '30d',
		start: '',
		end: '',
		metric: 'visitors',
		compare: true,
		filters: {},
		data: null
	};

	var COLORS = ['#4f46e5', '#0ea5e9', '#10b981', '#f59e0b', '#ec4899', '#8b5cf6', '#64748b'];

	function esc(str) {
		var div = document.createElement('div');
		div.textContent = str == null ? '' : String(str);
		return div.innerHTML;
	}

	function fmtNum(n) {
		var v = Number(n || 0);
		return v.toLocaleString();
	}

	function fmtTime(sec) {
		var s = Math.round(Number(sec || 0));
		if (s < 60) return s + 's';
		var m = Math.floor(s / 60);
		var rem = s % 60;
		return m + 'm ' + (rem < 10 ? '0' : '') + rem + 's';
	}

	function buildQueryUrl() {
		var url = new URL(cfg.statsUrl, window.location.origin);
		url.searchParams.set('range', state.range);
		if (state.range === 'custom' && state.start && state.end) {
			url.searchParams.set('start', state.start);
			url.searchParams.set('end', state.end);
		}
		Object.keys(state.filters).forEach(function (k) {
			if (state.filters[k]) {
				url.searchParams.set(k, state.filters[k]);
			}
		});
		return url.toString();
	}

	function fetchStats() {
		var chartEl = document.getElementById('kmbkmt-main-chart');
		if (chartEl && !state.data) {
			chartEl.innerHTML = '<div class="kmbkmt-loading">Loading analytics data...</div>';
		}

		fetch(buildQueryUrl(), {
			headers: { 'X-WP-Nonce': cfg.nonce },
			credentials: 'same-origin'
		})
			.then(function (r) {
				if (!r.ok) throw new Error('HTTP ' + r.status);
				return r.json();
			})
			.then(function (data) {
				state.data = data;
				renderAll();
			})
			.catch(function (err) {
				if (chartEl) {
					chartEl.innerHTML = '<div class="kmbkmt-loading">Could not load analytics data (' + esc(err.message) + ').</div>';
				}
			});
	}

	function renderAll() {
		if (!state.data) return;
		renderFilters();
		renderKpis();
		renderChart();
		renderTabPanels();
		var labelEl = document.getElementById('kmbkmt-range-label');
		if (labelEl && state.data.range) {
			labelEl.textContent = state.data.range.label || '';
		}
		// Notify Pro extensions (e.g., CSV export button) of active state.
		window.dispatchEvent(new CustomEvent('kmbk-metric-engine:statsLoaded', { detail: { state: state, data: state.data } }));
	}

	function renderFilters() {
		var bar = document.getElementById('kmbkmt-active-filters');
		if (!bar) return;
		var keys = Object.keys(state.filters).filter(function (k) { return !!state.filters[k]; });
		if (!keys.length) {
			bar.hidden = true;
			bar.innerHTML = '';
			return;
		}
		bar.hidden = false;
		var html = '<span class="kmbkmt-filter-label">Active filters:</span>';
		keys.forEach(function (k) {
			html += '<span class="kmbkmt-filter-chip">' +
				'<strong>' + esc(k) + ':</strong> ' + esc(state.filters[k]) +
				' <button type="button" data-clear-filter="' + esc(k) + '" aria-label="Remove filter">&times;</button>' +
				'</span>';
		});
		html += '<button type="button" class="button-link kmbkmt-clear-all" id="kmbkmt-clear-all-filters">Clear all</button>';
		bar.innerHTML = html;
	}

	function renderKpis() {
		var s = state.data.summary || {};
		var d = state.data.deltas || {};

		setKpi('visitors', fmtNum(s.visitors), d.visitors, false);
		setKpi('pageviews', fmtNum(s.pageviews), d.pageviews, false);
		setKpi('views_per_session', (Number(s.views_per_session || 0)).toFixed(2), d.views_per_session, false);
		setKpi('bounce_rate', (Number(s.bounce_rate || 0)).toFixed(1) + '%', d.bounce_rate, true);
		setKpi('avg_engagement', fmtTime(s.avg_engagement), d.avg_engagement, false);
		setKpi('avg_scroll', Math.round(Number(s.avg_scroll || 0)) + '%', d.avg_scroll, false);
	}

	function setKpi(key, formatted, delta, invertGood) {
		var valEl = app.querySelector('[data-kpi="' + key + '"]');
		var deltaEl = app.querySelector('[data-delta="' + key + '"]');
		if (valEl) valEl.textContent = formatted;
		if (deltaEl) {
			var num = Number(delta || 0);
			var cls = 'kmbkmt-delta';
			if (num > 0) cls += invertGood ? ' is-bad' : ' is-good';
			else if (num < 0) cls += invertGood ? ' is-good' : ' is-bad';
			else cls += ' is-flat';
			deltaEl.className = cls;
			deltaEl.textContent = (num > 0 ? '↑ ' : (num < 0 ? '↓ ' : '• ')) + Math.abs(num).toFixed(1) + '%';
		}
	}

	function renderChart() {
		var wrap = document.getElementById('kmbkmt-main-chart');
		if (!wrap || !state.data) return;

		var series = state.data.timeseries || [];
		var prevSeries = state.data.prev_series || [];
		if (!series.length) {
			wrap.innerHTML = '<div class="kmbkmt-loading">No data recorded in this date range yet. Visit your site while logged out to record a pageview.</div>';
			return;
		}

		var metric = state.metric;
		var values = series.map(function (pt) { return Number(pt[metric] || 0); });
		var prevVals = prevSeries.map(function (pt) { return Number(pt[metric] || 0); });

		var maxVal = Math.max(1, Math.max.apply(null, values));
		if (state.compare && prevVals.length) {
			maxVal = Math.max(maxVal, Math.max.apply(null, prevVals));
		}
		// Nice ceiling
		var niceMax = maxVal <= 5 ? Math.ceil(maxVal) : Math.ceil(maxVal * 1.15);

		var W = 920;
		var H = 260;
		var padL = 52;
		var padR = 18;
		var padT = 18;
		var padB = 34;
		var plotW = W - padL - padR;
		var plotH = H - padT - padB;
		var count = series.length;

		function xFor(i) {
			if (count <= 1) return padL + plotW / 2;
			return padL + (i / (count - 1)) * plotW;
		}
		function yFor(v) {
			return padT + plotH - (v / niceMax) * plotH;
		}

		var gridSvg = '';
		var ticks = 4;
		for (var t = 0; t <= ticks; t++) {
			var tv = (niceMax / ticks) * t;
			var ty = yFor(tv);
			gridSvg += '<line x1="' + padL + '" y1="' + ty.toFixed(1) + '" x2="' + (W - padR) + '" y2="' + ty.toFixed(1) + '" stroke="#e2e8f0" stroke-dasharray="3,3" />';
			gridSvg += '<text x="' + (padL - 8) + '" y="' + (ty + 4).toFixed(1) + '" text-anchor="end" font-size="11" fill="#64748b">' + Math.round(tv).toLocaleString() + '</text>';
		}

		var linePts = values.map(function (v, i) { return xFor(i).toFixed(1) + ',' + yFor(v).toFixed(1); });
		var areaPath = 'M ' + xFor(0).toFixed(1) + ',' + (padT + plotH) + ' L ' + linePts.join(' L ') + ' L ' + xFor(count - 1).toFixed(1) + ',' + (padT + plotH) + ' Z';
		var linePath = 'M ' + linePts.join(' L ');

		var prevPathSvg = '';
		if (state.compare && prevVals.length) {
			var pPts = prevVals.slice(0, count).map(function (v, i) { return xFor(i).toFixed(1) + ',' + yFor(v).toFixed(1); });
			if (pPts.length > 1) {
				prevPathSvg = '<path d="M ' + pPts.join(' L ') + '" fill="none" stroke="#94a3b8" stroke-width="1.75" stroke-dasharray="5,4" />';
			}
		}

		// X axis labels (max ~7 evenly spaced)
		var xLabelsSvg = '';
		var labelStep = Math.max(1, Math.ceil(count / 7));
		for (var i = 0; i < count; i += labelStep) {
			var lbl = formatBucketShort(series[i].bucket);
			xLabelsSvg += '<text x="' + xFor(i).toFixed(1) + '" y="' + (H - 10) + '" text-anchor="middle" font-size="11" fill="#64748b">' + esc(lbl) + '</text>';
		}

		// Invisible hover hit-targets
		var hoverRects = '';
		var sliceW = count > 1 ? plotW / (count - 1) : plotW;
		for (var j = 0; j < count; j++) {
			var cx = xFor(j);
			var cy = yFor(values[j]);
			hoverRects += '<circle class="kmbkmt-pt" data-idx="' + j + '" cx="' + cx.toFixed(1) + '" cy="' + cy.toFixed(1) + '" r="3.5" fill="#4f46e5" opacity="' + (count <= 31 ? '0.85' : '0') + '" />';
			hoverRects += '<rect class="kmbkmt-hit" data-idx="' + j + '" x="' + Math.max(padL, cx - sliceW / 2).toFixed(1) + '" y="' + padT + '" width="' + sliceW.toFixed(1) + '" height="' + plotH + '" fill="transparent" />';
		}

		wrap.innerHTML =
			'<div class="kmbkmt-svg-wrap">' +
			'<svg viewBox="0 0 ' + W + ' ' + H + '" class="kmbkmt-svg-chart" role="img" aria-label="Traffic trend chart">' +
			'<defs><linearGradient id="mcftAreaGrad" x1="0" y1="0" x2="0" y2="1">' +
			'<stop offset="0%" stop-color="#4f46e5" stop-opacity="0.22" />' +
			'<stop offset="100%" stop-color="#4f46e5" stop-opacity="0.01" />' +
			'</linearGradient></defs>' +
			gridSvg +
			'<path d="' + areaPath + '" fill="url(#mcftAreaGrad)" />' +
			prevPathSvg +
			'<path d="' + linePath + '" fill="none" stroke="#4f46e5" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" />' +
			'<line id="kmbkmt-crosshair" x1="0" y1="' + padT + '" x2="0" y2="' + (padT + plotH) + '" stroke="#4f46e5" stroke-opacity="0.35" stroke-width="1" style="display:none" />' +
			hoverRects +
			xLabelsSvg +
			'</svg>' +
			'<div id="kmbkmt-tooltip" class="kmbkmt-tooltip" hidden></div>' +
			'</div>';

		var tooltip = document.getElementById('kmbkmt-tooltip');
		var crosshair = document.getElementById('kmbkmt-crosshair');

		wrap.querySelectorAll('.kmbkmt-hit').forEach(function (rect) {
			rect.addEventListener('mouseenter', function () {
				var idx = parseInt(rect.getAttribute('data-idx'), 10);
				var pt = series[idx];
				var prevPt = prevSeries[idx];
				var cx = xFor(idx);
				if (crosshair) {
					crosshair.setAttribute('x1', cx.toFixed(1));
					crosshair.setAttribute('x2', cx.toFixed(1));
					crosshair.style.display = 'block';
				}
				if (tooltip && pt) {
					var curVal = metric === 'avg_engagement' ? fmtTime(pt[metric]) : fmtNum(pt[metric]);
					var html = '<div class="kmbkmt-tt-date">' + esc(pt.bucket) + '</div>' +
						'<div class="kmbkmt-tt-row"><span class="kmbkmt-tt-dot" style="background:#4f46e5"></span> Current: <strong>' + esc(curVal) + '</strong></div>';
					if (state.compare && prevPt) {
						var pVal = metric === 'avg_engagement' ? fmtTime(prevPt[metric]) : fmtNum(prevPt[metric]);
						html += '<div class="kmbkmt-tt-row"><span class="kmbkmt-tt-dot" style="background:#94a3b8"></span> Previous (' + esc(prevPt.bucket) + '): <strong>' + esc(pVal) + '</strong></div>';
					}
					tooltip.innerHTML = html;
					tooltip.hidden = false;
					var leftPct = (cx / W) * 100;
					tooltip.style.left = Math.min(76, Math.max(4, leftPct - 8)) + '%';
				}
			});
		});

		wrap.addEventListener('mouseleave', function () {
			if (tooltip) tooltip.hidden = true;
			if (crosshair) crosshair.style.display = 'none';
		});
	}

	function formatBucketShort(bucket) {
		if (!bucket) return '';
		if (bucket.length > 10) return bucket.slice(11, 16); // HH:00
		return bucket.slice(5); // MM-DD
	}

	function renderBarList(items, opts) {
		opts = opts || {};
		if (!items || !items.length) {
			return '<p class="kmbkmt-empty">' + esc(opts.empty || 'No data recorded for this period.') + '</p>';
		}
		var valKey = opts.valKey || 'visitors';
		var max = Math.max(1, Math.max.apply(null, items.map(function (i) { return Number(i[valKey] || 0); })));
		var html = '<div class="kmbkmt-bar-list">';
		items.forEach(function (item) {
			var label = item[opts.labelKey || 'label'] || item.url_path || item.event_label || '(none)';
			var val = Number(item[valKey] || 0);
			var sub = opts.subFn ? opts.subFn(item) : '';
			var pct = Math.max(2, Math.round((val / max) * 100));
			var filterKey = opts.filterKey || '';
			var filterVal = item[opts.filterValKey || 'key'] || item.url_path || '';
			var clickable = filterKey && filterVal;

			html += '<div class="kmbkmt-bar-item' + (clickable ? ' is-clickable' : '') + '"' +
				(clickable ? ' data-filter-key="' + esc(filterKey) + '" data-filter-val="' + esc(filterVal) + '"' : '') + '>' +
				'<div class="kmbkmt-bar-fill" style="width:' + pct + '%"></div>' +
				'<div class="kmbkmt-bar-content">' +
				'<span class="kmbkmt-bar-name" title="' + esc(label) + '">' + esc(label) + '</span>' +
				'<span class="kmbkmt-bar-meta">' +
				(sub ? '<span class="kmbkmt-bar-sub">' + esc(sub) + '</span>' : '') +
				'<strong>' + esc(fmtNum(val)) + '</strong>' +
				'</span></div></div>';
		});
		html += '</div>';
		return html;
	}

	function renderDonut(items, emptyText) {
		if (!items || !items.length) {
			return '<p class="kmbkmt-empty">' + esc(emptyText || 'No data yet.') + '</p>';
		}
		var total = items.reduce(function (acc, i) { return acc + Number(i.visitors || 0); }, 0);
		if (total <= 0) return '<p class="kmbkmt-empty">' + esc(emptyText || 'No data yet.') + '</p>';

		var R = 52;
		var C = 2 * Math.PI * R;
		var offset = 0;
		var segs = '';
		var legend = '<div class="kmbkmt-donut-legend">';

		items.slice(0, 6).forEach(function (item, idx) {
			var val = Number(item.visitors || 0);
			var share = val / total;
			var len = share * C;
			var color = COLORS[idx % COLORS.length];
			segs += '<circle cx="70" cy="70" r="' + R + '" fill="none" stroke="' + color + '" stroke-width="18" ' +
				'stroke-dasharray="' + len.toFixed(2) + ' ' + (C - len).toFixed(2) + '" ' +
				'stroke-dashoffset="' + (-offset).toFixed(2) + '" transform="rotate(-90 70 70)" />';
			offset += len;

			legend += '<div class="kmbkmt-legend-row">' +
				'<span class="kmbkmt-tt-dot" style="background:' + color + '"></span>' +
				'<span class="kmbkmt-legend-name">' + esc(item.label) + '</span>' +
				'<strong>' + Math.round(share * 100) + '%</strong>' +
				'</div>';
		});
		legend += '</div>';

		return '<div class="kmbkmt-donut-wrap">' +
			'<svg viewBox="0 0 140 140" class="kmbkmt-donut-svg">' +
			'<circle cx="70" cy="70" r="' + R + '" fill="none" stroke="#f1f5f9" stroke-width="18" />' +
			segs +
			'<text x="70" y="68" text-anchor="middle" font-size="16" font-weight="700" fill="#0f172a">' + esc(fmtNum(total)) + '</text>' +
			'<text x="70" y="83" text-anchor="middle" font-size="10" fill="#64748b">visitors</text>' +
			'</svg>' + legend + '</div>';
	}

	function card(title, subtitle, bodyHtml) {
		return '<div class="kmbkmt-card">' +
			'<div class="kmbkmt-card-head"><div><h3>' + esc(title) + '</h3>' +
			(subtitle ? '<span class="kmbkmt-muted">' + esc(subtitle) + '</span>' : '') +
			'</div></div>' + bodyHtml + '</div>';
	}

	function renderTabPanels() {
		var container = document.getElementById('kmbkmt-tab-panels');
		if (!container || !state.data) return;
		var d = state.data;

		if (state.tab === 'content') {
			var pagesTable = renderPagesDetailTable(d.pages || []);
			var authorsTable = renderBarList(d.authors || [], {
				labelKey: 'author_name',
				valKey: 'pageviews',
				subFn: function (a) { return a.visitors + ' visitors · ' + a.posts_viewed + ' posts'; },
				empty: 'No singular post author views recorded yet.'
			});
			var entriesList = renderBarList(d.entries || [], {
				labelKey: 'url_path',
				valKey: 'entries',
				filterKey: 'page',
				filterValKey: 'url_path',
				subFn: function (e) { return e.visitors + ' visitors'; },
				empty: 'No landing pages recorded yet.'
			});
			var notFoundList = renderBarList(d.not_found || [], {
				labelKey: 'url_path',
				valKey: 'hits',
				subFn: function (n) { return n.last_referrer ? 'ref: ' + n.last_referrer : 'direct'; },
				empty: 'No 404 Not Found hits — great!'
			});

			container.innerHTML =
				card('Page Performance Breakdown', 'Click any path to filter the entire dashboard', pagesTable) +
				'<div class="kmbkmt-grid-2">' +
				card('Top Entry (Landing) Pages', 'First page visited in each session', entriesList) +
				card('Top Authors', 'Ranked by singular post views', authorsTable) +
				'</div>' +
				'<div class="kmbkmt-grid-2">' +
				card('Content by Post Type', 'Distribution across posts, pages & CPTs', renderBarList(d.post_types || [], { valKey: 'pageviews', empty: 'No post types recorded yet.' })) +
				card('404 Error Pages', 'Broken links visitors hit', notFoundList) +
				'</div>';
			return;
		}

		if (state.tab === 'acquisition') {
			var u = d.utm || {};
			container.innerHTML =
				'<div class="kmbkmt-grid-2">' +
				card('Acquisition Channels', 'Click a channel below to drill down', renderDonut(d.channels || [], 'No channel data yet.')) +
				card('Top Referring Domains', 'Click any referrer to filter', renderBarList(d.referrers || [], { filterKey: 'referrer', filterValKey: 'key', subFn: function (r) { return r.channel + ' · ' + r.pageviews + ' views'; } })) +
				'</div>' +
				'<div class="kmbkmt-grid-3">' +
				card('UTM Campaigns', 'utm_campaign parameter', renderBarList(u.campaign || [], { filterKey: 'utm_campaign', filterValKey: 'key', empty: 'No utm_campaign traffic yet.' })) +
				card('UTM Sources', 'utm_source parameter', renderBarList(u.source || [], { empty: 'No utm_source traffic yet.' })) +
				card('UTM Mediums', 'utm_medium parameter', renderBarList(u.medium || [], { empty: 'No utm_medium traffic yet.' })) +
				'</div>' +
				'<div class="kmbkmt-grid-2">' +
				card('UTM Terms', 'utm_term parameter', renderBarList(u.term || [], { empty: 'No utm_term traffic yet.' })) +
				card('UTM Content', 'utm_content parameter', renderBarList(u.content || [], { empty: 'No utm_content traffic yet.' })) +
				'</div>';
			return;
		}

		if (state.tab === 'events') {
			var ev = d.events || {};
			container.innerHTML =
				'<div class="kmbkmt-grid-2">' +
				card('Outbound Link Clicks', 'External destinations clicked by visitors', renderBarList(ev.outbound || [], { labelKey: 'event_label', valKey: 'total_count', subFn: function (e) { return e.unique_visitors + ' visitors'; }, empty: 'No outbound clicks recorded yet.' })) +
				card('File Downloads', 'Tracked downloads (.pdf, .zip, .csv, etc.)', renderBarList(ev.downloads || [], { labelKey: 'event_label', valKey: 'total_count', subFn: function (e) { return e.unique_visitors + ' visitors'; }, empty: 'No file downloads recorded yet.' })) +
				'</div>' +
				'<div class="kmbkmt-grid-2">' +
				card('Internal Site Searches', 'What visitors searched for on your site', renderBarList(ev.searches || [], { labelKey: 'event_label', valKey: 'total_count', subFn: function (e) { return e.unique_visitors + ' visitors'; }, empty: 'No internal searches recorded yet.' })) +
				card('Custom JS Events', 'Triggered via window.kmbkMetricEngine.track()', renderBarList(ev.custom || [], { labelKey: 'event_name', valKey: 'total_count', subFn: function (e) { return (e.event_label || '') + (e.total_value > 0 ? ' · $' + e.total_value : ''); }, empty: 'No custom events recorded yet. Call window.kmbkMetricEngine.track("event_name") in JS.' })) +
				'</div>';
			return;
		}

		// Default: Overview tab.
		container.innerHTML =
			'<div class="kmbkmt-grid-2">' +
			card('Top Pages', 'Click any page to drill down', renderBarList((d.pages || []).slice(0, 12), {
				labelKey: 'url_path',
				valKey: 'pageviews',
				filterKey: 'page',
				filterValKey: 'url_path',
				subFn: function (p) { return p.visitors + ' vis · ' + fmtTime(p.avg_engagement) + ' · ' + Math.round(p.avg_scroll || 0) + '% scroll'; }
			})) +
			card('Top Sources & Referrers', 'Click a referrer to filter', renderBarList((d.referrers || []).slice(0, 12), {
				filterKey: 'referrer',
				filterValKey: 'key',
				subFn: function (r) { return r.channel + ' · ' + r.pageviews + ' views'; }
			})) +
			'</div>' +
			'<div class="kmbkmt-grid-3">' +
			card('Channels', 'Acquisition mix', renderDonut(d.channels || [], 'No channel data yet.')) +
			card('Devices', 'Desktop vs Mobile vs Tablet', renderDonut(d.devices || [], 'No device data yet.')) +
			card('Browsers', 'Top browsers', renderBarList(d.browsers || [], { subFn: function (b) { return b.pageviews + ' views'; } })) +
			'</div>' +
			'<div class="kmbkmt-grid-3">' +
			card('Operating Systems', 'Visitor platforms', renderBarList(d.os || [], { subFn: function (o) { return o.pageviews + ' views'; } })) +
			card('Screen Widths', 'Viewport distribution', renderBarList(d.screens || [], { empty: 'No viewport buckets yet.' })) +
			card('Countries (Edge Headers)', 'Populated automatically behind Cloudflare / GeoIP', renderBarList(d.countries || [], { empty: 'No country headers detected (Cloudflare / GeoIP optional).' })) +
			'</div>';
	}

	function renderPagesDetailTable(pages) {
		if (!pages.length) return '<p class="kmbkmt-empty">No pages recorded in this period.</p>';
		var rows = pages.map(function (p) {
			return '<tr class="kmbkmt-row-click" data-filter-key="page" data-filter-val="' + esc(p.url_path) + '">' +
				'<td><code>' + esc(p.url_path) + '</code>' + (p.page_title ? '<div class="kmbkmt-muted">' + esc(p.page_title) + '</div>' : '') + '</td>' +
				'<td class="kmbkmt-num"><strong>' + esc(fmtNum(p.pageviews)) + '</strong></td>' +
				'<td class="kmbkmt-num">' + esc(fmtNum(p.visitors)) + '</td>' +
				'<td class="kmbkmt-num">' + esc(fmtNum(p.entries)) + '</td>' +
				'<td class="kmbkmt-num">' + esc(fmtTime(p.avg_engagement)) + '</td>' +
				'<td class="kmbkmt-num">' + Math.round(Number(p.avg_scroll || 0)) + '%</td>' +
				'</tr>';
		}).join('');
		return '<table class="widefat striped kmbkmt-table"><thead><tr>' +
			'<th>Page</th><th class="kmbkmt-num">Pageviews</th><th class="kmbkmt-num">Visitors</th>' +
			'<th class="kmbkmt-num">Entries</th><th class="kmbkmt-num">Avg. Time</th><th class="kmbkmt-num">Avg. Scroll</th>' +
			'</tr></thead><tbody>' + rows + '</tbody></table>';
	}

	// Event Listeners
	app.querySelectorAll('.kmbkmt-range-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			app.querySelectorAll('.kmbkmt-range-btn').forEach(function (b) { b.classList.remove('is-active'); });
			btn.classList.add('is-active');
			state.range = btn.getAttribute('data-range') || '30d';
			fetchStats();
		});
	});

	var applyDatesBtn = document.getElementById('kmbkmt-apply-dates');
	if (applyDatesBtn) {
		applyDatesBtn.addEventListener('click', function () {
			var s = document.getElementById('kmbkmt-start-date').value;
			var e = document.getElementById('kmbkmt-end-date').value;
			if (!s || !e) return;
			app.querySelectorAll('.kmbkmt-range-btn').forEach(function (b) { b.classList.remove('is-active'); });
			state.range = 'custom';
			state.start = s;
			state.end = e;
			fetchStats();
		});
	}

	var compareToggle = document.getElementById('kmbkmt-compare-prev');
	if (compareToggle) {
		compareToggle.addEventListener('change', function () {
			state.compare = !!compareToggle.checked;
			renderChart();
		});
	}

	app.querySelectorAll('[data-chart-metric]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			app.querySelectorAll('[data-chart-metric]').forEach(function (b) { b.classList.remove('is-active'); });
			btn.classList.add('is-active');
			state.metric = btn.getAttribute('data-chart-metric') || 'visitors';
			renderChart();
		});
	});

	app.addEventListener('click', function (e) {
		var clearBtn = e.target.closest ? e.target.closest('[data-clear-filter]') : null;
		if (clearBtn) {
			delete state.filters[clearBtn.getAttribute('data-clear-filter')];
			fetchStats();
			return;
		}
		if (e.target && e.target.id === 'kmbkmt-clear-all-filters') {
			state.filters = {};
			fetchStats();
			return;
		}
		var filterTarget = e.target.closest ? e.target.closest('[data-filter-key]') : null;
		if (filterTarget) {
			var fk = filterTarget.getAttribute('data-filter-key');
			var fv = filterTarget.getAttribute('data-filter-val');
			if (fk && fv) {
				state.filters[fk] = fv;
				fetchStats();
			}
		}
	});

	fetchStats();
})();
