<?php
/**
 * Idempotent WP Statistics database, settings, and GeoIP migration tool.
 * Read-only on WP Statistics tables – never modifies or deletes source data.
 *
 * @package QuietPulseAnalytics
 */

namespace QuietPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Importer {

	/**
	 * Check whether WP Statistics tables exist in the database.
	 *
	 * @return array<string,mixed>
	 */
	public static function detect_wp_statistics(): array {
		global $wpdb;
		$prefix    = $wpdb->prefix . 'statistics_';
		$t_vis     = $prefix . 'visitor';
		$t_rel     = $prefix . 'visitor_relationships';
		$t_pages   = $prefix . 'pages';
		$t_summary = $prefix . 'summary_totals';
		$t_hist    = $prefix . 'historical';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$has_vis = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_vis ) ) === $t_vis );
		if ( ! $has_vis ) {
			return array(
				'found'      => false,
				'visitors'   => 0,
				'views'      => 0,
				'pages'      => 0,
				'summaries'  => 0,
				'historical' => 0,
				'has_option' => false,
				'has_geoip'  => false,
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$cnt_vis = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_vis}" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$cnt_rel = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_rel ) ) === $t_rel ) ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_rel}" ) : 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$cnt_pg  = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_pages ) ) === $t_pages ) ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_pages}" ) : 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$cnt_sum = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_summary ) ) === $t_summary ) ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_summary}" ) : 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$cnt_hst = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_hist ) ) === $t_hist ) ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_hist}" ) : 0;

		$geo = GeoIP::status();

		return array(
			'found'      => true,
			'visitors'   => $cnt_vis,
			'views'      => $cnt_rel,
			'pages'      => $cnt_pg,
			'summaries'  => $cnt_sum,
			'historical' => $cnt_hst,
			'has_option' => is_array( get_option( 'wp_statistics', null ) ),
			'has_geoip'  => $geo['wp_stat_source_exists'],
		);
	}

	/**
	 * Run full idempotent import from WP Statistics into QuietPulse tables.
	 *
	 * @param bool $dry_run If true, report counts without writing.
	 * @return array<string,mixed>
	 */
	public static function run( bool $dry_run = false ): array {
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-classifier.php';
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-geoip.php';

		$detected = self::detect_wp_statistics();
		if ( ! $detected['found'] ) {
			return array(
				'ok'      => false,
				'message' => __( 'No WP Statistics tables found in this database.', 'quietpulse-analytics' ),
			);
		}

		if ( $dry_run ) {
			return array(
				'ok'       => true,
				'dry_run'  => true,
				'detected' => $detected,
				'message'  => 'Dry run complete. No data was modified.',
			);
		}

		Schema::install();
		Classifier::flush_cache();

		global $wpdb;
		$src_prefix = $wpdb->prefix . 'statistics_';
		$t_src_vis  = $src_prefix . 'visitor';
		$t_src_rel  = $src_prefix . 'visitor_relationships';
		$t_src_pg   = $src_prefix . 'pages';
		$t_src_sum  = $src_prefix . 'summary_totals';

		$t_vis   = Schema::table( 'visitors' );
		$t_views = Schema::table( 'views' );
		$t_daily = Schema::table( 'daily_stats' );

		// 1. Migrate key settings from wp_statistics option.
		$settings_migrated = self::migrate_settings();

		// 2. Copy GeoLite2-City.mmdb if present.
		$geoip_copied = GeoIP::copy_from_wp_statistics();

		// 3. Load pages lookup table into memory (tiny: ~415 rows).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$page_rows = $wpdb->get_results( "SELECT page_id, uri, type, id FROM {$t_src_pg}", ARRAY_A );
		$pages_map = array();
		foreach ( (array) $page_rows as $pr ) {
			$pages_map[ (int) $pr['page_id'] ] = $pr;
		}

		// 4. Load visitor relationships grouped by visitor_id ordered chronologically.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rel_rows = $wpdb->get_results( "SELECT ID, visitor_id, page_id, date FROM {$t_src_rel} ORDER BY visitor_id ASC, date ASC, ID ASC", ARRAY_A );
		$rel_map  = array();
		foreach ( (array) $rel_rows as $rr ) {
			$rel_map[ (int) $rr['visitor_id'] ][] = $rr;
		}

		// 5. Migrate visitors + reconstructed dwell time views.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$src_visitors = $wpdb->get_results( "SELECT * FROM {$t_src_vis} ORDER BY ID ASC", ARRAY_A );

		$imported_visitors = 0;
		$skipped_visitors  = 0;
		$imported_views    = 0;
		$real_visitors     = 0;
		$filtered_visitors = 0;
		$granular_dates    = array();

		foreach ( (array) $src_visitors as $sv ) {
			$legacy_id = (int) $sv['ID'];
			$vdate     = (string) $sv['last_counter'];
			$granular_dates[ $vdate ] = true;

			// Idempotency check by legacy_id.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t_vis} WHERE legacy_id = %d", $legacy_id ) );
			if ( $exists ) {
				$skipped_visitors++;
				continue;
			}

			// Clean visitor hash (strip "#hash#" prefix).
			$raw_ip = (string) ( $sv['ip'] ?? '' );
			$hash   = str_starts_with( $raw_ip, '#hash#' ) ? substr( $raw_ip, 6 ) : hash( 'sha256', $raw_ip . '|' . $vdate );
			$hash   = substr( $hash, 0, 48 );

			// Check unique (visit_date, visitor_hash).
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$hash_dup = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t_vis} WHERE visit_date = %s AND visitor_hash = %s", $vdate, $hash ) );
			if ( $hash_dup ) {
				$hash = substr( $hash, 0, 39 ) . '-l' . $legacy_id;
				$hash = substr( $hash, 0, 48 );
			}

			$journey = $rel_map[ $legacy_id ] ?? array();
			$views_to_insert = array();
			$total_dwell     = 0;
			$entry_path      = '/';
			$exit_path       = '/';
			$first_qs        = '';

			if ( ! empty( $journey ) ) {
				$count_j = count( $journey );
				for ( $idx = 0; $idx < $count_j; $idx++ ) {
					$j_item = $journey[ $idx ];
					$pg     = $pages_map[ (int) $j_item['page_id'] ] ?? null;
					$uri    = $pg ? (string) $pg['uri'] : '/';

					$parts = wp_parse_url( $uri );
					$path  = isset( $parts['path'] ) && '' !== $parts['path'] ? $parts['path'] : '/';
					$path  = substr( $path, 0, 191 );
					$qs    = isset( $parts['query'] ) ? substr( (string) $parts['query'], 0, 191 ) : '';

					if ( 0 === $idx ) {
						$entry_path = $path;
						$first_qs   = $qs;
					}
					if ( $idx === $count_j - 1 ) {
						$exit_path = $path;
					}
					if ( '' === $first_qs && '' !== $qs ) {
						$first_qs = $qs;
					}

					// Reconstruct per-page dwell from timestamp delta to next view (capped at 1800s).
					$dwell = 0;
					if ( $idx < $count_j - 1 ) {
						$t1   = strtotime( (string) $j_item['date'] );
						$t2   = strtotime( (string) $journey[ $idx + 1 ]['date'] );
						$diff = ( $t1 && $t2 && $t2 >= $t1 ) ? ( $t2 - $t1 ) : 0;
						if ( $diff > 0 && $diff <= 1800 ) {
							$dwell = $diff;
						} elseif ( $diff > 1800 ) {
							$dwell = 0; // Separate session gap.
						}
					}
					$total_dwell += $dwell;

					$obj_type = $pg ? str_replace( 'post_type_', '', (string) $pg['type'] ) : 'other';
					$obj_id   = $pg ? (int) $pg['id'] : 0;

					$views_to_insert[] = array(
						'object_id'     => $obj_id,
						'object_type'   => substr( $obj_type, 0, 40 ),
						'path'          => $path,
						'query_string'  => $qs,
						'dwell_seconds' => $dwell,
						'viewed_at'     => (string) $j_item['date'],
					);
				}
			} else {
				// Fallback to first_page/last_page if no relationship rows exist.
				$fp = isset( $sv['first_page'] ) ? ( $pages_map[ (int) $sv['first_page'] ] ?? null ) : null;
				$lp = isset( $sv['last_page'] ) ? ( $pages_map[ (int) $sv['last_page'] ] ?? null ) : null;
				if ( $fp ) {
					$parts      = wp_parse_url( (string) $fp['uri'] );
					$entry_path = substr( $parts['path'] ?? '/', 0, 191 );
					$first_qs   = substr( (string) ( $parts['query'] ?? '' ), 0, 191 );
				}
				if ( $lp ) {
					$parts     = wp_parse_url( (string) $lp['uri'] );
					$exit_path = substr( $parts['path'] ?? '/', 0, 191 );
				}
			}

			// If total_dwell is still 0, fall back to first_view/last_view difference when sane.
			if ( 0 === $total_dwell && ! empty( $sv['first_view'] ) && ! empty( $sv['last_view'] ) ) {
				$t1   = strtotime( (string) $sv['first_view'] );
				$t2   = strtotime( (string) $sv['last_view'] );
				$diff = ( $t1 && $t2 && $t2 > $t1 ) ? ( $t2 - $t1 ) : 0;
				if ( $diff > 0 && $diff <= 1800 ) {
					$total_dwell = $diff;
				}
			}

			$hits    = max( (int) ( $sv['hits'] ?? 1 ), count( $views_to_insert ) );
			$is_real = Settings::is_real_visitor( $hits, $total_dwell, 0 ) ? 1 : 0;
			if ( 1 === $is_real ) {
				$real_visitors++;
			} else {
				$filtered_visitors++;
			}

			$class      = Classifier::classify( (string) ( $sv['referred'] ?? '' ), $first_qs, true );
			$device_raw = strtolower( (string) ( $sv['device'] ?? 'unknown' ) );
			$device     = match ( $device_raw ) {
				'smartphone', 'mobile', 'phablet' => 'mobile',
				'tablet'                          => 'tablet',
				'desktop'                         => 'desktop',
				default                           => 'unknown',
			};
			$os_raw = (string) ( $sv['platform'] ?? '' );
			if ( 'Mac' === $os_raw ) {
				$os_raw = 'macOS';
			} elseif ( 'GNU/Linux' === $os_raw ) {
				$os_raw = 'Linux';
			}

			$first_seen = ! empty( $sv['first_view'] ) ? (string) $sv['first_view'] : ( $vdate . ' 00:00:00' );
			$last_seen  = ! empty( $sv['last_view'] ) ? (string) $sv['last_view'] : $first_seen;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$ok = $wpdb->insert(
				$t_vis,
				array(
					'visit_date'         => $vdate,
					'visitor_hash'       => $hash,
					'is_real'            => $is_real,
					'hits'               => $hits,
					'total_dwell'        => $total_dwell,
					'max_scroll'         => 0,
					'source_category_id' => $class['source_category_id'],
					'source_channel'     => $class['source_channel'],
					'source_label'       => $class['source_label'],
					'referrer_domain'    => $class['referrer_domain'],
					'referrer_raw'       => $class['referrer_raw'],
					'link_tag_key'       => $class['link_tag_key'],
					'link_tag_val'       => $class['link_tag_val'],
					'utm_medium'         => $class['utm_medium'],
					'utm_campaign'       => $class['utm_campaign'],
					'country_code'       => substr( strtoupper( (string) ( $sv['location'] ?? '' ) ), 0, 2 ),
					'region'             => substr( (string) ( $sv['region'] ?? '' ), 0, 80 ),
					'city'               => substr( (string) ( $sv['city'] ?? '' ), 0, 80 ),
					'device_type'        => $device,
					'browser'            => substr( (string) ( $sv['agent'] ?? '' ), 0, 50 ),
					'os'                 => substr( $os_raw, 0, 50 ),
					'entry_path'         => $entry_path,
					'exit_path'          => $exit_path,
					'first_seen'         => $first_seen,
					'last_seen'          => $last_seen,
					'legacy_id'          => $legacy_id,
				),
				array( '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d' )
			);

			if ( ! $ok ) {
				continue;
			}
			$new_vis_id = (int) $wpdb->insert_id;
			$imported_visitors++;

			foreach ( $views_to_insert as $vi ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->insert(
					$t_views,
					array(
						'visitor_id'    => $new_vis_id,
						'visit_date'    => $vdate,
						'object_id'     => $vi['object_id'],
						'object_type'   => $vi['object_type'],
						'path'          => $vi['path'],
						'query_string'  => $vi['query_string'],
						'dwell_seconds' => $vi['dwell_seconds'],
						'scroll_pct'    => 0,
						'viewed_at'     => $vi['viewed_at'],
					),
					array( '%d', '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%s' )
				);
				$imported_views++;
			}
		}

		// 6. Preserve older daily summaries from summary_totals for dates without granular visitors.
		$legacy_days = 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_src_sum ) ) === $t_src_sum ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$sum_rows = $wpdb->get_results( "SELECT date, visitors, views FROM {$t_src_sum} ORDER BY date ASC", ARRAY_A );
			foreach ( (array) $sum_rows as $sr ) {
				$d = (string) $sr['date'];
				if ( isset( $granular_dates[ $d ] ) ) {
					continue;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$existing = $wpdb->get_var( $wpdb->prepare( "SELECT stat_date FROM {$t_daily} WHERE stat_date = %s", $d ) );
				if ( $existing ) {
					continue;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->insert(
					$t_daily,
					array(
						'stat_date'         => $d,
						'all_visitors'      => (int) $sr['visitors'],
						'real_visitors'     => 0,
						'all_views'         => (int) $sr['views'],
						'real_views'        => 0,
						'total_dwell'       => 0,
						'real_dwell'        => 0,
						'events_count'      => 0,
						'is_legacy_summary' => 1,
					),
					array( '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d' )
				);
				$legacy_days++;
			}
		}

		// 7. Rebuild daily stats from granular visitors.
		Classifier::rebuild_daily_stats_from_visitors();

		$report = array(
			'ok'                => true,
			'ran_at'            => current_time( 'mysql' ),
			'imported_visitors' => $imported_visitors,
			'skipped_visitors'  => $skipped_visitors,
			'imported_views'    => $imported_views,
			'real_visitors'     => $real_visitors,
			'filtered_visitors' => $filtered_visitors,
			'legacy_days'       => $legacy_days,
			'settings_migrated' => $settings_migrated,
			'geoip_copied'      => $geoip_copied,
			'categories_total'  => count( Classifier::get_categories() ),
			'message'           => sprintf(
				'Imported %d visitors (%d real, %d filtered), %d pageviews, %d older daily summary days.',
				$imported_visitors,
				$real_visitors,
				$filtered_visitors,
				$imported_views,
				$legacy_days
			),
		);
		update_option( 'quietpulse_import_log', $report, false );
		delete_transient( 'quietpulse_admin_bar_stats' );

		return $report;
	}

	/**
	 * Migrate important preferences from wp_statistics option.
	 */
	private static function migrate_settings(): bool {
		$wpstat = get_option( 'wp_statistics', null );
		if ( ! is_array( $wpstat ) ) {
			return false;
		}
		$updates = array();

		if ( ! empty( $wpstat['exclude_ip'] ) ) {
			$updates['exclude_ips'] = Settings::normalize_list( $wpstat['exclude_ip'] );
		}
		if ( ! empty( $wpstat['robotlist'] ) ) {
			$updates['bot_ua_list'] = Settings::normalize_list( $wpstat['robotlist'] );
		}
		if ( ! empty( $wpstat['query_params_allow_list'] ) ) {
			$updates['query_params_allow_list'] = Settings::normalize_list( $wpstat['query_params_allow_list'] );
		}
		if ( ! empty( $wpstat['schedule_dbmaint_days'] ) ) {
			$updates['retention_days'] = (int) $wpstat['schedule_dbmaint_days'];
		}
		if ( ! empty( $wpstat['email_list'] ) ) {
			$updates['weekly_digest_email'] = sanitize_email( (string) $wpstat['email_list'] );
		}
		if ( ! empty( $wpstat['ip_method'] ) ) {
			$allowed = array( 'REMOTE_ADDR', 'HTTP_X_CLIENT_IP', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR' );
			if ( in_array( $wpstat['ip_method'], $allowed, true ) ) {
				$updates['ip_header'] = $wpstat['ip_method'];
			}
		}
		if ( isset( $wpstat['anonymize_ips'] ) ) {
			$updates['anonymize_ip'] = ! empty( $wpstat['anonymize_ips'] );
		}
		if ( isset( $wpstat['do_not_track'] ) ) {
			$updates['respect_dnt'] = ! empty( $wpstat['do_not_track'] );
		}
		if ( isset( $wpstat['exclude_feeds'] ) ) {
			$updates['exclude_feeds'] = ! empty( $wpstat['exclude_feeds'] );
		}
		if ( isset( $wpstat['exclude_404s'] ) ) {
			$updates['exclude_404s'] = ! empty( $wpstat['exclude_404s'] );
		}
		if ( isset( $wpstat['robot_threshold'] ) && (int) $wpstat['robot_threshold'] >= 5 ) {
			$updates['bot_burst_threshold'] = (int) $wpstat['robot_threshold'];
		}
		if ( ! empty( $wpstat['read_capability'] ) ) {
			$updates['read_capability'] = sanitize_key( (string) $wpstat['read_capability'] );
		}
		if ( ! empty( $wpstat['manage_capability'] ) ) {
			$updates['manage_capability'] = sanitize_key( (string) $wpstat['manage_capability'] );
		}

		// Preserve user-selected exclusions & real visitor rules.
		$roles = array();
		if ( ! empty( $wpstat['exclude_administrator'] ) ) {
			$roles[] = 'administrator';
		}
		if ( ! empty( $wpstat['exclude_editor'] ) ) {
			$roles[] = 'editor';
		}
		if ( ! empty( $wpstat['exclude_author'] ) ) {
			$roles[] = 'author';
		}
		if ( ! empty( $wpstat['exclude_contributor'] ) ) {
			$roles[] = 'contributor';
		}
		if ( ! empty( $wpstat['exclude_subscriber'] ) ) {
			$roles[] = 'subscriber';
		}
		if ( ! empty( $roles ) ) {
			$updates['exclude_roles'] = $roles;
		}

		if ( ! empty( $updates ) ) {
			Settings::update( $updates );
			return true;
		}
		return false;
	}
}
