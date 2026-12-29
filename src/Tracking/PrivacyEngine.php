<?php
/**
 * Cookieless Privacy Engine, Bot Classifier & Traffic Channel Classifier.
 *
 * Generates daily-rotating salted hashes without cookies or stored IP addresses.
 *
 * @package KMBKMetricEngine\Tracking
 */

declare(strict_types=1);

namespace KMBKMetricEngine\Tracking;

use KMBKMetricEngine\Geo\GeoIpManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PrivacyEngine {

	/**
	 * Return today's cryptographic salt, automatically rotating at UTC midnight.
	 */
	public function get_daily_salt(): string {
		$today = gmdate( 'Y-m-d' );
		$data  = get_option( 'kmbk_metric_engine_daily_salt', array() );

		if ( is_array( $data ) && ( $data['date'] ?? '' ) === $today && ! empty( $data['salt'] ) ) {
			return (string) $data['salt'];
		}

		$salt = wp_generate_password( 64, true, true );
		update_option(
			'kmbk_metric_engine_daily_salt',
			array(
				'date' => $today,
				'salt' => $salt,
			),
			false
		);

		return $salt;
	}

	/**
	 * Rotate salt if date has changed (called by daily cron).
	 */
	public function rotate_salt_if_needed(): void {
		$this->get_daily_salt();
	}

	/**
	 * Compute anonymous, non-reversible daily visitor hash (16 hex chars).
	 */
	public function generate_visitor_hash( string $ip, string $user_agent ): string {
		$salt = $this->get_daily_salt();
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return substr( hash_hmac( 'sha256', $ip . '|' . $user_agent . '|' . $host, $salt ), 0, 16 );
	}

	/**
	 * Compute 30-minute cookieless session hash (16 hex chars).
	 */
	public function generate_session_hash( string $visitor_hash ): string {
		$salt   = $this->get_daily_salt();
		$window = (string) floor( time() / 1800 );
		return substr( hash_hmac( 'sha256', $visitor_hash . '|' . $window, $salt ), 0, 16 );
	}

	/**
	 * Compute a rotating cookieless cohort hash (rotates quarterly) for Day 1 / Day 7 / Day 30 retention.
	 * Never stores raw IP addresses or cookies.
	 */
	public function generate_cohort_hash( string $ip, string $user_agent ): string {
		$quarter = gmdate( 'Y' ) . '-Q' . (string) ceil( (int) gmdate( 'n' ) / 3 );
		$data    = get_option( 'kmbk_metric_engine_cohort_salt', array() );
		if ( ! is_array( $data ) || ( $data['quarter'] ?? '' ) !== $quarter || empty( $data['salt'] ) ) {
			$data = array(
				'quarter' => $quarter,
				'salt'    => wp_generate_password( 64, true, true ),
			);
			update_option( 'kmbk_metric_engine_cohort_salt', $data, false );
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return substr( hash_hmac( 'sha256', $ip . '|' . $user_agent . '|' . $host, (string) $data['salt'] ), 0, 16 );
	}

	/**
	 * Extract client IP strictly in-memory for hashing (never persisted to database).
	 */
	public function get_request_ip(): string {
		$candidates = array(
			'HTTP_CF_CONNECTING_IP',
			'HTTP_X_FORWARDED_FOR',
			'REMOTE_ADDR',
		);

		foreach ( $candidates as $header ) {
			if ( empty( $_SERVER[ $header ] ) ) {
				continue;
			}
			$raw = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
			if ( false !== strpos( $raw, ',' ) ) {
				$parts = explode( ',', $raw );
				$raw   = trim( $parts[0] );
			}
			if ( filter_var( $raw, FILTER_VALIDATE_IP ) ) {
				return $raw;
			}
		}

		return '';
	}

	/**
	 * Check whether an IP matches the configured Excluded IPs / CIDR rules.
	 */
	public function is_ip_excluded( string $ip ): bool {
		if ( '' === $ip ) {
			return false;
		}
		$settings = kmbk_metric_engine()->get_settings();
		$raw      = trim( (string) ( $settings['excluded_ips'] ?? '' ) );
		if ( '' === $raw ) {
			return false;
		}

		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		if ( ! is_array( $lines ) ) {
			return false;
		}

		foreach ( $lines as $rule ) {
			$rule = trim( $rule );
			if ( '' === $rule || 0 === strpos( $rule, '#' ) ) {
				continue;
			}
			if ( $rule === $ip ) {
				return true;
			}
			if ( false !== strpos( $rule, '/' ) && $this->ip_in_cidr( $ip, $rule ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Match an IPv4 address against a CIDR block (e.g. 192.168.1.0/24).
	 */
	private function ip_in_cidr( string $ip, string $cidr ): bool {
		$parts = explode( '/', $cidr, 2 );
		if ( 2 !== count( $parts ) ) {
			return false;
		}
		$subnet = trim( $parts[0] );
		$bits   = (int) $parts[1];
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) || ! filter_var( $subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return false;
		}
		if ( $bits < 0 || $bits > 32 ) {
			return false;
		}
		$ip_long     = ip2long( $ip );
		$subnet_long = ip2long( $subnet );
		if ( false === $ip_long || false === $subnet_long ) {
			return false;
		}
		$mask = 0 === $bits ? 0 : ( -1 << ( 32 - $bits ) );
		return ( $ip_long & $mask ) === ( $subnet_long & $mask );
	}

	/**
	 * Verify that incoming beacon requests originate from this site's host.
	 */
	public function is_same_site_origin(): bool {
		$site_host = strtolower( (string) preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		if ( '' === $site_host ) {
			return true;
		}

		$origin  = isset( $_SERVER['HTTP_ORIGIN'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) ) : '';
		$referer = isset( $_SERVER['HTTP_REFERER'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) ) : '';

		if ( '' !== $origin && 'null' !== strtolower( $origin ) ) {
			$o_host = strtolower( (string) preg_replace( '/^www\./', '', (string) wp_parse_url( $origin, PHP_URL_HOST ) ) );
			return $o_host === $site_host;
		}

		if ( '' !== $referer ) {
			$r_host = strtolower( (string) preg_replace( '/^www\./', '', (string) wp_parse_url( $referer, PHP_URL_HOST ) ) );
			return $r_host === $site_host;
		}

		// Allow same-origin requests where privacy proxies strip both headers unless strict mode is filtered on.
		return (bool) apply_filters( 'kmbk_metric_engine_allow_missing_origin', true );
	}

	/**
	 * Determine whether the current user can view the analytics dashboard & stats API.
	 */
	public function can_view_dashboard(): bool {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		if ( is_user_logged_in() ) {
			$settings     = kmbk_metric_engine()->get_settings();
			$viewer_roles = is_array( $settings['viewer_roles'] ?? null ) ? $settings['viewer_roles'] : array();
			$user         = wp_get_current_user();
			foreach ( $user->roles as $role ) {
				if ( in_array( $role, $viewer_roles, true ) ) {
					return true;
				}
			}
		}
		return (bool) apply_filters( 'kmbk_metric_engine_can_view_stats', false );
	}

	/**
	 * Extract sanitized User-Agent header.
	 */
	public function get_user_agent(): string {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	}

	/**
	 * Resolve 2-letter ISO country code:
	 * 1. Edge / Server headers (zero disk I/O).
	 * 2. Private / Reserved IP guard.
	 * 3. Local .mmdb database lookup (fail-safe, static Reader handle).
	 * 4. Optional `kmbk_metric_engine_country_code` filter fallback.
	 */
	public function detect_country_code( string $ip = '' ): string {
		$headers = array(
			'HTTP_CF_IPCOUNTRY',
			'HTTP_CLOUDFRONT_VIEWER_COUNTRY',
			'HTTP_X_COUNTRY_CODE',
			'HTTP_GEOIP_COUNTRY_CODE',
			'GEOIP_COUNTRY_CODE',
		);

		foreach ( $headers as $h ) {
			if ( empty( $_SERVER[ $h ] ) ) {
				continue;
			}
			$code = strtoupper( trim( sanitize_text_field( wp_unslash( $_SERVER[ $h ] ) ) ) );
			if ( 1 === preg_match( '/^[A-Z]{2}$/', $code ) && ! in_array( $code, array( 'XX', 'T1' ), true ) ) {
				return $code;
			}
		}

		// Private / Reserved IP guard before any disk lookup.
		if ( '' === $ip || false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return '';
		}

		$local_code = GeoIpManager::lookup_country( $ip );
		if ( '' !== $local_code ) {
			return $local_code;
		}

		$fallback = (string) apply_filters( 'kmbk_metric_engine_country_code', '', $ip );
		$fallback = strtoupper( trim( sanitize_text_field( $fallback ) ) );
		if ( 1 === preg_match( '/^[A-Z]{2}$/', $fallback ) && ! in_array( $fallback, array( 'XX', 'T1' ), true ) ) {
			return $fallback;
		}

		return '';
	}

	/**
	 * Return the name of the active edge/server country header if present on this request.
	 */
	public function detect_edge_country_header(): string {
		$headers = array(
			'HTTP_CF_IPCOUNTRY',
			'HTTP_CLOUDFRONT_VIEWER_COUNTRY',
			'HTTP_X_COUNTRY_CODE',
			'HTTP_GEOIP_COUNTRY_CODE',
			'GEOIP_COUNTRY_CODE',
		);

		foreach ( $headers as $h ) {
			if ( empty( $_SERVER[ $h ] ) ) {
				continue;
			}
			$code = strtoupper( trim( sanitize_text_field( wp_unslash( $_SERVER[ $h ] ) ) ) );
			if ( 1 === preg_match( '/^[A-Z]{2}$/', $code ) && ! in_array( $code, array( 'XX', 'T1' ), true ) ) {
				return $h;
			}
		}

		return '';
	}

	/**
	 * Check whether the visitor sent DNT: 1 or Sec-GPC: 1.
	 */
	public function has_opt_out_header(): bool {
		$dnt = isset( $_SERVER['HTTP_DNT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_DNT'] ) ) : '';
		$gpc = isset( $_SERVER['HTTP_SEC_GPC'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_GPC'] ) ) : '';
		return '1' === $dnt || '1' === $gpc;
	}

	/**
	 * Identify known AI crawlers, search bots, social previews, and uptime monitors.
	 *
	 * @return array{name: string, category: string}|null
	 */
	public function detect_bot_details( string $user_agent ): ?array {
		$ua = trim( $user_agent );
		if ( '' === $ua ) {
			return array( 'name' => 'Empty User-Agent', 'category' => 'crawler' );
		}

		$signatures = array(
			// AI Crawlers & Assistants.
			'GPTBot'              => array( 'GPTBot', 'ai' ),
			'OAI-SearchBot'       => array( 'OAI-SearchBot', 'ai' ),
			'ChatGPT-User'        => array( 'ChatGPT-User', 'ai' ),
			'ClaudeBot'           => array( 'ClaudeBot', 'ai' ),
			'Claude-Web'          => array( 'Claude-Web', 'ai' ),
			'anthropic-ai'        => array( 'Anthropic AI', 'ai' ),
			'PerplexityBot'       => array( 'PerplexityBot', 'ai' ),
			'Google-Extended'     => array( 'Google-Extended', 'ai' ),
			'Applebot-Extended'   => array( 'Applebot-Extended', 'ai' ),
			'Bytespider'          => array( 'Bytespider', 'ai' ),
			'CCBot'               => array( 'CommonCrawl (CCBot)', 'ai' ),
			'Meta-ExternalAgent'  => array( 'Meta AI', 'ai' ),
			'Amazonbot'           => array( 'Amazonbot', 'ai' ),
			// Search Engine Crawlers.
			'Googlebot'           => array( 'Googlebot', 'search' ),
			'bingbot'             => array( 'Bingbot', 'search' ),
			'DuckDuckBot'         => array( 'DuckDuckBot', 'search' ),
			'Applebot'            => array( 'Applebot', 'search' ),
			'YandexBot'           => array( 'YandexBot', 'search' ),
			'Baiduspider'         => array( 'Baiduspider', 'search' ),
			'Slurp'               => array( 'Yahoo Slurp', 'search' ),
			'AhrefsBot'           => array( 'AhrefsBot', 'seo' ),
			'SemrushBot'          => array( 'SemrushBot', 'seo' ),
			'MJ12bot'             => array( 'Majestic Bot', 'seo' ),
			'DotBot'              => array( 'DotBot', 'seo' ),
			// Social Link Previews.
			'facebookexternalhit' => array( 'Facebook Preview', 'social' ),
			'Twitterbot'          => array( 'X / Twitterbot', 'social' ),
			'LinkedInBot'         => array( 'LinkedInBot', 'social' ),
			'Discordbot'          => array( 'Discordbot', 'social' ),
			'Slackbot'            => array( 'Slackbot', 'social' ),
			'WhatsApp'            => array( 'WhatsApp Preview', 'social' ),
			'TelegramBot'         => array( 'TelegramBot', 'social' ),
			// Uptime & Performance Monitors.
			'UptimeRobot'         => array( 'UptimeRobot', 'monitor' ),
			'Pingdom'             => array( 'Pingdom', 'monitor' ),
			'Lighthouse'          => array( 'Google Lighthouse', 'monitor' ),
			'PageSpeed'           => array( 'PageSpeed Insights', 'monitor' ),
			'GTmetrix'            => array( 'GTmetrix', 'monitor' ),
		);

		foreach ( $signatures as $needle => $info ) {
			if ( false !== stripos( $ua, $needle ) ) {
				return array(
					'name'     => $info[0],
					'category' => $info[1],
				);
			}
		}

		$generic = '/bot|crawl|spider|slurp|mediapartners|bingpreview|facebot|petalbot|headlesschrome|phantomjs|puppeteer|playwright|selenium|webdriver|curl\/|wget\/|python-requests|python-urllib|go-http-client|java\/|okhttp|axios\/|node-fetch|libwww-perl|statuscake|site24x7|wordpress\//i';
		if ( 1 === preg_match( $generic, $ua ) ) {
			return array( 'name' => 'Other Bot / Script', 'category' => 'crawler' );
		}

		return null;
	}

	/**
	 * Detect known crawlers, scrapers, bots, and uptime monitors.
	 */
	public function is_bot( string $user_agent ): bool {
		return null !== $this->detect_bot_details( $user_agent );
	}

	/**
	 * Check whether the current WordPress frontend page should enqueue the tracker.
	 */
	public function should_track_current_request(): bool {
		$settings = kmbk_metric_engine()->get_settings();
		if ( empty( $settings['tracking_enabled'] ) ) {
			return false;
		}

		if ( is_admin() || is_preview() || is_feed() || is_trackback() ) {
			return false;
		}

		if ( ! empty( $settings['respect_dnt'] ) && $this->has_opt_out_header() ) {
			return false;
		}

		if ( $this->is_ip_excluded( $this->get_request_ip() ) ) {
			return false;
		}

		if ( is_user_logged_in() ) {
			$excluded_roles = is_array( $settings['excluded_roles'] ?? null ) ? $settings['excluded_roles'] : array();
			$user           = wp_get_current_user();
			foreach ( $user->roles as $role ) {
				if ( in_array( $role, $excluded_roles, true ) ) {
					return false;
				}
			}
		}

		$excluded_paths = trim( (string) ( $settings['excluded_paths'] ?? '' ) );
		if ( '' !== $excluded_paths ) {
			$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
			$path    = (string) wp_parse_url( $req_uri, PHP_URL_PATH );
			$lines   = preg_split( '/\r\n|\r|\n/', $excluded_paths );
			if ( is_array( $lines ) ) {
				foreach ( $lines as $rule ) {
					$rule = trim( $rule );
					if ( '' !== $rule && 0 === strpos( $path, $rule ) ) {
						return false;
					}
				}
			}
		}

		return (bool) apply_filters( 'kmbk_metric_engine_should_track', true );
	}

	/**
	 * Normalize a URL path cleanly (strips query strings and trailing junk, keeps leading slash).
	 */
	public function normalize_path( string $raw_path ): string {
		$path = (string) wp_parse_url( $raw_path, PHP_URL_PATH );
		$path = '/' . ltrim( trim( $path ), '/' );
		if ( strlen( $path ) > 1 ) {
			$path = rtrim( $path, '/' );
		}
		return substr( sanitize_text_field( $path ), 0, 500 );
	}

	/**
	 * Normalize referrer domain (returns empty string for self-referrals).
	 */
	public function extract_referrer_domain( string $referrer_url ): string {
		$referrer_url = trim( $referrer_url );
		if ( '' === $referrer_url ) {
			return '';
		}

		$ref_host  = strtolower( (string) wp_parse_url( $referrer_url, PHP_URL_HOST ) );
		$ref_host  = (string) preg_replace( '/^www\./', '', $ref_host );
		$site_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$site_host = (string) preg_replace( '/^www\./', '', $site_host );

		if ( '' === $ref_host || $ref_host === $site_host ) {
			return '';
		}

		return substr( sanitize_text_field( $ref_host ), 0, 191 );
	}

	/**
	 * Classify acquisition channel: ai, paid, organic, social, email, referral, or direct.
	 */
	public function classify_channel( string $referrer_domain, string $utm_medium = '', string $utm_source = '' ): string {
		$medium = strtolower( trim( $utm_medium ) );
		$source = strtolower( trim( $utm_source ) );
		$ref    = strtolower( trim( $referrer_domain ) );

		if ( '' !== $medium ) {
			if ( preg_match( '/cpc|ppc|paid|ad|display|banner|retargeting|sponsored/', $medium ) ) {
				return 'paid';
			}
			if ( preg_match( '/email|newsletter|e-mail|drip/', $medium ) ) {
				return 'email';
			}
			if ( preg_match( '/social|smm|twitter|facebook|linkedin|instagram|tiktok|youtube|reddit/', $medium ) ) {
				return 'social';
			}
			if ( preg_match( '/\bai\b|llm|chatgpt|perplexity/', $medium ) ) {
				return 'ai';
			}
			if ( preg_match( '/organic|seo|search/', $medium ) ) {
				return 'organic';
			}
		}

		$check = '' !== $ref ? $ref : $source;
		if ( '' === $check ) {
			return 'direct';
		}

		// Dedicated AI Referral / Assistant channel.
		if ( preg_match( '/(^|\.)(chatgpt\.com|chat\.openai\.com|openai\.com|perplexity\.ai|claude\.ai|gemini\.google\.com|copilot\.microsoft\.com|you\.com|phind\.com|poe\.com|meta\.ai)$/', $check )
			|| in_array( $check, array( 'chatgpt', 'perplexity', 'claude', 'gemini', 'copilot' ), true ) ) {
			return 'ai';
		}

		if ( preg_match( '/(^|\.)(google|bing|duckduckgo|yahoo|ecosia|baidu|yandex|search\.brave|kagi)\./', $check ) || in_array( $check, array( 'google', 'bing', 'duckduckgo', 'yahoo', 'ecosia' ), true ) ) {
			return 'organic';
		}

		if ( preg_match( '/(^|\.)(t\.co|twitter\.com|x\.com|facebook\.com|fb\.com|m\.facebook\.com|l\.facebook\.com|instagram\.com|linkedin\.com|lnkd\.in|reddit\.com|youtube\.com|youtu\.be|tiktok\.com|pinterest\.com|bsky\.app|mastodon|threads\.net|news\.ycombinator\.com)$/', $check ) ) {
			return 'social';
		}

		if ( preg_match( '/mail\.|gmail|outlook|yahoo\.com|substack|convertkit|mailchimp|beehiiv/', $check ) ) {
			return 'email';
		}

		return 'referral';
	}
}
