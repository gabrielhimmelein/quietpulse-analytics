<?php
/**
 * Database schema installer and default category seeder.
 *
 * @package QuietPulseAnalytics
 */

namespace QuietPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Schema {

	/**
	 * Table name helper.
	 *
	 * @param string $short Short table name (categories|visitors|views|events|daily_stats).
	 * @return string
	 */
	public static function table( string $short ): string {
		global $wpdb;
		return $wpdb->prefix . 'quietpulse_' . $short;
	}

	/**
	 * Atomically rename legacy qp_* tables to quietpulse_* when upgrading.
	 */
	private static function maybe_migrate_table_prefix(): void {
		global $wpdb;
		$shorts = array( 'categories', 'visitors', 'views', 'events', 'daily_stats' );
		foreach ( $shorts as $short ) {
			$old_table = $wpdb->prefix . 'qp_' . $short;
			$new_table = self::table( $short );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$old_exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_table ) ) === $old_table );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$new_exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $new_table ) ) === $new_table );
			if ( $old_exists && ! $new_exists ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter
				$wpdb->query( "RENAME TABLE `{$old_table}` TO `{$new_table}`" );
			}
		}
	}

	/**
	 * Create or upgrade plugin tables via dbDelta and seed default categories.
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		self::maybe_migrate_table_prefix();

		$charset = $wpdb->get_charset_collate();

		$t_categories = self::table( 'categories' );
		$t_visitors   = self::table( 'visitors' );
		$t_views      = self::table( 'views' );
		$t_events     = self::table( 'events' );
		$t_daily      = self::table( 'daily_stats' );

		$sql_categories = "CREATE TABLE {$t_categories} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			slug varchar(64) NOT NULL,
			name varchar(80) NOT NULL,
			channel varchar(32) NOT NULL DEFAULT 'custom',
			color varchar(16) NOT NULL DEFAULT '#64748b',
			priority smallint(6) NOT NULL DEFAULT 100,
			is_auto tinyint(1) NOT NULL DEFAULT 0,
			rules_json text NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY priority (priority)
		) {$charset};";

		$sql_visitors = "CREATE TABLE {$t_visitors} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			visit_date date NOT NULL,
			visitor_hash varchar(48) NOT NULL,
			is_real tinyint(1) NOT NULL DEFAULT 0,
			hits int(10) unsigned NOT NULL DEFAULT 1,
			total_dwell int(10) unsigned NOT NULL DEFAULT 0,
			max_scroll tinyint(3) unsigned NOT NULL DEFAULT 0,
			source_category_id bigint(20) unsigned DEFAULT NULL,
			source_channel varchar(32) NOT NULL DEFAULT 'direct',
			source_label varchar(80) NOT NULL DEFAULT 'Direct',
			referrer_domain varchar(120) NOT NULL DEFAULT '',
			referrer_raw varchar(255) NOT NULL DEFAULT '',
			link_tag_key varchar(40) NOT NULL DEFAULT '',
			link_tag_val varchar(100) NOT NULL DEFAULT '',
			utm_medium varchar(80) NOT NULL DEFAULT '',
			utm_campaign varchar(100) NOT NULL DEFAULT '',
			country_code char(2) NOT NULL DEFAULT '',
			region varchar(80) NOT NULL DEFAULT '',
			city varchar(80) NOT NULL DEFAULT '',
			device_type varchar(20) NOT NULL DEFAULT 'unknown',
			browser varchar(50) NOT NULL DEFAULT '',
			os varchar(50) NOT NULL DEFAULT '',
			entry_path varchar(191) NOT NULL DEFAULT '',
			exit_path varchar(191) NOT NULL DEFAULT '',
			first_seen datetime NOT NULL,
			last_seen datetime NOT NULL,
			legacy_id bigint(20) unsigned DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY date_hash (visit_date,visitor_hash),
			UNIQUE KEY legacy_id (legacy_id),
			KEY date_real (visit_date,is_real),
			KEY cat_date (source_category_id,visit_date),
			KEY last_seen (last_seen)
		) {$charset};";

		$sql_views = "CREATE TABLE {$t_views} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			visitor_id bigint(20) unsigned NOT NULL,
			visit_date date NOT NULL,
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			object_type varchar(40) NOT NULL DEFAULT '',
			path varchar(191) NOT NULL DEFAULT '/',
			query_string varchar(191) NOT NULL DEFAULT '',
			dwell_seconds int(10) unsigned NOT NULL DEFAULT 0,
			scroll_pct tinyint(3) unsigned NOT NULL DEFAULT 0,
			viewed_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY visitor_time (visitor_id,viewed_at),
			KEY date_path (visit_date,path(100)),
			KEY obj_date (object_type,object_id,visit_date),
			KEY object_id (object_id)
		) {$charset};";

		$sql_events = "CREATE TABLE {$t_events} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			visitor_id bigint(20) unsigned NOT NULL,
			visit_date date NOT NULL,
			event_type varchar(32) NOT NULL,
			label varchar(120) NOT NULL DEFAULT '',
			target_url varchar(255) NOT NULL DEFAULT '',
			source_path varchar(191) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY visitor_time (visitor_id,created_at),
			KEY date_type (visit_date,event_type)
		) {$charset};";

		$sql_daily = "CREATE TABLE {$t_daily} (
			stat_date date NOT NULL,
			all_visitors int(10) unsigned NOT NULL DEFAULT 0,
			real_visitors int(10) unsigned NOT NULL DEFAULT 0,
			all_views int(10) unsigned NOT NULL DEFAULT 0,
			real_views int(10) unsigned NOT NULL DEFAULT 0,
			total_dwell bigint(20) unsigned NOT NULL DEFAULT 0,
			real_dwell bigint(20) unsigned NOT NULL DEFAULT 0,
			events_count int(10) unsigned NOT NULL DEFAULT 0,
			is_legacy_summary tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (stat_date)
		) {$charset};";

		dbDelta( $sql_categories );
		dbDelta( $sql_visitors );
		dbDelta( $sql_views );
		dbDelta( $sql_events );
		dbDelta( $sql_daily );

		self::seed_default_categories();
		update_option( QUIETPULSE_DB_VERSION_KEY, QUIETPULSE_DB_VERSION, true );
	}

	/**
	 * Built-in traffic source categories.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function default_categories(): array {
		return array(
			array(
				'slug'     => 'cv-resume',
				'name'     => 'CV / Resume',
				'channel'  => 'link_tag',
				'color'    => '#0f766e',
				'priority' => 10,
				'rules'    => array(
					'tags'      => array( 'cv', 'resume', 'lebenslauf', 'application' ),
					'referrers' => array(),
				),
			),
			array(
				'slug'     => 'linkedin',
				'name'     => 'LinkedIn',
				'channel'  => 'social',
				'color'    => '#0a66c2',
				'priority' => 20,
				'rules'    => array(
					'tags'      => array( 'linkedin', 'linkedin.com', 'li' ),
					'referrers' => array( 'linkedin.com', 'lnkd.in', 'com.linkedin.android' ),
				),
			),
			array(
				'slug'     => 'github',
				'name'     => 'GitHub',
				'channel'  => 'social',
				'color'    => '#24292f',
				'priority' => 25,
				'rules'    => array(
					'tags'      => array( 'github', 'github.com', 'gh' ),
					'referrers' => array( 'github.com', 'gist.github.com', 'github.io' ),
				),
			),
			array(
				'slug'     => 'reddit',
				'name'     => 'Reddit',
				'channel'  => 'social',
				'color'    => '#ff4500',
				'priority' => 30,
				'rules'    => array(
					'tags'      => array( 'reddit', 'reddit.com' ),
					'referrers' => array( 'reddit.com', 'redd.it', 'com.reddit.frontpage' ),
				),
			),
			array(
				'slug'     => 'x-twitter',
				'name'     => 'X / Twitter',
				'channel'  => 'social',
				'color'    => '#111827',
				'priority' => 35,
				'rules'    => array(
					'tags'      => array( 'twitter', 'x', 'x.com' ),
					'referrers' => array( 'x.com', 'twitter.com', 't.co', 'com.twitter.android' ),
				),
			),
			array(
				'slug'     => 'youtube',
				'name'     => 'YouTube',
				'channel'  => 'social',
				'color'    => '#dc2626',
				'priority' => 40,
				'rules'    => array(
					'tags'      => array( 'youtube', 'yt' ),
					'referrers' => array( 'youtube.com', 'youtu.be', 'com.google.android.youtube' ),
				),
			),
			array(
				'slug'     => 'search-engines',
				'name'     => 'Search Engines',
				'channel'  => 'search',
				'color'    => '#2563eb',
				'priority' => 50,
				'rules'    => array(
					'tags'      => array( 'google', 'bing', 'duckduckgo', 'ddg', 'ecosia', 'brave', 'yahoo', 'yandex', 'qwant', 'startpage', 'kagi', 'search' ),
					'referrers' => array( 'google.', 'bing.com', 'duckduckgo.com', 'ecosia.org', 'search.brave.com', 'yahoo.', 'yandex.', 'qwant.com', 'startpage.com', 'kagi.com', 'baidu.com', 'search.aol.com', 'ask.com', 'naver.com', 'seznam.cz', 'com.google.android.googlequicksearchbox' ),
				),
			),
			array(
				'slug'     => 'ai-assistants',
				'name'     => 'AI Assistants',
				'channel'  => 'ai',
				'color'    => '#7c3aed',
				'priority' => 75,
				'rules'    => array(
					'tags'      => array( 'chatgpt', 'openai', 'perplexity', 'claude', 'gemini' ),
					'referrers' => array( 'chatgpt.com', 'chat.openai.com', 'perplexity.ai', 'claude.ai', 'gemini.google.com', 'copilot.microsoft.com' ),
				),
			),
			array(
				'slug'     => 'referral',
				'name'     => 'Referral',
				'channel'  => 'referral',
				'color'    => '#6366f1',
				'priority' => 900,
				'rules'    => array(
					'tags'      => array(),
					'referrers' => array(),
				),
			),
			array(
				'slug'     => 'direct',
				'name'     => 'Direct',
				'channel'  => 'direct',
				'color'    => '#94a3b8',
				'priority' => 999,
				'rules'    => array(
					'tags'      => array(),
					'referrers' => array(),
				),
			),
		);
	}

	/**
	 * Insert default categories if missing (idempotent).
	 */
	public static function seed_default_categories(): void {
		global $wpdb;
		$table = self::table( 'categories' );
		$now   = current_time( 'mysql' );

		foreach ( self::default_categories() as $cat ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s", $cat['slug'] ) );
			if ( ! $exists ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->insert(
					$table,
					array(
						'slug'       => $cat['slug'],
						'name'       => $cat['name'],
						'channel'    => $cat['channel'],
						'color'      => $cat['color'],
						'priority'   => (int) $cat['priority'],
						'is_auto'    => 0,
						'rules_json' => wp_json_encode( $cat['rules'] ),
						'created_at' => $now,
					),
					array( '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
				);
			}
		}
	}
}
