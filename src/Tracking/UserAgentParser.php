<?php
/**
 * Lightweight pure-PHP User-Agent parser for Device Type, Browser, and OS.
 *
 * @package KMBKMetricEngine\Tracking
 */

declare(strict_types=1);

namespace KMBKMetricEngine\Tracking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class UserAgentParser {

	/**
	 * Parse User-Agent string into device_type, browser, and os.
	 *
	 * @return array{device_type: string, browser: string, os: string}
	 */
	public static function parse( string $ua ): array {
		return array(
			'device_type' => self::detect_device( $ua ),
			'browser'     => self::detect_browser( $ua ),
			'os'          => self::detect_os( $ua ),
		);
	}

	private static function detect_device( string $ua ): string {
		if ( preg_match( '/iPad|Tablet|PlayBook|Silk|Kindle|Nexus 7|Nexus 10|SM-T/i', $ua ) ) {
			return 'tablet';
		}
		if ( preg_match( '/Mobile|iPhone|iPod|Android.*Mobile|Windows Phone|BlackBerry|Opera Mini|IEMobile/i', $ua ) ) {
			return 'mobile';
		}
		return 'desktop';
	}

	private static function detect_browser( string $ua ): string {
		if ( preg_match( '/EdgA?\/|Edge\//i', $ua ) ) {
			return 'Edge';
		}
		if ( preg_match( '/OPR\/|Opera/i', $ua ) ) {
			return 'Opera';
		}
		if ( preg_match( '/SamsungBrowser\//i', $ua ) ) {
			return 'Samsung Internet';
		}
		if ( preg_match( '/Brave/i', $ua ) ) {
			return 'Brave';
		}
		if ( preg_match( '/Vivaldi\//i', $ua ) ) {
			return 'Vivaldi';
		}
		if ( preg_match( '/Firefox\/|FxiOS\//i', $ua ) ) {
			return 'Firefox';
		}
		if ( preg_match( '/Chrome\/|CriOS\//i', $ua ) ) {
			return 'Chrome';
		}
		if ( preg_match( '/Safari\//i', $ua ) && ! preg_match( '/Chrome\/|Chromium\//i', $ua ) ) {
			return 'Safari';
		}
		return 'Other';
	}

	private static function detect_os( string $ua ): string {
		if ( preg_match( '/iPhone|iPad|iPod/i', $ua ) ) {
			return 'iOS';
		}
		if ( preg_match( '/Android/i', $ua ) ) {
			return 'Android';
		}
		if ( preg_match( '/CrOS/i', $ua ) ) {
			return 'ChromeOS';
		}
		if ( preg_match( '/Windows NT/i', $ua ) ) {
			return 'Windows';
		}
		if ( preg_match( '/Macintosh|Mac OS X/i', $ua ) ) {
			return 'macOS';
		}
		if ( preg_match( '/Linux|X11/i', $ua ) ) {
			return 'Linux';
		}
		return 'Other';
	}
}
