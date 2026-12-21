/**
 * KMBK Metric Engine Cookieless Analytics Tracker (zero dependencies).
 * Measures pageviews, active visible engagement time, max scroll depth,
 * UTM campaigns, outbound clicks, mailto/tel clicks, file downloads,
 * form submissions, declarative data-kmbk-track elements, SPA navigation, 404s, and searches.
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
	var lastPath = window.location.pathname || '/';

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
				cache: 'no-store',
				keepalive: true,
				credentials: 'omit'
			}).catch(function () {});
		}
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

	function sendPageview(isSpa) {
		var pvPayload = {
			type: 'pageview',
			path: window.location.pathname || '/',
			title: (document.title || '').slice(0, 250),
			referrer: isSpa ? '' : (document.referrer || ''),
			post_id: isSpa ? 0 : (cfg.postId || 0),
			post_type: isSpa ? '' : (cfg.postType || ''),
			is_404: isSpa ? false : !!cfg.is404,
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
				cache: 'no-store',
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
	}

	// 1. Send initial pageview.
	sendPageview(false);

	// 2. Internal WordPress search query event.
	if (cfg.searchQuery) {
		var searchPayload = {
			type: 'event',
			event_name: 'site_search',
			event_category: 'search',
			path: window.location.pathname || '/',
			event_label: cfg.searchQuery
		};
		if (typeof cfg.searchResults === 'number') {
			searchPayload.result_count = cfg.searchResults;
		}
		sendBeaconJson(searchPayload);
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

	// 4. Optional SPA / AJAX History API navigation tracking.
	if (cfg.trackSpa && window.history && window.history.pushState) {
		var origPush = window.history.pushState;
		var onRouteChange = function () {
			var nextPath = window.location.pathname || '/';
			if (nextPath === lastPath) return;
			accumulateVisibleTime();
			flushEngagement();
			lastPath = nextPath;
			hitId = 0;
			activeMs = 0;
			maxScroll = 0;
			pingSent = false;
			visibleSince = document.visibilityState === 'visible' ? Date.now() : 0;
			sendPageview(true);
		};
		window.history.pushState = function () {
			origPush.apply(window.history, arguments);
			setTimeout(onRouteChange, 50);
		};
		window.addEventListener('popstate', function () {
			setTimeout(onRouteChange, 50);
		});
	}

	// 5. Outbound links, mailto/tel clicks, file downloads & declarative data-kmbk-track elements.
	var downloadRegex = /\.(pdf|zip|gz|tar|rar|7z|csv|xls|xlsx|doc|docx|ppt|pptx|mp3|mp4|mov|webm|dmg|exe|apk)$/i;

	document.addEventListener('click', function (e) {
		var trackedEl = e.target && e.target.closest ? e.target.closest('[data-kmbk-track]') : null;
		if (trackedEl) {
			var evName = trackedEl.getAttribute('data-kmbk-track') || '';
			if (evName) {
				sendBeaconJson({
					type: 'event',
					event_name: evName.slice(0, 80),
					event_category: (trackedEl.getAttribute('data-kmbk-category') || 'custom').slice(0, 40),
					path: window.location.pathname || '/',
					event_label: (trackedEl.getAttribute('data-kmbk-label') || trackedEl.textContent || evName).trim().slice(0, 200),
					event_value: parseFloat(trackedEl.getAttribute('data-kmbk-value') || '0') || 0
				});
			}
		}

		if (!cfg.trackOutbound && !cfg.trackDownloads && !cfg.trackContacts) return;

		var link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
		if (!link) return;

		var href = (link.getAttribute('href') || '').trim();
		if (!href || href.indexOf('#') === 0 || href.indexOf('javascript:') === 0) return;

		// Mailto & Tel contact click tracking.
		if (cfg.trackContacts) {
			if (/^mailto:/i.test(href)) {
				var emailAddr = href.replace(/^mailto:/i, '').split('?')[0].trim();
				sendBeaconJson({
					type: 'event',
					event_name: 'email_click',
					event_category: 'contact',
					path: window.location.pathname || '/',
					target_url: href.slice(0, 300),
					event_label: (emailAddr || 'mailto').slice(0, 200)
				});
				return;
			}
			if (/^tel:/i.test(href)) {
				var phoneNum = href.replace(/^tel:/i, '').trim();
				sendBeaconJson({
					type: 'event',
					event_name: 'phone_click',
					event_category: 'contact',
					path: window.location.pathname || '/',
					target_url: href.slice(0, 200),
					event_label: (phoneNum || 'tel').slice(0, 200)
				});
				return;
			}
		}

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

	// 6. Zero-code automatic form submission tracking (native HTML, CF7, WPForms, Gravity, Fluent, Ninja, KMBK Page Engine).
	if (cfg.trackForms) {
		function resolveFormLabel(form) {
			if (!form) return 'Form';
			if (form.getAttribute('data-form-name')) return form.getAttribute('data-form-name');
			if (form.getAttribute('aria-label')) return form.getAttribute('aria-label');
			if (form.getAttribute('name')) return form.getAttribute('name');
			if (form.id) return '#' + form.id;
			var cls = String(form.className || '');
			if (cls.indexOf('wpcf7-form') !== -1) return 'Contact Form 7';
			if (cls.indexOf('wpforms-form') !== -1) return 'WPForms';
			if (cls.indexOf('fluentform') !== -1) return 'Fluent Forms';
			if (cls.indexOf('kmbkpe-form') !== -1) return 'KMBK Page Engine Form';
			if (cls.indexOf('gform_wrapper') !== -1 || cls.indexOf('gravity') !== -1) return 'Gravity Forms';
			return 'Form on ' + (window.location.pathname || '/');
		}

		document.addEventListener('submit', function (e) {
			var form = e.target;
			if (!form || form.tagName !== 'FORM') return;
			// Skip WP search forms (tracked separately via site_search) and admin/login forms.
			var role = (form.getAttribute('role') || '').toLowerCase();
			if (role === 'search' || (form.className && String(form.className).indexOf('search-form') !== -1)) return;

			var label = resolveFormLabel(form).slice(0, 200);
			sendBeaconJson({
				type: 'event',
				event_name: 'form_submit',
				event_category: 'form',
				path: window.location.pathname || '/',
				event_label: label
			});
		}, { capture: true, passive: true });

		// Contact Form 7 AJAX completion hook (extra accuracy).
		document.addEventListener('wpcf7mailsent', function (e) {
			var detail = e.detail || {};
			sendBeaconJson({
				type: 'event',
				event_name: 'form_submit',
				event_category: 'form',
				path: window.location.pathname || '/',
				event_label: 'CF7 #' + (detail.contactFormId || 'form')
			});
		});
	}

	// 7. Public developer API: window.kmbkMetricEngine.track('signup_click', { label: 'Hero CTA', value: 49 })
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
