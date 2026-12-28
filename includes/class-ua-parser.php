<?php
/**
 * Compact User-Agent parser and bot detector (zero dependencies).
 *
 * @package QuietPulseAnalytics
 */

namespace QuietPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UA_Parser {

	/**
	 * Built-in bot substrings (lowercased).
	 *
	 * @var array<int,string>
	 */
	private const BOT_SIGNATURES = array(
		'bot',
		'spider',
		'crawler',
		'slurp',
		'bingpreview',
		'mediapartners-google',
		'facebookexternalhit',
		'facebot',
		'linkedinbot',
		'twitterbot',
		'whatsapp',
		'telegrambot',
		'discordbot',
		'slackbot',
		'pingdom',
		'uptimerobot',
		'gtmetrix',
		'lighthouse',
		'pagespeed',
		'headlesschrome',
		'phantomjs',
		'selenium',
		'playwright',
		'puppeteer',
		'python-requests',
		'python-urllib',
		'aiohttp',
		'httpx',
		'go-http-client',
		'java/',
		'okhttp',
		'curl/',
		'wget/',
		'axios/',
		'node-fetch',
		'scrapy',
		'semrush',
		'ahrefs',
		'mj12bot',
		'dotbot',
		'bytespider',
		'petalbot',
		'applebot',
		'yandex',
		'baiduspider',
		'duckduckbot',
		'gptbot',
		'claudebot',
		'perplexitybot',
		'ccbot',
		'amazonbot',
		'dataforseo',
	);

	/**
	 * Detect whether a User-Agent represents a known bot or crawler.
	 *
	 * @param string            $ua          Raw User-Agent header.
	 * @param array<int,string> $custom_list Additional patterns from settings.
	 * @return bool
	 */
	public static function is_bot( string $ua, array $custom_list = array() ): bool {
		$ua_clean = trim( $ua );
		if ( '' === $ua_clean || strlen( $ua_clean ) < 12 ) {
			return true;
		}
		$lower = strtolower( $ua_clean );

		foreach ( self::BOT_SIGNATURES as $sig ) {
			if ( str_contains( $lower, $sig ) ) {
				return true;
			}
		}
		foreach ( $custom_list as $custom ) {
			$c = strtolower( trim( $custom ) );
			if ( '' !== $c && str_contains( $lower, $c ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Parse User-Agent into lightweight browser, OS, and device_type strings.
	 *
	 * @param string $ua Raw User-Agent header.
	 * @return array{browser:string,os:string,device_type:string}
	 */
	public static function parse( string $ua ): array {
		$lower = strtolower( $ua );

		// Device type.
		$device = 'desktop';
		if ( preg_match( '/ipad|tablet|playbook|silk|(android(?!.*mobile))/i', $ua ) ) {
			$device = 'tablet';
		} elseif ( preg_match( '/mobile|iphone|ipod|android.*mobile|blackberry|iemobile|opera mini|windows phone/i', $ua ) ) {
			$device = 'mobile';
		}

		// OS.
		$os = 'Other';
		if ( str_contains( $lower, 'windows' ) ) {
			$os = 'Windows';
		} elseif ( str_contains( $lower, 'iphone' ) || str_contains( $lower, 'ipad' ) || str_contains( $lower, 'ipod' ) ) {
			$os = 'iOS';
		} elseif ( str_contains( $lower, 'android' ) ) {
			$os = 'Android';
		} elseif ( str_contains( $lower, 'mac os x' ) || str_contains( $lower, 'macintosh' ) ) {
			$os = 'macOS';
		} elseif ( str_contains( $lower, 'cros' ) ) {
			$os = 'ChromeOS';
		} elseif ( str_contains( $lower, 'linux' ) ) {
			$os = 'Linux';
		}

		// Browser (check specific tokens before Chrome/Safari).
		$browser = 'Other';
		if ( str_contains( $lower, 'edg/' ) || str_contains( $lower, 'edga/' ) || str_contains( $lower, 'edgios/' ) ) {
			$browser = 'Edge';
		} elseif ( str_contains( $lower, 'opr/' ) || str_contains( $lower, 'opera' ) ) {
			$browser = 'Opera';
		} elseif ( str_contains( $lower, 'brave' ) ) {
			$browser = 'Brave';
		} elseif ( str_contains( $lower, 'vivaldi' ) ) {
			$browser = 'Vivaldi';
		} elseif ( str_contains( $lower, 'samsungbrowser' ) ) {
			$browser = 'Samsung Internet';
		} elseif ( str_contains( $lower, 'firefox/' ) || str_contains( $lower, 'fxios/' ) ) {
			$browser = 'Firefox';
		} elseif ( str_contains( $lower, 'crios/' ) || ( str_contains( $lower, 'chrome/' ) && 'mobile' === $device ) ) {
			$browser = 'Chrome Mobile';
		} elseif ( str_contains( $lower, 'chrome/' ) ) {
			$browser = 'Chrome';
		} elseif ( str_contains( $lower, 'safari/' ) ) {
			$browser = ( 'desktop' === $device ) ? 'Safari' : 'Mobile Safari';
		}

		return array(
			'browser'     => $browser,
			'os'          => $os,
			'device_type' => $device,
		);
	}
}
