/**
 * KMBK Metric Engine Cookieless Analytics Tracker (< 3 KB, zero dependencies).
 * Measures pageviews, active visible engagement time, max scroll depth,
 * UTM campaigns, outbound clicks, file downloads, 404s, and site searches.
 */
(function () {
	'use strict';

	var cfg = window.kmbkMetricEngineConfig;
	if (!cfg || !cfg.endpoint) {
		return;
	}

	var hitId = 0;
	var activeMs = 0;
	var visibleSince = document.visibilityState === 'visible' ? Date.now() : 0;
	var maxScroll = 0;
	var pingSent = false;

	function getScreenBucket() {
		var w = window.innerWidth || screen.width || 0;
		if (w < 640) return 'mobile (<640)';
		if (w < 1024) return 'tablet (640-1023)';
		if (w < 1440) return 'laptop (1024-1439)';
		return 'desktop (1440+)';
	}

	function getQueryParam(name) {
		try {
			return new URLSearchParams(window.location.search).get(name) || '';
		} catch (e) {
			return '';
		}
	}

	function updateScroll() {
		var doc = document.documentElement;
		var body = document.body;
		var scrollTop = window.pageYOffset || doc.scrollTop || (body ? body.scrollTop : 0) || 0;
		var scrollHeight = Math.max(
			body ? body.scrollHeight : 0,
			doc ? doc.scrollHeight : 0
		);
		var viewHeight = window.innerHeight || doc.clientHeight || 0;
		var pct = scrollHeight <= viewHeight ? 100 : Math.round(((scrollTop + viewHeight) / scrollHeight) * 100);
		if (pct > 100) pct = 100;
		if (pct > maxScroll) maxScroll = pct;
	}

	function accumulateVisibleTime() {
		if (visibleSince > 0) {
			activeMs += Date.now() - visibleSince;
			visibleSince = 0;
		}
	}

	function sendBeaconJson(payload) {
		var json = JSON.stringify(payload);
		if (navigator.sendBeacon) {
			var blob = new Blob([json], { type: 'application/json' });
			if (navigator.sendBeacon(cfg.endpoint, blob)) {
				return;
			}
		}
		if (window.fetch) {
			fetch(cfg.endpoint, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: json,
				keepalive: true,
				credentials: 'omit'
			}).catch(function () {});
		}
	}

	// 1. Send initial pageview (using fetch so we get back hit_id for engagement/scroll ping).
	var pvPayload = {
		type: 'pageview',
		path: window.location.pathname || '/',
		title: (document.title || '').slice(0, 250),
		referrer: document.referrer || '',
		post_id: cfg.postId || 0,
		post_type: cfg.postType || '',
		is_404: !!cfg.is404,
		screen_bucket: getScreenBucket(),
		utm_source: getQueryParam('utm_source'),
		utm_medium: getQueryParam('utm_medium'),
		utm_campaign: getQueryParam('utm_campaign'),
		utm_term: getQueryParam('utm_term'),
		utm_content: getQueryParam('utm_content')
	};

	if (window.fetch) {
		fetch(cfg.endpoint, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify(pvPayload),
			keepalive: true,
			credentials: 'omit'
		})
			.then(function (r) { return r.ok ? r.json() : null; })
			.then(function (data) {
				if (data && data.hit_id) {
					hitId = parseInt(data.hit_id, 10) || 0;
				}
			})
			.catch(function () {});
	} else {
		sendBeaconJson(pvPayload);
	}

	// 2. Internal WordPress search query event.
	if (cfg.searchQuery) {
		sendBeaconJson({
			type: 'event',
			event_name: 'site_search',
			event_category: 'search',
			path: window.location.pathname || '/',
			event_label: cfg.searchQuery
		});
	}

	// 3. Active visible engagement time + max scroll depth.
	if (cfg.trackEngagement) {
		updateScroll();
		window.addEventListener('scroll', updateScroll, { passive: true });

		document.addEventListener('visibilitychange', function () {
			if (document.visibilityState === 'hidden') {
				accumulateVisibleTime();
				flushEngagement();
			} else {
				visibleSince = Date.now();
				pingSent = false;
			}
		});

		window.addEventListener('pagehide', function () {
			accumulateVisibleTime();
			flushEngagement();
		});
	}

	function flushEngagement() {
		if (!hitId || pingSent) {
			return;
		}
		var sec = Math.round(activeMs / 1000);
		if (sec < 1 && maxScroll < 5) {
			return;
		}
		pingSent = true;
		sendBeaconJson({
			type: 'ping',
			hit_id: hitId,
			engagement_sec: Math.min(3600, sec),
			scroll_depth: Math.min(100, maxScroll)
		});
	}

	// 4. Automatic outbound link & file download click tracking.
	var downloadRegex = /\.(pdf|zip|gz|tar|rar|7z|csv|xls|xlsx|doc|docx|ppt|pptx|mp3|mp4|mov|webm|dmg|exe|apk)$/i;

	if (cfg.trackOutbound || cfg.trackDownloads) {
		document.addEventListener('click', function (e) {
			var link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
			if (!link) return;

			var href = link.getAttribute('href') || '';
			if (!href || href.indexOf('#') === 0 || href.indexOf('javascript:') === 0) return;

			var url;
			try {
				url = new URL(href, window.location.href);
			} catch (err) {
				return;
			}

			var host = (url.hostname || '').toLowerCase().replace(/^www\./, '');
			var isDownload = cfg.trackDownloads && (link.hasAttribute('download') || downloadRegex.test(url.pathname || ''));
			var isOutbound = cfg.trackOutbound && host && host !== cfg.siteHost && (url.protocol === 'http:' || url.protocol === 'https:');

			if (isDownload) {
				var fileName = (url.pathname || '').split('/').pop() || url.href;
				sendBeaconJson({
					type: 'event',
					event_name: 'file_download',
					event_category: 'download',
					path: window.location.pathname || '/',
					target_url: url.href.slice(0, 500),
					event_label: fileName.slice(0, 200)
				});
			} else if (isOutbound) {
				sendBeaconJson({
					type: 'event',
					event_name: 'outbound_click',
					event_category: 'outbound',
					path: window.location.pathname || '/',
					target_url: url.href.slice(0, 500),
					event_label: (host + (url.pathname === '/' ? '' : url.pathname)).slice(0, 200)
				});
			}
		}, { capture: true, passive: true });
	}

	// 5. Public developer API: window.kmbkMetricEngine.track('signup_click', { label: 'Hero CTA', value: 49 })
	window.kmbkMetricEngine = {
		track: function (eventName, opts) {
			if (!eventName) return;
			opts = opts || {};
			sendBeaconJson({
				type: 'event',
				event_name: String(eventName).slice(0, 80),
				event_category: String(opts.category || 'custom').slice(0, 40),
				path: window.location.pathname || '/',
				target_url: String(opts.target_url || '').slice(0, 500),
				event_label: String(opts.label || eventName).slice(0, 250),
				event_value: parseFloat(opts.value || 0) || 0,
				meta: opts.meta || {}
			});
		}
	};
})();
