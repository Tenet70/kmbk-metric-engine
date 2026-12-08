<?php
/**
 * Cookieless Privacy Engine & Traffic Classifier for KMBK Metric Engine.
 *
 * Generates daily-rotating salted hashes without cookies or stored IP addresses.
 *
 * @package KMBKMetricEngine\Tracking
 */

declare(strict_types=1);

namespace KMBKMetricEngine\Tracking;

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
	 * Extract sanitized User-Agent header.
	 */
	public function get_user_agent(): string {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	}

	/**
	 * Read edge-provided country header (Cloudflare, CloudFront, GeoIP) with zero external lookups.
	 */
	public function detect_country_code(): string {
		$headers = array(
			'HTTP_CF_IPCOUNTRY',
			'HTTP_CLOUDFRONT_VIEWER_COUNTRY',
			'HTTP_X_COUNTRY_CODE',
			'HTTP_GEOIP_COUNTRY_CODE',
		);

		foreach ( $headers as $h ) {
			if ( empty( $_SERVER[ $h ] ) ) {
				continue;
			}
			$code = strtoupper( sanitize_key( wp_unslash( $_SERVER[ $h ] ) ) );
			if ( 2 === strlen( $code ) && ! in_array( $code, array( 'XX', 'T1' ), true ) ) {
				return $code;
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
	 * Detect known crawlers, scrapers, bots, and uptime monitors.
	 */
	public function is_bot( string $user_agent ): bool {
		if ( '' === trim( $user_agent ) ) {
			return true;
		}

		$pattern = '/bot|crawl|spider|slurp|mediapartners|bingpreview|facebookexternalhit|facebot|twitterbot|linkedinbot|whatsapp|telegrambot|discordbot|slackbot|applebot|duckduckbot|baiduspider|yandex|ahrefs|semrush|mj12bot|dotbot|petalbot|bytespider|gptbot|claudebot|anthropic|ccbot|headlesschrome|phantomjs|puppeteer|playwright|selenium|webdriver|curl\/|wget\/|python-requests|python-urllib|go-http-client|java\/|okhttp|axios\/|node-fetch|libwww-perl|uptimerobot|pingdom|statuscake|site24x7|gtmetrix|lighthouse|pagespeed|wordpress\//i';

		return 1 === preg_match( $pattern, $user_agent );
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
	 * Classify acquisition channel: paid, organic, social, email, referral, or direct.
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
			if ( preg_match( '/organic|seo|search/', $medium ) ) {
				return 'organic';
			}
		}

		$check = '' !== $ref ? $ref : $source;
		if ( '' === $check ) {
			return 'direct';
		}

		if ( preg_match( '/(^|\.)(google|bing|duckduckgo|yahoo|ecosia|baidu|yandex|search\.brave|kagi|perplexity|chatgpt)\./', $check ) || in_array( $check, array( 'google', 'bing', 'duckduckgo', 'yahoo', 'perplexity' ), true ) ) {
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
