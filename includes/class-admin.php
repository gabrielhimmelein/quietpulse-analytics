<?php
/**
 * WP Admin UI, dashboard widget, post columns, category manager, settings, import & export.
 *
 * @package QuietPulseAnalytics
 */

namespace QuietPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin {

	/**
	 * Register admin hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
		add_action( 'wp_ajax_quietpulse_visitor_journey', array( __CLASS__, 'ajax_journey' ) );

		if ( Settings::get( 'dashboard_widget_enabled', true ) ) {
			add_action( 'wp_dashboard_setup', array( __CLASS__, 'register_dashboard_widget' ) );
		}

		if ( Settings::get( 'post_column_enabled', true ) ) {
			add_action( 'admin_init', array( __CLASS__, 'register_post_columns' ) );
		}

		// Settings link in Plugins table.
		add_filter( 'plugin_action_links_' . plugin_basename( QUIETPULSE_PLUGIN_FILE ), array( __CLASS__, 'plugin_links' ) );
	}

	/**
	 * Add quick links on Plugins screen.
	 *
	 * @param array<int,string> $links Existing links.
	 * @return array<int,string>
	 */
	public static function plugin_links( array $links ): array {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=quietpulse' ) ) . '">' . esc_html__( 'Dashboard', 'quietpulse-analytics' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=quietpulse-settings' ) ) . '">' . esc_html__( 'Settings', 'quietpulse-analytics' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Register top-level menu and subpages.
	 */
	public static function register_menu(): void {
		$read_cap   = (string) Settings::get( 'read_capability', 'manage_options' );
		$manage_cap = (string) Settings::get( 'manage_capability', 'manage_options' );

		add_menu_page(
			__( 'QuietPulse Analytics', 'quietpulse-analytics' ),
			__( 'QuietPulse', 'quietpulse-analytics' ),
			$read_cap,
			'quietpulse',
			array( __CLASS__, 'render_overview' ),
			'dashicons-chart-area',
			30
		);

		add_submenu_page( 'quietpulse', __( 'Overview', 'quietpulse-analytics' ), __( 'Overview', 'quietpulse-analytics' ), $read_cap, 'quietpulse', array( __CLASS__, 'render_overview' ) );
		add_submenu_page( 'quietpulse', __( 'Latest Visitors', 'quietpulse-analytics' ), __( 'Latest Visitors', 'quietpulse-analytics' ), $read_cap, 'quietpulse-visitors', array( __CLASS__, 'render_visitors' ) );
		add_submenu_page( 'quietpulse', __( 'Sources', 'quietpulse-analytics' ), __( 'Sources', 'quietpulse-analytics' ), $read_cap, 'quietpulse-sources', array( __CLASS__, 'render_sources' ) );
		add_submenu_page( 'quietpulse', __( 'Pages', 'quietpulse-analytics' ), __( 'Pages', 'quietpulse-analytics' ), $read_cap, 'quietpulse-pages', array( __CLASS__, 'render_pages' ) );
		add_submenu_page( 'quietpulse', __( 'Events & Conversions', 'quietpulse-analytics' ), __( 'Events', 'quietpulse-analytics' ), $read_cap, 'quietpulse-events', array( __CLASS__, 'render_events' ) );
		add_submenu_page( 'quietpulse', __( 'Settings', 'quietpulse-analytics' ), __( 'Settings', 'quietpulse-analytics' ), $manage_cap, 'quietpulse-settings', array( __CLASS__, 'render_settings' ) );
		add_submenu_page( 'quietpulse', __( 'Import & Tools', 'quietpulse-analytics' ), __( 'Import & Tools', 'quietpulse-analytics' ), $manage_cap, 'quietpulse-tools', array( __CLASS__, 'render_tools' ) );
	}

	/**
	 * Load admin CSS/JS exclusively on QuietPulse pages.
	 */
	public static function enqueue_assets( string $hook ): void {
		if ( ! str_contains( $hook, 'quietpulse' ) ) {
			return;
		}
		$css_ver = QUIETPULSE_VERSION . '.' . (int) @filemtime( QUIETPULSE_PLUGIN_DIR . 'assets/css/admin.css' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$js_ver  = QUIETPULSE_VERSION . '.' . (int) @filemtime( QUIETPULSE_PLUGIN_DIR . 'assets/js/admin.js' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		wp_enqueue_style( 'quietpulse-admin', QUIETPULSE_PLUGIN_URL . 'assets/css/admin.css', array(), $css_ver );
		wp_enqueue_script( 'quietpulse-admin', QUIETPULSE_PLUGIN_URL . 'assets/js/admin.js', array(), $js_ver, true );
		wp_localize_script(
			'quietpulse-admin',
			'quietpulseAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'quietpulse_admin_ajax' ),
			)
		);
	}

	/**
	 * Register WP Dashboard summary widget.
	 */
	public static function register_dashboard_widget(): void {
		$read_cap = (string) Settings::get( 'read_capability', 'manage_options' );
		if ( ! current_user_can( $read_cap ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'quietpulse_summary_widget',
			__( 'QuietPulse Analytics – Real vs. All', 'quietpulse-analytics' ),
			array( __CLASS__, 'render_dashboard_widget' )
		);
	}

	/**
	 * Render compact WP Dashboard widget.
	 */
	public static function render_dashboard_widget(): void {
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-analytics.php';
		$stats = Analytics::get_admin_bar_stats();
		$fmt   = static fn( array $r ): string => sprintf( '<strong>%d</strong> real <span style="color:#64748b">/ %d all</span>', (int) $r['rv'], (int) $r['av'] );
		echo '<div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-bottom:12px;">';
		foreach ( array(
			'Today'       => $stats['today'],
			'Yesterday'   => $stats['yesterday'],
			'Last 7 days' => $stats['last_7d'],
			'Last 30 days' => $stats['last_30d'],
		) as $lbl => $row ) {
			echo '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px;">';
			echo '<div style="font-size:11px;color:#64748b;text-transform:uppercase;letter-spacing:.04em;">' . esc_html( $lbl ) . '</div>';
			echo '<div style="font-size:16px;margin-top:2px;">' . wp_kses( $fmt( $row ), array( 'strong' => array(), 'span' => array( 'style' => array() ) ) ) . '</div>';
			echo '</div>';
		}
		echo '</div>';
		echo '<p style="margin:0;display:flex;justify-content:space-between;align-items:center;font-size:12px;color:#475569;">';
		echo '<span>Top source (30d): <strong>' . esc_html( (string) $stats['top_source'] ) . '</strong></span>';
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=quietpulse' ) ) . '">Open QuietPulse →</a>';
		echo '</p>';
	}

	/**
	 * Add Real Views / All Views column to all public post types (excluding attachments).
	 */
	public static function register_post_columns(): void {
		$read_cap = (string) Settings::get( 'read_capability', 'manage_options' );
		if ( ! current_user_can( $read_cap ) ) {
			return;
		}
		$post_types = array_diff( get_post_types( array( 'public' => true ), 'names' ), array( 'attachment' ) );
		foreach ( $post_types as $pt ) {
			add_filter( "manage_{$pt}_posts_columns", array( __CLASS__, 'add_views_column' ) );
			add_action( "manage_{$pt}_posts_custom_column", array( __CLASS__, 'render_views_column' ), 10, 2 );
		}
	}

	/**
	 * Insert column before date.
	 *
	 * @param array<string,string> $cols Columns.
	 * @return array<string,string>
	 */
	public static function add_views_column( array $cols ): array {
		$new = array();
		foreach ( $cols as $k => $v ) {
			if ( 'date' === $k ) {
				$new['quietpulse_views'] = __( 'Real / All Views', 'quietpulse-analytics' );
			}
			$new[ $k ] = $v;
		}
		if ( ! isset( $new['quietpulse_views'] ) ) {
			$new['quietpulse_views'] = __( 'Real / All Views', 'quietpulse-analytics' );
		}
		return $new;
	}

	/**
	 * Render Real / All views cell for a post, batch-loading only the current list screen's IDs.
	 */
	public static function render_views_column( string $column, int $post_id ): void {
		if ( 'quietpulse_views' !== $column ) {
			return;
		}
		static $cache = array();
		if ( ! array_key_exists( $post_id, $cache ) ) {
			$ids = array( $post_id );
			global $wp_query;
			if ( isset( $wp_query->posts ) && is_array( $wp_query->posts ) ) {
				$screen_ids = array_map( 'intval', wp_list_pluck( $wp_query->posts, 'ID' ) );
				$ids        = array_merge( $ids, $screen_ids );
			}
			$ids = array_values(
				array_unique(
					array_filter(
						$ids,
						static fn( int $id ): bool => $id > 0 && ! array_key_exists( $id, $cache )
					)
				)
			);
			foreach ( $ids as $id ) {
				$cache[ $id ] = array(
					'real' => 0,
					'all'  => 0,
				);
			}
			if ( ! empty( $ids ) ) {
				global $wpdb;
				require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';
				$t_vw         = Schema::table( 'views' );
				$t_vis        = Schema::table( 'visitors' );
				$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT vw.object_id, COUNT(*) AS all_v, SUM(CASE WHEN v.is_real = 1 THEN 1 ELSE 0 END) AS real_v
						 FROM {$t_vw} vw INNER JOIN {$t_vis} v ON v.id = vw.visitor_id
						 WHERE vw.object_id IN ({$placeholders})
						 GROUP BY vw.object_id",
						...$ids
					),
					ARRAY_A
				);
				foreach ( (array) $rows as $r ) {
					$cache[ (int) $r['object_id'] ] = array(
						'real' => (int) $r['real_v'],
						'all'  => (int) $r['all_v'],
					);
				}
			}
		}
		$d = $cache[ $post_id ] ?? array( 'real' => 0, 'all' => 0 );
		echo '<span style="font-variant-numeric:tabular-nums;"><strong style="color:#0f766e;">' . (int) $d['real'] . '</strong> <span style="color:#64748b">/ ' . (int) $d['all'] . '</span></span>';
	}

	/**
	 * Handle POST actions (settings save, category CRUD, import, recategorize, GeoIP, export).
	 */
	public static function handle_actions(): void {
		if ( ! isset( $_POST['quietpulse_action'] ) && ! isset( $_GET['quietpulse_export'] ) ) {
			return;
		}
		$manage_cap = (string) Settings::get( 'manage_capability', 'manage_options' );
		if ( ! current_user_can( $manage_cap ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'quietpulse-analytics' ) );
		}

		// Handle CSV/JSON export download.
		if ( isset( $_GET['quietpulse_export'] ) ) {
			check_admin_referer( 'quietpulse_export_nonce' );
			self::handle_export( sanitize_key( (string) wp_unslash( $_GET['quietpulse_export'] ) ) );
			return;
		}

		$action = sanitize_key( (string) wp_unslash( $_POST['quietpulse_action'] ) );
		check_admin_referer( 'quietpulse_action_' . $action );

		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-classifier.php';

		$redirect = wp_get_referer() ?: admin_url( 'admin.php?page=quietpulse' );

		switch ( $action ) {
			case 'save_settings':
				$input   = isset( $_POST['qp'] ) && is_array( $_POST['qp'] ) ? wp_unslash( $_POST['qp'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				$bools   = array(
					'anonymize_ip',
					'respect_dnt',
					'store_raw_ua',
					'delete_data_on_uninstall',
					'real_use_views',
					'real_use_dwell',
					'real_use_scroll',
					'real_count_events',
					'real_filter_bursts',
					'latest_default_real_only',
					'auto_create_link_tag_cats',
					'exclude_feeds',
					'exclude_404s',
					'skip_zero_dwell_storage',
					'track_outbound',
					'track_downloads',
					'track_cf7',
					'geoip_enabled',
					'admin_bar_enabled',
					'dashboard_widget_enabled',
					'post_column_enabled',
					'weekly_digest_enabled',
				);
				$payload = $input;
				foreach ( $bools as $bk ) {
					$payload[ $bk ] = ! empty( $input[ $bk ] );
				}
				// Recompute real flags if any Real Visitor rule parameter changed.
				$old_settings = Settings::all();
				$rule_keys    = array(
					'real_visitor_mode',
					'real_use_views',
					'real_min_views',
					'real_use_dwell',
					'real_min_dwell',
					'real_use_scroll',
					'real_min_scroll',
					'real_count_events',
					'real_filter_bursts',
					'bot_burst_threshold',
				);
				$saved        = Settings::update( $payload );
				$rule_changed = false;
				foreach ( $rule_keys as $rk ) {
					if ( ( $saved[ $rk ] ?? null ) !== ( $old_settings[ $rk ] ?? null ) ) {
						$rule_changed = true;
						break;
					}
				}
				if ( $rule_changed ) {
					Classifier::recategorize_all();
					global $wpdb;
					$t_vis_c = Schema::table( 'visitors' );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$all_cnt  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_vis_c}" );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$real_cnt = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_vis_c} WHERE is_real = 1" );
					$rate     = $all_cnt > 0 ? round( ( $real_cnt / $all_cnt ) * 100, 1 ) : 0.0;
					self::set_notice(
						'success',
						sprintf(
							/* translators: 1: real visitors, 2: total visitors, 3: real rate */
							__( 'Settings saved and visitor history recalculated: %1$d Real Visitors out of %2$d total (%3$.1f%%).', 'quietpulse-analytics' ),
							$real_cnt,
							$all_cnt,
							$rate
						)
					);
				} else {
					self::set_notice( 'success', __( 'Settings saved.', 'quietpulse-analytics' ) );
				}
				break;

			case 'save_category':
				$res = Classifier::save_category(
					array(
						'id'        => isset( $_POST['cat_id'] ) ? (int) $_POST['cat_id'] : 0,
						'name'      => sanitize_text_field( (string) wp_unslash( $_POST['cat_name'] ?? '' ) ),
						'channel'   => sanitize_key( (string) wp_unslash( $_POST['cat_channel'] ?? 'custom' ) ),
						'color'     => sanitize_text_field( (string) wp_unslash( $_POST['cat_color'] ?? '#0f766e' ) ),
						'priority'  => isset( $_POST['cat_priority'] ) ? (int) $_POST['cat_priority'] : 50,
						'tags'      => sanitize_textarea_field( (string) wp_unslash( $_POST['cat_tags'] ?? '' ) ),
						'referrers' => sanitize_textarea_field( (string) wp_unslash( $_POST['cat_referrers'] ?? '' ) ),
					)
				);
				if ( ! empty( $res['ok'] ) ) {
					Classifier::recategorize_all();
					self::set_notice( 'success', $res['message'] . ' ' . __( 'Historical visitors re-categorized.', 'quietpulse-analytics' ) );
				} else {
					self::set_notice( 'error', $res['message'] );
				}
				break;

			case 'delete_category':
				$cid = isset( $_POST['cat_id'] ) ? (int) $_POST['cat_id'] : 0;
				$ok  = Classifier::delete_category( $cid );
				self::set_notice( $ok ? 'success' : 'error', $ok ? __( 'Category deleted and visitors re-categorized.', 'quietpulse-analytics' ) : __( 'Could not delete core category.', 'quietpulse-analytics' ) );
				break;

			case 'recategorize_all':
				require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-analytics.php';
				$res = Classifier::recategorize_all();
				$pt_res = Analytics::reconcile_view_post_types();
				self::set_notice(
					'success',
					sprintf(
						/* translators: 1: updated visitors count, 2: categories count, 3: reconciled view rows count */
						__( 'Re-categorized %1$d visitors across %2$d categories (reconciled %3$d view rows).', 'quietpulse-analytics' ),
						$res['updated'],
						$res['categories'],
						$pt_res['updated_rows']
					)
				);
				break;

			case 'import_wpstat':
				require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-importer.php';
				require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-analytics.php';
				$res = Importer::run( false );
				if ( ! empty( $res['ok'] ) ) {
					Analytics::reconcile_view_post_types();
				}
				self::set_notice( ! empty( $res['ok'] ) ? 'success' : 'error', (string) ( $res['message'] ?? 'Import finished.' ) );
				break;

			case 'geoip_copy':
				require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-geoip.php';
				$ok = GeoIP::copy_from_wp_statistics();
				self::set_notice( $ok ? 'success' : 'error', $ok ? __( 'Copied GeoLite2-City.mmdb from WP Statistics.', 'quietpulse-analytics' ) : __( 'Source GeoLite2-City.mmdb not found.', 'quietpulse-analytics' ) );
				break;

			case 'geoip_download':
				require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-geoip.php';
				$provider = isset( $_POST['quietpulse_geoip_provider'] ) ? sanitize_key( (string) wp_unslash( $_POST['quietpulse_geoip_provider'] ) ) : '';
				$lic_key  = isset( $_POST['quietpulse_maxmind_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['quietpulse_maxmind_key'] ) ) ) : '';
				$updates  = array();
				if ( in_array( $provider, array( 'dbip', 'maxmind' ), true ) ) {
					$updates['geoip_provider'] = $provider;
				}
				if ( isset( $_POST['quietpulse_maxmind_key'] ) ) {
					$updates['maxmind_license_key'] = $lic_key;
				}
				if ( ! empty( $updates ) ) {
					Settings::update( $updates );
				}
				$res = GeoIP::download_database( $provider, $lic_key );
				self::set_notice( $res['ok'] ? 'success' : 'error', $res['message'] );
				break;

			case 'send_test_digest':
				require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-cron.php';
				$res = Cron::send_weekly_digest( true );
				self::set_notice( $res['ok'] ? 'success' : 'error', $res['message'] );
				break;

			case 'prune_old':
				require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-cron.php';
				$res = Cron::prune();
				self::set_notice(
					'success',
					sprintf(
						/* translators: 1: cutoff date, 2: pruned visitors, 3: pruned views, 4: pruned events */
						__( 'Pruned records before %1$s (%2$d visitors, %3$d views, %4$d events).', 'quietpulse-analytics' ),
						$res['cutoff'],
						$res['visitors'],
						$res['views'],
						$res['events']
					)
				);
				break;
		}

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Stream CSV or JSON export in fixed-size chunks using keyset pagination.
	 */
	private static function handle_export( string $format ): void {
		global $wpdb;
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';
		$t_vis      = Schema::table( 'visitors' );
		$t_cats     = Schema::table( 'categories' );
		$chunk_size = 1000;
		$last_id    = 0;
		$is_first   = true;

		$filename = 'quietpulse-visitors-' . gmdate( 'Y-m-d' );
		if ( 'json' === $format ) {
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . $filename . '.json"' );
			echo '[';
		} else {
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . $filename . '.csv"' );
			$out = fopen( 'php://output', 'w' );
		}

		while ( true ) {
			if ( $last_id > 0 ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT v.id, v.visit_date, v.visitor_hash, v.is_real, v.hits, v.total_dwell, v.max_scroll,
							COALESCE(c.name, v.source_label) AS category, v.source_channel, v.link_tag_key, v.link_tag_val,
							v.referrer_domain, v.country_code, v.city, v.device_type, v.browser, v.os, v.entry_path, v.exit_path, v.first_seen, v.last_seen
						 FROM {$t_vis} v LEFT JOIN {$t_cats} c ON c.id = v.source_category_id
						 WHERE v.id < %d
						 ORDER BY v.id DESC
						 LIMIT %d",
						$last_id,
						$chunk_size
					),
					ARRAY_A
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT v.id, v.visit_date, v.visitor_hash, v.is_real, v.hits, v.total_dwell, v.max_scroll,
							COALESCE(c.name, v.source_label) AS category, v.source_channel, v.link_tag_key, v.link_tag_val,
							v.referrer_domain, v.country_code, v.city, v.device_type, v.browser, v.os, v.entry_path, v.exit_path, v.first_seen, v.last_seen
						 FROM {$t_vis} v LEFT JOIN {$t_cats} c ON c.id = v.source_category_id
						 ORDER BY v.id DESC
						 LIMIT %d",
						$chunk_size
					),
					ARRAY_A
				);
			}

			if ( empty( $rows ) ) {
				break;
			}

			foreach ( $rows as $r ) {
				$last_id = (int) $r['id'];
				unset( $r['id'] );
				if ( 'json' === $format ) {
					if ( ! $is_first ) {
						echo ',';
					}
					echo wp_json_encode( $r );
					$is_first = false;
				} else {
					if ( $is_first ) {
						fputcsv( $out, array_keys( $r ) );
						$is_first = false;
					}
					fputcsv( $out, $r );
				}
			}

			if ( count( $rows ) < $chunk_size ) {
				break;
			}
		}

		if ( 'json' === $format ) {
			echo ']';
		} else {
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		exit;
	}

	/**
	 * AJAX handler to return rendered Visitor Journey timeline HTML.
	 */
	public static function ajax_journey(): void {
		check_ajax_referer( 'quietpulse_admin_ajax', 'nonce' );
		$read_cap = (string) Settings::get( 'read_capability', 'manage_options' );
		if ( ! current_user_can( $read_cap ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
		}
		$vid = isset( $_GET['visitor_id'] ) ? (int) $_GET['visitor_id'] : 0;
		if ( $vid <= 0 ) {
			wp_send_json_error( array( 'message' => 'Invalid visitor ID' ), 400 );
		}
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-analytics.php';
		$journey = Analytics::get_visitor_journey( $vid );
		if ( empty( $journey['visitor'] ) ) {
			wp_send_json_error( array( 'message' => 'Not found' ), 404 );
		}
		wp_send_json_success( array( 'html' => self::render_journey_html( $journey ) ) );
	}

	/**
	 * Render expandable visitor journey HTML (shared by AJAX and preview).
	 *
	 * @param array<string,mixed> $journey Journey data from Analytics::get_visitor_journey().
	 */
	public static function render_journey_html( array $journey ): string {
		$v      = $journey['visitor'];
		$views  = $journey['views'];
		$events = $journey['events'];

		ob_start();
		?>
		<div class="qp-journey">
			<div class="qp-journey-head">
				<div>
					<strong><?php esc_html_e( 'Visitor Journey', 'quietpulse-analytics' ); ?></strong>
					<code class="qp-hash"><?php echo esc_html( (string) $v['visitor_hash'] ); ?></code>
				</div>
				<div class="qp-journey-meta">
					<span><?php echo esc_html( sprintf( '%d views', (int) $v['hits'] ) ); ?></span>
					<span><?php echo esc_html( 'Total dwell: ' . Analytics::format_duration( (int) $v['total_dwell'] ) ); ?></span>
					<?php if ( (int) $v['max_scroll'] > 0 ) : ?>
						<span><?php echo esc_html( 'Max scroll: ' . (int) $v['max_scroll'] . '%' ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $v['referrer_raw'] ) ) : ?>
						<span><?php echo esc_html( 'Referrer: ' . (string) $v['referrer_raw'] ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $v['utm_campaign'] ) ) : ?>
						<span><?php echo esc_html( 'Campaign: ' . (string) $v['utm_campaign'] ); ?></span>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( empty( $views ) ) : ?>
				<p class="qp-muted"><?php esc_html_e( 'No individual pageview rows recorded for this visitor.', 'quietpulse-analytics' ); ?></p>
			<?php else : ?>
				<?php $quietpulse_view_count = count( $views ); ?>
				<ol class="qp-timeline">
					<?php foreach ( $views as $i => $vw ) : ?>
						<li class="qp-timeline-item">
							<span class="qp-step-num"><?php echo (int) ( $i + 1 ); ?></span>
							<div class="qp-step-body">
								<div class="qp-step-main">
									<span class="qp-step-path"><?php echo esc_html( (string) $vw['path'] ); ?></span>
									<?php if ( '' !== (string) $vw['query_string'] ) : ?>
										<code class="qp-tag-inline">?<?php echo esc_html( (string) $vw['query_string'] ); ?></code>
									<?php endif; ?>
								</div>
								<div class="qp-step-sub">
									<span><?php echo esc_html( gmdate( 'H:i:s', strtotime( (string) $vw['viewed_at'] ) ) ); ?></span>
									<span class="qp-pill-soft"><?php echo esc_html( (int) $vw['dwell_seconds'] > 0 ? Analytics::format_duration( (int) $vw['dwell_seconds'] ) . ' on page' : 'Exit / < 1s' ); ?></span>
									<?php if ( (int) $vw['scroll_pct'] > 0 ) : ?>
										<span class="qp-pill-soft"><?php echo esc_html( (int) $vw['scroll_pct'] . '% scroll' ); ?></span>
									<?php endif; ?>
								</div>
							</div>
						</li>
						<?php if ( $i < $quietpulse_view_count - 1 ) : ?>
							<li class="qp-timeline-arrow" aria-hidden="true">
								<svg width="14" height="14" viewBox="0 0 20 20" fill="none"><path d="M4.5 10H15.5M15.5 10L11 5.5M15.5 10L11 14.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
							</li>
						<?php endif; ?>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>

			<?php if ( ! empty( $events ) ) : ?>
				<div class="qp-journey-events">
					<strong><?php esc_html_e( 'Tracked Actions', 'quietpulse-analytics' ); ?></strong>
					<ul>
						<?php foreach ( $events as $ev ) : ?>
							<li>
								<span class="qp-badge qp-badge-event"><?php echo esc_html( strtoupper( (string) $ev['event_type'] ) ); ?></span>
								<span><?php echo esc_html( (string) $ev['label'] ); ?></span>
								<?php if ( '' !== (string) $ev['target_url'] ) : ?>
									<code class="qp-tag-inline"><?php echo esc_html( (string) $ev['target_url'] ); ?></code>
								<?php endif; ?>
								<span class="qp-muted"><?php echo esc_html( gmdate( 'H:i:s', strtotime( (string) $ev['created_at'] ) ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Store transient admin flash notice.
	 */
	private static function set_notice( string $type, string $message ): void {
		set_transient( 'quietpulse_admin_notice_' . get_current_user_id(), array( 'type' => $type, 'message' => $message ), 30 );
	}

	/**
	 * Read and sanitize active date range preset and optional custom From/To dates from $_GET.
	 *
	 * @param string $default_range Default preset when none supplied.
	 * @return array{range:string,from:string,to:string}
	 */
	private static function read_date_window( string $default_range = '30d' ): array {
		$range = isset( $_GET['range'] ) ? sanitize_key( (string) wp_unslash( $_GET['range'] ) ) : $default_range; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$from  = isset( $_GET['from'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$to    = isset( $_GET['to'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! Analytics::is_valid_date( $from ) ) {
			$from = '';
		}
		if ( ! Analytics::is_valid_date( $to ) ) {
			$to = '';
		}
		if ( '' !== $from || '' !== $to ) {
			$range = 'custom';
		} elseif ( ! in_array( $range, array( 'today', '7d', '30d', '90d', 'all' ), true ) ) {
			$range = $default_range;
		}
		return array(
			'range' => $range,
			'from'  => $from,
			'to'    => $to,
		);
	}

	/**
	 * Build query args array preserving either custom From/To dates or active preset.
	 *
	 * @param array<string,mixed> $win Resolved window array.
	 * @return array<string,string>
	 */
	private static function window_query_args( array $win ): array {
		if ( 'custom' === (string) ( $win['range'] ?? '' ) && ! empty( $win['from'] ) ) {
			return array(
				'range' => 'custom',
				'from'  => (string) $win['from'],
				'to'    => (string) ( $win['to'] ?: $win['from'] ),
			);
		}
		return array( 'range' => (string) ( $win['range'] ?? '30d' ) );
	}

	/**
	 * Render top shell header + nav tabs + custom date picker + flash notice.
	 *
	 * @param array<string,mixed> $window Resolved date window for carrying custom dates across tabs.
	 */
	private static function render_shell_start( string $active_slug, string $title, string $range = '', bool $show_range = false, array $window = array() ): void {
		$notice_key = 'quietpulse_admin_notice_' . get_current_user_id();
		$notice     = get_transient( $notice_key );
		if ( is_array( $notice ) ) {
			delete_transient( $notice_key );
		}

		$is_custom   = 'custom' === (string) ( $window['range'] ?? $range ) && ! empty( $window['from'] );
		$custom_from = $is_custom ? (string) $window['from'] : '';
		$custom_to   = $is_custom ? (string) ( $window['to'] ?: $window['from'] ) : '';
		$tab_win_arg = $is_custom ? array( 'range' => 'custom', 'from' => $custom_from, 'to' => $custom_to ) : array();
		$report_tabs = array( 'quietpulse', 'quietpulse-visitors', 'quietpulse-sources', 'quietpulse-pages', 'quietpulse-events' );

		$tabs = array(
			'quietpulse'          => __( 'Overview', 'quietpulse-analytics' ),
			'quietpulse-visitors' => __( 'Latest Visitors', 'quietpulse-analytics' ),
			'quietpulse-sources'  => __( 'Sources', 'quietpulse-analytics' ),
			'quietpulse-pages'    => __( 'Pages', 'quietpulse-analytics' ),
			'quietpulse-events'   => __( 'Events', 'quietpulse-analytics' ),
			'quietpulse-settings' => __( 'Settings', 'quietpulse-analytics' ),
			'quietpulse-tools'    => __( 'Import & Tools', 'quietpulse-analytics' ),
		);
		$range_extra = array();
		if ( $show_range ) {
			if ( 'quietpulse-pages' === $active_slug && ! empty( $_GET['quietpulse_type'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$range_extra['quietpulse_type'] = sanitize_key( (string) wp_unslash( $_GET['quietpulse_type'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			} elseif ( 'quietpulse-sources' === $active_slug && ! empty( $_GET['view'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$range_extra['view'] = sanitize_key( (string) wp_unslash( $_GET['view'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			} elseif ( 'quietpulse-visitors' === $active_slug ) {
				foreach ( array( 'filter', 'channel', 'category_id', 'country', 'device', 's' ) as $vk ) {
					if ( isset( $_GET[ $vk ] ) && '' !== sanitize_text_field( (string) wp_unslash( $_GET[ $vk ] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						if ( 'country' === $vk ) {
							$range_extra[ $vk ] = strtoupper( preg_replace( '/[^A-Za-z]/', '', sanitize_text_field( (string) wp_unslash( $_GET[ $vk ] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						} elseif ( 's' === $vk ) {
							$range_extra[ $vk ] = sanitize_text_field( (string) wp_unslash( $_GET[ $vk ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						} else {
							$range_extra[ $vk ] = sanitize_key( (string) wp_unslash( $_GET[ $vk ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						}
					}
				}
			}
		}
		$today_max = current_time( 'Y-m-d' );
		?>
		<div class="qp-wrap">
			<header class="qp-header">
				<div class="qp-brand">
					<span class="qp-logo" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" viewBox="8 8 240 240" width="38" height="38" focusable="false"><defs><linearGradient id="qpLogoBg" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#0f766e"/><stop offset="58%" stop-color="#0e7490"/><stop offset="100%" stop-color="#1e3a8a"/></linearGradient><linearGradient id="qpLogoGlow" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#93c5fd" stop-opacity="0.35"/><stop offset="100%" stop-color="#93c5fd" stop-opacity="0"/></linearGradient></defs><rect x="8" y="8" width="240" height="240" rx="54" fill="url(#qpLogoBg)"/><rect x="8" y="8" width="240" height="240" rx="54" fill="none" stroke="#ffffff" stroke-opacity="0.14" stroke-width="2"/><path d="M36 154 L72 154 L94 114 L118 174 L144 82 L168 142 L188 124 L220 124 L220 206 Q220 220 206 220 L50 220 Q36 220 36 206 Z" fill="url(#qpLogoGlow)"/><path d="M36 154 L72 154 L94 114 L118 174 L144 82 L168 142 L188 124 L220 124" fill="none" stroke="#ffffff" stroke-width="15" stroke-linecap="round" stroke-linejoin="round"/><circle cx="144" cy="82" r="10" fill="#5eead4" stroke="#ffffff" stroke-width="5"/></svg></span>
					<div>
						<h1><?php echo esc_html( $title ); ?></h1>
						<p class="qp-subtitle"><?php esc_html_e( 'Cookieless, privacy-first analytics – Real visitors separated from single-hit noise.', 'quietpulse-analytics' ); ?></p>
					</div>
				</div>
				<?php if ( $show_range ) : ?>
					<div class="qp-date-controls">
						<nav class="qp-range-nav" aria-label="Date range">
							<?php foreach ( array( 'today' => 'Today', '7d' => '7d', '30d' => '30d', '90d' => '90d', 'all' => 'All' ) as $rk => $rl ) : ?>
								<a class="qp-range-btn <?php echo $range === $rk ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array_merge( array( 'page' => $active_slug, 'range' => $rk ), $range_extra ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( $rl ); ?></a>
							<?php endforeach; ?>
						</nav>
						<form method="get" action="" class="qp-date-form <?php echo $is_custom ? 'is-active' : ''; ?>" aria-label="Custom date range">
							<input type="hidden" name="page" value="<?php echo esc_attr( $active_slug ); ?>">
							<input type="hidden" name="range" value="custom">
							<?php foreach ( $range_extra as $ek => $ev ) : ?>
								<input type="hidden" name="<?php echo esc_attr( $ek ); ?>" value="<?php echo esc_attr( $ev ); ?>">
							<?php endforeach; ?>
							<input type="date" name="from" value="<?php echo esc_attr( $custom_from ); ?>" max="<?php echo esc_attr( $today_max ); ?>" aria-label="From date" title="From date">
							<span class="qp-date-sep" aria-hidden="true">–</span>
							<input type="date" name="to" value="<?php echo esc_attr( $custom_to ); ?>" max="<?php echo esc_attr( $today_max ); ?>" aria-label="To date" title="To date">
							<button type="submit" class="qp-btn qp-date-apply">Apply</button>
						</form>
					</div>
				<?php endif; ?>
			</header>

			<nav class="qp-tabs" aria-label="QuietPulse navigation">
				<?php foreach ( $tabs as $slug => $label ) :
					$tab_args = array( 'page' => $slug );
					if ( $is_custom && in_array( $slug, $report_tabs, true ) ) {
						$tab_args = array_merge( $tab_args, $tab_win_arg );
					}
					?>
					<a class="qp-tab <?php echo $active_slug === $slug ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( $tab_args, admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php if ( is_array( $notice ) && ! empty( $notice['message'] ) ) : ?>
				<div class="qp-notice qp-notice-<?php echo esc_attr( (string) $notice['type'] ); ?>"><?php echo esc_html( (string) $notice['message'] ); ?></div>
			<?php endif; ?>
		<?php
	}

	/**
	 * Close wrapper.
	 */
	private static function render_shell_end(): void {
		echo '<footer class="qp-footer">QuietPulse Analytics v' . esc_html( QUIETPULSE_VERSION ) . ' – Zero cookies, daily salted hashing, GPLv2+</footer></div>';
	}

	/**
	 * Render delta badge HTML.
	 */
	private static function render_delta( int $current, ?int $previous ): string {
		if ( null === $previous ) {
			return '';
		}
		if ( 0 === $previous ) {
			return $current > 0 ? '<span class="qp-delta is-up">New</span>' : '';
		}
		$pct = ( ( $current - $previous ) / $previous ) * 100;
		$cls = $pct >= 0 ? 'is-up' : 'is-down';
		$sym = $pct >= 0 ? '+' : '';
		return sprintf( '<span class="qp-delta %s">%s%.0f%%</span>', esc_attr( $cls ), $sym, $pct );
	}

	/**
	 * Render crisp dual-series SVG line/area chart with hover-only crosshair & tooltip.
	 *
	 * @param array<int,array<string,mixed>> $series Daily time-series points.
	 */
	private static function render_svg_chart( array $series ): string {
		if ( empty( $series ) ) {
			return '<div class="qp-empty">No traffic data in this period yet.</div>';
		}

		$w      = 820;
		$h      = 240;
		$pad_l  = 40;
		$pad_r  = 16;
		$pad_t  = 18;
		$pad_b  = 34;
		$plot_w = $w - $pad_l - $pad_r;
		$plot_h = $h - $pad_t - $pad_b;

		$max_val = 1;
		foreach ( $series as $pt ) {
			$max_val = max( $max_val, (int) $pt['all_vis'], (int) $pt['real_vis'] );
		}
		// Round y-axis max to a clean multiple of 4 so grid ticks are exact integers.
		$max_y = (int) ( ceil( $max_val / 4 ) * 4 );
		if ( $max_y < 4 ) {
			$max_y = 4;
		}

		$n        = count( $series );
		$real_pts = array();
		$all_pts  = array();
		$dots     = array();

		for ( $i = 0; $i < $n; $i++ ) {
			$x          = $n > 1 ? $pad_l + ( $i / ( $n - 1 ) ) * $plot_w : $pad_l + ( $plot_w / 2 );
			$y_real     = $pad_t + $plot_h - ( ( (int) $series[ $i ]['real_vis'] ) / $max_y ) * $plot_h;
			$y_all      = $pad_t + $plot_h - ( ( (int) $series[ $i ]['all_vis'] ) / $max_y ) * $plot_h;
			$real_pts[] = sprintf( '%.1f,%.1f', $x, $y_real );
			$all_pts[]  = sprintf( '%.1f,%.1f', $x, $y_all );
			$dots[]     = array(
				'x'        => round( $x, 1 ),
				'y_real'   => round( $y_real, 1 ),
				'y_all'    => round( $y_all, 1 ),
				'date'     => (string) $series[ $i ]['date'],
				'label'    => (string) $series[ $i ]['label'],
				'real_vis' => (int) $series[ $i ]['real_vis'],
				'all_vis'  => (int) $series[ $i ]['all_vis'],
				'real_vw'  => (int) $series[ $i ]['real_vw'],
				'all_vw'   => (int) $series[ $i ]['all_vw'],
				'legacy'   => (int) $series[ $i ]['legacy'],
			);
		}

		$area_pts = implode( ' ', $real_pts ) . sprintf( ' %.1f,%.1f %.1f,%.1f', $dots[ $n - 1 ]['x'], $pad_t + $plot_h, $dots[0]['x'], $pad_t + $plot_h );

		// Label step to avoid crowding on x-axis.
		$step = max( 1, (int) ceil( $n / 8 ) );

		ob_start();
		?>
		<div class="qp-chart-wrap" data-qp-chart data-visitors-url="<?php echo esc_url( admin_url( 'admin.php?page=quietpulse-visitors&range=custom' ) ); ?>" data-pad-l="<?php echo (int) $pad_l; ?>" data-pad-r="<?php echo (int) $pad_r; ?>" data-w="<?php echo (int) $w; ?>" data-h="<?php echo (int) $h; ?>" data-series="<?php echo esc_attr( (string) wp_json_encode( $dots ) ); ?>">
			<div class="qp-chart-legend">
				<span><i class="qp-leg-dot is-real"></i> Real Visitors</span>
				<span><i class="qp-leg-dot is-all"></i> All Visitors (incl. filtered)</span>
				<span class="qp-chart-hint">Click a day or drag across days to view visitors</span>
			</div>
			<svg viewBox="0 0 <?php echo (int) $w; ?> <?php echo (int) $h; ?>" class="qp-chart-svg" role="img" aria-label="Real vs All Visitors over time">
				<defs>
					<linearGradient id="qpRealGrad" x1="0" y1="0" x2="0" y2="1">
						<stop offset="0%" stop-color="#0f766e" stop-opacity="0.22"></stop>
						<stop offset="100%" stop-color="#0f766e" stop-opacity="0.01"></stop>
					</linearGradient>
				</defs>
				<?php for ( $g = 0; $g <= 4; $g++ ) :
					$gy = $pad_t + ( $g / 4 ) * $plot_h;
					$gv = (int) round( $max_y * ( 1 - $g / 4 ) );
					?>
					<line x1="<?php echo (int) $pad_l; ?>" y1="<?php echo esc_attr( sprintf( '%.1f', $gy ) ); ?>" x2="<?php echo (int) ( $w - $pad_r ); ?>" y2="<?php echo esc_attr( sprintf( '%.1f', $gy ) ); ?>" stroke="#e2e8f0" stroke-width="1"></line>
					<text x="<?php echo (int) ( $pad_l - 8 ); ?>" y="<?php echo esc_attr( sprintf( '%.1f', $gy + 4 ) ); ?>" text-anchor="end" fill="#64748b" font-size="11"><?php echo (int) $gv; ?></text>
				<?php endfor; ?>

				<polyline points="<?php echo esc_attr( implode( ' ', $all_pts ) ); ?>" fill="none" stroke="#94a3b8" stroke-width="2" stroke-dasharray="5,4" stroke-linejoin="round" stroke-linecap="round"></polyline>
				<polygon points="<?php echo esc_attr( $area_pts ); ?>" fill="url(#qpRealGrad)"></polygon>
				<polyline points="<?php echo esc_attr( implode( ' ', $real_pts ) ); ?>" fill="none" stroke="#0f766e" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"></polyline>

				<?php
				$last_label_idx = -999;
				$min_label_gap  = max( 2, (int) ceil( $step * 0.65 ) );
				for ( $i = 0; $i < $n; $i++ ) :
					$d          = $dots[ $i ];
					$draw_label = ( 0 === $i % $step && ( $n - 1 - $i ) >= $min_label_gap ) || $i === $n - 1;
					if ( $draw_label && ( $i - $last_label_idx ) >= $min_label_gap ) :
						$last_label_idx = $i;
						?>
						<text x="<?php echo esc_attr( (string) $d['x'] ); ?>" y="<?php echo (int) ( $h - 10 ); ?>" text-anchor="middle" fill="#64748b" font-size="11"><?php echo esc_html( $d['label'] ); ?></text>
					<?php endif; ?>
				<?php endfor; ?>

				<rect class="qp-brush-rect" x="0" y="<?php echo (int) $pad_t; ?>" width="0" height="<?php echo (int) $plot_h; ?>" fill="#2563eb" fill-opacity="0.14" stroke="#2563eb" stroke-width="1" hidden></rect>
				<line class="qp-hover-line" x1="0" y1="<?php echo (int) $pad_t; ?>" x2="0" y2="<?php echo (int) ( $pad_t + $plot_h ); ?>" stroke="#0f766e" stroke-opacity="0.35" stroke-width="1" stroke-dasharray="3,3" hidden></line>
				<circle class="qp-hover-dot is-all" cx="0" cy="0" r="4" fill="#fff" stroke="#64748b" stroke-width="2" hidden></circle>
				<circle class="qp-hover-dot is-real" cx="0" cy="0" r="5" fill="#0f766e" stroke="#fff" stroke-width="2" hidden></circle>
				<rect class="qp-hover-capture" x="<?php echo (int) $pad_l; ?>" y="<?php echo (int) $pad_t; ?>" width="<?php echo (int) $plot_w; ?>" height="<?php echo (int) $plot_h; ?>" fill="transparent"></rect>
			</svg>
			<div class="qp-chart-tip" hidden></div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Compute Deep Ocean Blue choropleth fill color matching client-side world map scale.
	 */
	private static function map_fill_color( int $val, int $max_val ): string {
		if ( $val <= 0 || $max_val <= 0 ) {
			return '#eef2f6';
		}
		$ratio = sqrt( $val / $max_val );
		if ( $ratio <= 0.22 ) {
			return '#93c5fd';
		}
		if ( $ratio <= 0.42 ) {
			return '#60a5fa';
		}
		if ( $ratio <= 0.64 ) {
			return '#2563eb';
		}
		if ( $ratio <= 0.84 ) {
			return '#1d4ed8';
		}
		return '#1e3a8a';
	}

	/**
	 * Render interactive inline SVG world map with Zoom/Pan, Region presets, Deep Ocean Blue scale, and linked sidebar.
	 *
	 * @param array<int,array<string,mixed>> $all_countries All countries with visitor counts.
	 * @param array<int,array<string,mixed>> $top_countries Top 10 countries slice.
	 * @param array<string,mixed>            $window        Active date window array.
	 */
	private static function render_world_map( array $all_countries, array $top_countries, array $window ): string {
		$map_file = QUIETPULSE_PLUGIN_DIR . 'includes/world-map-data.php';
		if ( ! is_file( $map_file ) ) {
			return '<p class="qp-empty">World map geometry file missing.</p>';
		}
		$map    = require $map_file;
		$paths  = (array) ( $map['paths'] ?? array() );
		$points = (array) ( $map['points'] ?? array() );
		$names  = (array) ( $map['names'] ?? array() );
		$vb     = (string) ( $map['viewBox'] ?? '0 0 1000 460' );

		$by_cc        = array();
		$max_real     = 0;
		$max_all      = 0;
		$real_c_count = 0;
		foreach ( $all_countries as $c ) {
			$cc = strtoupper( (string) $c['country_code'] );
			$rv = (int) $c['real_visitors'];
			$av = (int) $c['all_visitors'];
			$by_cc[ $cc ] = array( 'real' => $rv, 'all' => $av );
			if ( $rv > $max_real ) {
				$max_real = $rv;
			}
			if ( $av > $max_all ) {
				$max_all = $av;
			}
			if ( $rv > 0 ) {
				$real_c_count++;
			}
		}
		$total_c_count = count( $by_cc );
		$base_vis_url  = add_query_arg( array_merge( array( 'page' => 'quietpulse-visitors' ), self::window_query_args( $window ) ), admin_url( 'admin.php' ) );
		$max_side      = max( 1, $max_real, $max_all > 0 ? 1 : 0 );
		if ( ! empty( $top_countries ) ) {
			$max_side = max( 1, (int) ( $top_countries[0]['real_visitors'] ?? 0 ), (int) ( $top_countries[0]['all_visitors'] ?? 0 ) );
		}

		ob_start();
		?>
		<div class="qp-map-wrapper" data-qp-world-map data-mode="real">
			<div class="qp-card-head">
				<div class="qp-map-title-group">
					<h2>Visitor Locations</h2>
					<div class="qp-pills qp-map-toggle" role="tablist" aria-label="Map metric">
						<button type="button" class="qp-pill is-active" data-map-mode="real" aria-selected="true">Real Visitors</button>
						<button type="button" class="qp-pill" data-map-mode="all" aria-selected="false">All Visitors</button>
					</div>
				</div>
				<div class="qp-map-legend" aria-hidden="true">
					<span>0</span>
					<i style="background:#93c5fd"></i>
					<i style="background:#60a5fa"></i>
					<i style="background:#2563eb"></i>
					<i style="background:#1d4ed8"></i>
					<i style="background:#1e3a8a"></i>
					<span data-map-max><?php echo (int) $max_real; ?>+</span>
				</div>
			</div>

			<div class="qp-map-toolbar">
				<div class="qp-map-regions" role="group" aria-label="Focus map region">
					<button type="button" class="qp-map-rbtn is-active" data-map-region="world">World</button>
					<button type="button" class="qp-map-rbtn" data-map-region="europe">Europe</button>
					<button type="button" class="qp-map-rbtn" data-map-region="na">N. America</button>
					<button type="button" class="qp-map-rbtn" data-map-region="sa">S. America</button>
					<button type="button" class="qp-map-rbtn" data-map-region="asia">Asia</button>
				</div>
				<span class="qp-map-hint">Scroll or use + / − to zoom · Drag to pan · Hover list to highlight</span>
			</div>

			<div class="qp-map-layout">
				<div class="qp-map-stage">
					<div class="qp-map-zoom-controls" aria-label="Map zoom controls">
						<button type="button" class="qp-map-zbtn" data-map-zoom="in" aria-label="Zoom in" title="Zoom in">+</button>
						<button type="button" class="qp-map-zbtn" data-map-zoom="out" aria-label="Zoom out" title="Zoom out">−</button>
						<button type="button" class="qp-map-zbtn qp-map-zreset" data-map-zoom="reset" aria-label="Reset zoom" title="Reset view">Reset</button>
					</div>
					<svg viewBox="<?php echo esc_attr( $vb ); ?>" class="qp-world-svg" role="img" aria-label="World map of visitor locations">
						<g class="qp-map-land">
						<?php foreach ( $paths as $cc => $d ) :
							$stats    = $by_cc[ $cc ] ?? array( 'real' => 0, 'all' => 0 );
							$rv       = $stats['real'];
							$av       = $stats['all'];
							$fill     = self::map_fill_color( $rv, $max_real );
							$cname    = (string) ( $names[ $cc ] ?? $cc );
							$url_real = add_query_arg( array( 'filter' => 'real', 'country' => $cc ), $base_vis_url );
							$url_all  = add_query_arg( array( 'filter' => 'all', 'country' => $cc ), $base_vis_url );
							?>
							<path class="qp-map-country<?php echo $rv > 0 ? ' has-data' : ''; ?>"
								d="<?php echo esc_attr( (string) $d ); ?>"
								fill="<?php echo esc_attr( $fill ); ?>"
								data-cc="<?php echo esc_attr( (string) $cc ); ?>"
								data-name="<?php echo esc_attr( $cname ); ?>"
								data-real="<?php echo (int) $rv; ?>"
								data-all="<?php echo (int) $av; ?>"
								data-url-real="<?php echo esc_url( $url_real ); ?>"
								data-url-all="<?php echo esc_url( $url_all ); ?>"></path>
						<?php endforeach; ?>
						</g>
						<g class="qp-map-points">
						<?php foreach ( $points as $cc => $xy ) :
							$stats = $by_cc[ $cc ] ?? array( 'real' => 0, 'all' => 0 );
							$rv    = $stats['real'];
							$av    = $stats['all'];
							if ( 0 === $rv && 0 === $av ) {
								continue;
							}
							$fill     = self::map_fill_color( $rv, $max_real );
							$cname    = (string) ( $names[ $cc ] ?? $cc );
							$url_real = add_query_arg( array( 'filter' => 'real', 'country' => $cc ), $base_vis_url );
							$url_all  = add_query_arg( array( 'filter' => 'all', 'country' => $cc ), $base_vis_url );
							?>
							<circle class="qp-map-country qp-map-dot<?php echo $rv > 0 ? ' has-data' : ' is-empty'; ?>"
								cx="<?php echo esc_attr( (string) $xy[0] ); ?>"
								cy="<?php echo esc_attr( (string) $xy[1] ); ?>"
								r="4.5"
								fill="<?php echo esc_attr( $fill ); ?>"
								data-cc="<?php echo esc_attr( (string) $cc ); ?>"
								data-name="<?php echo esc_attr( $cname ); ?>"
								data-real="<?php echo (int) $rv; ?>"
								data-all="<?php echo (int) $av; ?>"
								data-url-real="<?php echo esc_url( $url_real ); ?>"
								data-url-all="<?php echo esc_url( $url_all ); ?>"></circle>
						<?php endforeach; ?>
						</g>
					</svg>
					<div class="qp-map-tip" hidden></div>
				</div>

				<div class="qp-map-sidebar">
					<?php if ( empty( $top_countries ) ) : ?>
						<p class="qp-empty">No GeoIP country data yet in this period.</p>
					<?php else : ?>
						<div class="qp-table-scroll">
							<table class="qp-table qp-map-table">
								<thead><tr><th>Country</th><th class="is-num">Real</th><th class="is-num">All</th></tr></thead>
								<tbody>
								<?php foreach ( $top_countries as $c ) :
									$cc  = strtoupper( (string) $c['country_code'] );
									$rv  = (int) $c['real_visitors'];
									$av  = (int) $c['all_visitors'];
									$pct = $max_side > 0 ? max( 3, min( 100, (int) round( ( max( $rv, 0 ) / max( 1, $max_real ?: $max_all ) ) * 100 ) ) ) : 0;
									if ( 0 === $rv ) {
										$pct = $max_all > 0 ? max( 3, min( 100, (int) round( ( $av / $max_all ) * 100 ) ) ) : 0;
									}
									$link = add_query_arg( array( 'filter' => $rv > 0 ? 'real' : 'all', 'country' => $cc ), $base_vis_url );
									?>
									<tr data-cc="<?php echo esc_attr( $cc ); ?>">
										<td>
											<a class="qp-country-link" href="<?php echo esc_url( $link ); ?>">
												<span class="qp-country-row-top">
													<span class="qp-cc"><?php echo esc_html( $cc ); ?></span>
													<span><?php echo esc_html( Analytics::country_name( $cc ) ); ?></span>
												</span>
												<span class="qp-bar-track"><i style="width:<?php echo (int) $pct; ?>%;background:<?php echo $rv > 0 ? '#2563eb' : '#94a3b8'; ?>"></i></span>
											</a>
										</td>
										<td class="is-num"><strong class="qp-teal"><?php echo (int) $rv; ?></strong></td>
										<td class="is-num qp-muted"><?php echo (int) $av; ?></td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						</div>
						<div class="qp-map-summary">
							<?php echo esc_html( sprintf( '%d countries with real visitors · %d countries total', $real_c_count, $total_c_count ) ); ?>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Page 1: Overview Dashboard.
	 */
	public static function render_overview(): void {
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-analytics.php';
		$req     = self::read_date_window( '30d' );
		$data    = Analytics::get_overview( $req['range'], $req['from'], $req['to'] );
		$k       = $data['kpis'];
		$win_arg = self::window_query_args( $data['window'] );

		self::render_shell_start( 'quietpulse', 'QuietPulse Analytics', $data['window']['range'], true, $data['window'] );
		?>
		<section class="qp-kpi-grid qp-kpi-4">
			<article class="qp-kpi qp-kpi-accent">
				<span class="qp-kpi-label">Visitors <?php echo wp_kses_post( self::render_delta( $k['real_visitors'], $k['prev_real_vis'] ) ); ?></span>
				<div class="qp-kpi-pair">
					<strong class="qp-kpi-value"><?php echo (int) $k['real_visitors']; ?></strong>
					<span class="qp-kpi-tag">real</span>
					<span class="qp-kpi-of">/ <?php echo (int) $k['all_visitors']; ?> all</span>
				</div>
				<div class="qp-kpi-bar" aria-hidden="true"><i style="width:<?php echo esc_attr( sprintf( '%.1f', min( 100, max( 0, (float) $k['real_rate'] ) ) ) ); ?>%"></i></div>
				<span class="qp-kpi-sub"><?php echo esc_html( $k['legacy_visitors'] > 0 ? sprintf( '%.1f%% real · %d filtered · incl. %d legacy', $k['real_rate'], $k['filtered_out'], $k['legacy_visitors'] ) : sprintf( '%.1f%% real · %d filtered out', $k['real_rate'], $k['filtered_out'] ) ); ?></span>
			</article>

			<article class="qp-kpi qp-kpi-accent">
				<span class="qp-kpi-label">Views <?php echo wp_kses_post( self::render_delta( $k['real_views'], $k['prev_real_views'] ) ); ?></span>
				<div class="qp-kpi-pair">
					<strong class="qp-kpi-value"><?php echo (int) $k['real_views']; ?></strong>
					<span class="qp-kpi-tag">real</span>
					<span class="qp-kpi-of">/ <?php echo (int) $k['all_views']; ?> all</span>
				</div>
				<div class="qp-kpi-bar" aria-hidden="true"><i style="width:<?php echo esc_attr( sprintf( '%.1f', min( 100, max( 0, (float) $k['real_view_rate'] ) ) ) ); ?>%"></i></div>
				<span class="qp-kpi-sub"><?php echo esc_html( $k['real_visitors'] > 0 ? sprintf( '%.1f views / real visitor · %.1f%% real', $k['real_views'] / $k['real_visitors'], $k['real_view_rate'] ) : 'No real views yet' ); ?></span>
			</article>

			<article class="qp-kpi">
				<span class="qp-kpi-label">Engagement</span>
				<div class="qp-kpi-pair">
					<strong class="qp-kpi-value"><?php echo esc_html( Analytics::format_duration( $k['avg_real_dwell'] ) ); ?></strong>
					<span class="qp-kpi-of">avg. real dwell</span>
				</div>
				<span class="qp-kpi-sub"><?php echo esc_html( (int) $k['avg_real_scroll'] > 0 ? sprintf( 'Avg. scroll depth: %d%%', (int) $k['avg_real_scroll'] ) : 'Scroll depth tracked on new visits' ); ?></span>
			</article>

			<article class="qp-kpi">
				<span class="qp-kpi-label"><?php esc_html_e( 'Tracked Events', 'quietpulse-analytics' ); ?></span>
				<strong class="qp-kpi-value"><?php echo (int) $k['events_count']; ?></strong>
				<span class="qp-kpi-sub"><?php esc_html_e( 'Outbound, downloads & forms', 'quietpulse-analytics' ); ?></span>
			</article>
		</section>

		<section class="qp-card">
			<div class="qp-card-head">
				<div class="qp-head-inline">
					<h2><?php echo esc_html( sprintf( /* translators: %s: date range label */ __( 'Traffic Trend – %s', 'quietpulse-analytics' ), $data['window']['label'] ) ); ?></h2>
					<?php $online_cnt = (int) ( $k['online_now'] ?? 0 ); ?>
					<a class="qp-live-badge <?php echo $online_cnt > 0 ? 'is-live' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=quietpulse-visitors&range=today&filter=all' ) ); ?>">
						<i class="qp-live-dot" aria-hidden="true"></i>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: online visitor count in last 5 minutes */
								__( '%d online now', 'quietpulse-analytics' ),
								$online_cnt
							)
						);
						?>
					</a>
				</div>
				<a class="qp-rule-pill" href="<?php echo esc_url( admin_url( 'admin.php?page=quietpulse-settings#real-visitor-rule' ) ); ?>"><?php echo esc_html( sprintf( /* translators: %s: active real rule summary */ __( 'Real rule: %s · Edit →', 'quietpulse-analytics' ), Settings::describe_real_rule() ) ); ?></a>
			</div>
			<?php echo self::render_svg_chart( $data['series'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</section>

		<section class="qp-card qp-map-card">
			<?php echo self::render_world_map( $data['all_countries'], $data['countries'], $data['window'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</section>

		<div class="qp-grid-2">
			<section class="qp-card">
				<div class="qp-card-head">
					<h2>Traffic Sources &amp; Categories</h2>
					<a class="qp-link-sm" href="<?php echo esc_url( add_query_arg( array_merge( array( 'page' => 'quietpulse-sources', 'view' => 'categories' ), $win_arg ), admin_url( 'admin.php' ) ) ); ?>">Manage categories →</a>
				</div>
				<?php if ( empty( $data['sources'] ) ) : ?>
					<p class="qp-empty">No source data in this window.</p>
				<?php else : ?>
					<div class="qp-table-scroll">
						<table class="qp-table">
							<thead><tr><th>Category</th><th class="is-num">Real</th><th class="is-num">All</th><th class="is-num">Real Views</th></tr></thead>
							<tbody>
							<?php
							$max_s = max( 1, (int) ( $data['sources'][0]['all_visitors'] ?? 1 ) );
							foreach ( $data['sources'] as $src ) :
								$pct = (int) $src['all_visitors'] > 0 ? max( 4, min( 100, (int) round( ( (int) $src['all_visitors'] / $max_s ) * 100 ) ) ) : 0;
								?>
								<tr>
									<td>
										<a class="qp-src-row" href="<?php echo esc_url( add_query_arg( array_merge( array( 'page' => 'quietpulse-visitors', 'filter' => 'real', 'category_id' => (int) $src['cat_id'] ), $win_arg ), admin_url( 'admin.php' ) ) ); ?>">
											<span class="qp-cat-badge" style="--qp-cat:<?php echo esc_attr( (string) $src['color'] ); ?>"><?php echo esc_html( (string) $src['name'] ); ?></span>
											<span class="qp-bar-track"><i style="width:<?php echo (int) $pct; ?>%;background:<?php echo esc_attr( (string) $src['color'] ); ?>"></i></span>
										</a>
									</td>
									<td class="is-num"><strong class="qp-teal"><?php echo (int) $src['real_visitors']; ?></strong></td>
									<td class="is-num qp-muted"><?php echo (int) $src['all_visitors']; ?></td>
									<td class="is-num"><?php echo (int) $src['real_views']; ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</section>

			<section class="qp-card">
				<div class="qp-card-head">
					<h2>Top Pages</h2>
					<a class="qp-link-sm" href="<?php echo esc_url( add_query_arg( array_merge( array( 'page' => 'quietpulse-pages' ), $win_arg ), admin_url( 'admin.php' ) ) ); ?>">All pages →</a>
				</div>
				<?php if ( empty( $data['pages'] ) ) : ?>
					<p class="qp-empty">No pageviews in this window.</p>
				<?php else : ?>
					<div class="qp-table-scroll">
						<table class="qp-table">
							<thead><tr><th>Path</th><th class="is-num">Real Views</th><th class="is-num">All</th><th class="is-num">Avg Dwell</th></tr></thead>
							<tbody>
							<?php foreach ( $data['pages'] as $pg ) :
								$pt_slug = (string) $pg['object_type'];
								?>
								<tr>
									<td class="qp-path-cell">
										<span title="<?php echo esc_attr( (string) $pg['path'] ); ?>"><?php echo esc_html( (string) $pg['path'] ); ?></span>
										<?php if ( ! in_array( $pt_slug, array( 'page', 'home', '' ), true ) ) : ?>
											<span class="qp-type-chip"><?php echo esc_html( self::format_object_type( $pt_slug, false ) ); ?></span>
										<?php endif; ?>
									</td>
									<td class="is-num"><strong class="qp-teal"><?php echo (int) $pg['real_views']; ?></strong></td>
									<td class="is-num qp-muted"><?php echo (int) $pg['all_views']; ?></td>
									<td class="is-num"><?php echo esc_html( (int) $pg['avg_dwell'] > 0 ? Analytics::format_duration( (int) round( (float) $pg['avg_dwell'] ) ) : ' – ' ); ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</section>
		</div>

		<div class="qp-grid-2">
			<section class="qp-card">
				<div class="qp-card-head">
					<h2>Traffic Channels</h2>
					<a class="qp-link-sm" href="<?php echo esc_url( add_query_arg( array_merge( array( 'page' => 'quietpulse-sources', 'view' => 'channels' ), $win_arg ), admin_url( 'admin.php' ) ) ); ?>">All channels →</a>
				</div>
				<?php if ( empty( $data['channels'] ) ) : ?>
					<p class="qp-empty">No channel data in this window.</p>
				<?php else : ?>
					<div class="qp-table-scroll"><table class="qp-table">
						<thead><tr><th>Channel</th><th class="is-num">Real</th><th class="is-num">All</th><th class="is-num">Real Views</th></tr></thead>
						<tbody>
						<?php
						$max_ch = max( 1, (int) ( $data['channels'][0]['all_visitors'] ?? 1 ) );
						foreach ( $data['channels'] as $ch ) :
							$pct = (int) $ch['all_visitors'] > 0 ? max( 4, min( 100, (int) round( ( (int) $ch['all_visitors'] / $max_ch ) * 100 ) ) ) : 0;
							?>
							<tr>
								<td>
									<a class="qp-src-row" href="<?php echo esc_url( add_query_arg( array_merge( array( 'page' => 'quietpulse-visitors', 'filter' => 'real', 'channel' => (string) $ch['channel'] ), $win_arg ), admin_url( 'admin.php' ) ) ); ?>">
										<span class="qp-cat-badge" style="--qp-cat:<?php echo esc_attr( (string) $ch['color'] ); ?>"><?php echo esc_html( (string) $ch['label'] ); ?></span>
										<span class="qp-bar-track"><i style="width:<?php echo (int) $pct; ?>%;background:<?php echo esc_attr( (string) $ch['color'] ); ?>"></i></span>
									</a>
								</td>
								<td class="is-num"><strong class="qp-teal"><?php echo (int) $ch['real_visitors']; ?></strong></td>
								<td class="is-num qp-muted"><?php echo (int) $ch['all_visitors']; ?></td>
								<td class="is-num"><?php echo (int) $ch['real_views']; ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table></div>
				<?php endif; ?>
			</section>

			<section class="qp-card">
				<div class="qp-card-head"><h2>Devices</h2></div>
				<?php if ( empty( $data['devices'] ) ) : ?>
					<p class="qp-empty">No device data yet.</p>
				<?php else : ?>
					<div class="qp-table-scroll"><table class="qp-table">
						<thead><tr><th>Device</th><th class="is-num">Real</th><th class="is-num">All</th></tr></thead>
						<tbody>
						<?php foreach ( $data['devices'] as $dv ) : ?>
							<tr>
								<td><?php echo esc_html( ucfirst( (string) $dv['device_type'] ) ); ?></td>
								<td class="is-num"><strong class="qp-teal"><?php echo (int) $dv['real_visitors']; ?></strong></td>
								<td class="is-num qp-muted"><?php echo (int) $dv['all_visitors']; ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table></div>
				<?php endif; ?>
			</section>
		</div>
		<?php
		self::render_shell_end();
	}

	/**
	 * Page 2: Latest Visitors (defaults to Real Visitors Only!) with expandable Journey.
	 */
	public static function render_visitors(): void {
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-analytics.php';
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-classifier.php';

		$default_filter = Settings::get( 'latest_default_real_only', true ) ? 'real' : 'all';
		$filter         = isset( $_GET['filter'] ) ? sanitize_key( (string) wp_unslash( $_GET['filter'] ) ) : $default_filter; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $filter, array( 'real', 'all', 'filtered' ), true ) ) {
			$filter = $default_filter;
		}
		$cat_id  = isset( $_GET['category_id'] ) ? (int) $_GET['category_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$channel = isset( $_GET['channel'] ) ? sanitize_key( (string) wp_unslash( $_GET['channel'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$country = isset( $_GET['country'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', sanitize_text_field( (string) wp_unslash( $_GET['country'] ) ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$device  = isset( $_GET['device'] ) ? sanitize_key( (string) wp_unslash( $_GET['device'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$req     = self::read_date_window( 'all' );
		$search  = isset( $_GET['s'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged   = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$res  = Analytics::get_visitors(
			array(
				'filter'      => $filter,
				'category_id' => $cat_id,
				'channel'     => $channel,
				'country'     => $country,
				'device'      => $device,
				'range'       => $req['range'],
				'from'        => $req['from'],
				'to'          => $req['to'],
				'search'      => $search,
				'page'        => $paged,
				'per_page'    => 30,
			)
		);
		$win          = $res['window'];
		$range        = $win['range'];
		$is_custom    = 'custom' === $range;
		$cats         = Classifier::get_categories();
		$cat_name_map = array();
		foreach ( $cats as $ct ) {
			$cat_name_map[ (int) $ct['id'] ] = (string) $ct['name'];
		}
		$channel_options = array( 'direct', 'social', 'search', 'link_tag', 'ai', 'referral', 'custom' );

		self::render_shell_start( 'quietpulse-visitors', 'Latest Visitors & Journeys', $range, true, $win );
		?>
		<section class="qp-card">
			<div class="qp-filter-bar">
				<div class="qp-pills" role="tablist">
					<?php
					$base_url = admin_url( 'admin.php?page=quietpulse-visitors' );
					$keep     = array(
						'range'       => $range,
						'from'        => $is_custom ? $win['from'] : null,
						'to'          => $is_custom ? $win['to'] : null,
						'channel'     => $channel ?: null,
						'category_id' => $cat_id ?: null,
						'country'     => 2 === strlen( $country ) ? $country : null,
						'device'      => $device ?: null,
						's'           => $search ?: null,
					);
					?>
					<a class="qp-pill <?php echo 'real' === $filter ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array_merge( $keep, array( 'filter' => 'real' ) ), $base_url ) ); ?>">Real Only <span><?php echo (int) $res['real_total']; ?></span></a>
					<a class="qp-pill <?php echo 'all' === $filter ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array_merge( $keep, array( 'filter' => 'all' ) ), $base_url ) ); ?>">All Visitors <span><?php echo (int) $res['all_total']; ?></span></a>
					<a class="qp-pill <?php echo 'filtered' === $filter ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array_merge( $keep, array( 'filter' => 'filtered' ) ), $base_url ) ); ?>">Filtered Out <span><?php echo (int) max( 0, (int) $res['all_total'] - (int) $res['real_total'] ); ?></span></a>
					<a class="qp-rule-pill" href="<?php echo esc_url( admin_url( 'admin.php?page=quietpulse-settings#real-visitor-rule' ) ); ?>">Rule: <?php echo esc_html( Settings::describe_real_rule() ); ?> · Edit →</a>
				</div>

				<form method="get" class="qp-filter-form">
					<input type="hidden" name="page" value="quietpulse-visitors">
					<input type="hidden" name="filter" value="<?php echo esc_attr( $filter ); ?>">
					<input type="hidden" name="range" value="<?php echo esc_attr( $range ); ?>">
					<?php if ( $is_custom ) : ?>
						<input type="hidden" name="from" value="<?php echo esc_attr( (string) $win['from'] ); ?>">
						<input type="hidden" name="to" value="<?php echo esc_attr( (string) $win['to'] ); ?>">
					<?php endif; ?>
					<?php if ( 2 === strlen( $country ) ) : ?>
						<input type="hidden" name="country" value="<?php echo esc_attr( $country ); ?>">
					<?php endif; ?>
					<select name="channel">
						<option value="">All channels</option>
						<?php foreach ( $channel_options as $ch_opt ) :
							$cm = Analytics::channel_meta( $ch_opt );
							?>
							<option value="<?php echo esc_attr( $ch_opt ); ?>" <?php selected( $channel, $ch_opt ); ?>><?php echo esc_html( $cm['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="category_id">
						<option value="0">All categories</option>
						<?php foreach ( $cats as $cat ) : ?>
							<option value="<?php echo (int) $cat['id']; ?>" <?php selected( $cat_id, (int) $cat['id'] ); ?>><?php echo esc_html( (string) $cat['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="device">
						<option value="">All devices</option>
						<option value="desktop" <?php selected( $device, 'desktop' ); ?>>Desktop</option>
						<option value="mobile" <?php selected( $device, 'mobile' ); ?>>Mobile</option>
						<option value="tablet" <?php selected( $device, 'tablet' ); ?>>Tablet</option>
					</select>
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Hash, tag, referrer, city...">
					<button type="submit" class="qp-btn">Filter</button>
				</form>
			</div>

			<?php if ( $is_custom || '' !== $channel || $cat_id > 0 || 2 === strlen( $country ) || '' !== $search ) : ?>
				<div class="qp-active-filters" aria-label="Active filters">
					<span class="qp-muted">Filtered by:</span>
					<?php if ( $is_custom ) :
						$rm = array_merge( $keep, array( 'filter' => $filter, 'range' => 'all', 'from' => null, 'to' => null ) );
						?>
						<a class="qp-filter-chip" href="<?php echo esc_url( add_query_arg( $rm, $base_url ) ); ?>">Date: <strong><?php echo esc_html( (string) $win['label'] ); ?></strong> <span aria-hidden="true">×</span></a>
					<?php endif; ?>
					<?php if ( '' !== $channel ) :
						$cm = Analytics::channel_meta( $channel );
						$rm = array_merge( $keep, array( 'filter' => $filter, 'channel' => null ) );
						?>
						<a class="qp-filter-chip" href="<?php echo esc_url( add_query_arg( $rm, $base_url ) ); ?>">Channel: <strong><?php echo esc_html( $cm['label'] ); ?></strong> <span aria-hidden="true">×</span></a>
					<?php endif; ?>
					<?php if ( $cat_id > 0 ) :
						$rm = array_merge( $keep, array( 'filter' => $filter, 'category_id' => null ) );
						?>
						<a class="qp-filter-chip" href="<?php echo esc_url( add_query_arg( $rm, $base_url ) ); ?>">Category: <strong><?php echo esc_html( $cat_name_map[ $cat_id ] ?? '#' . $cat_id ); ?></strong> <span aria-hidden="true">×</span></a>
					<?php endif; ?>
					<?php if ( 2 === strlen( $country ) ) :
						$rm = array_merge( $keep, array( 'filter' => $filter, 'country' => null ) );
						?>
						<a class="qp-filter-chip" href="<?php echo esc_url( add_query_arg( $rm, $base_url ) ); ?>">Country: <strong><?php echo esc_html( Analytics::country_name( $country ) . ' (' . $country . ')' ); ?></strong> <span aria-hidden="true">×</span></a>
					<?php endif; ?>
					<?php if ( '' !== $search ) :
						$rm = array_merge( $keep, array( 'filter' => $filter, 's' => null ) );
						?>
						<a class="qp-filter-chip" href="<?php echo esc_url( add_query_arg( $rm, $base_url ) ); ?>">Search: <strong><?php echo esc_html( $search ); ?></strong> <span aria-hidden="true">×</span></a>
					<?php endif; ?>
					<a class="qp-link-sm" href="<?php echo esc_url( add_query_arg( array( 'filter' => $filter, 'range' => $range ), $base_url ) ); ?>">Clear all</a>
				</div>
			<?php endif; ?>

			<?php if ( empty( $res['rows'] ) ) : ?>
				<p class="qp-empty">No visitors match these filters.</p>
			<?php else : ?>
				<div class="qp-table-scroll">
					<table class="qp-table qp-visitors-table">
						<thead>
							<tr>
								<th>Visitor Hash</th>
								<th>Status</th>
								<th>Source / Link Tag / Referrer</th>
								<th class="is-num">Views</th>
								<th class="is-num">Dwell</th>
								<th>Location</th>
								<th>Device</th>
								<th>Entry → Exit</th>
								<th>Last Seen</th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $res['rows'] as $row ) :
							$is_real = 1 === (int) $row['is_real'];
							$loc     = trim( implode( ', ', array_filter( array( (string) $row['city'], (string) $row['country_code'] ) ) ) );
							?>
							<tr class="qp-vis-row" data-visitor-id="<?php echo (int) $row['id']; ?>" tabindex="0" role="button" aria-expanded="false">
								<td>
									<span class="qp-hash-cell">
										<svg class="qp-chevron" width="15" height="15" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M7.5 5.25L12.25 10L7.5 14.75" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
										<code class="qp-hash"><?php echo esc_html( substr( (string) $row['visitor_hash'], 0, 12 ) ); ?></code>
									</span>
								</td>
								<td>
									<span class="qp-badge <?php echo $is_real ? 'qp-badge-real' : 'qp-badge-filtered'; ?>"><?php echo $is_real ? 'Real' : 'Filtered'; ?></span>
								</td>
								<td>
									<div class="qp-source-cell">
										<span class="qp-cat-badge" style="--qp-cat:<?php echo esc_attr( (string) $row['cat_color'] ); ?>"><?php echo esc_html( (string) $row['cat_name'] ); ?></span>
										<?php if ( '' !== (string) $row['link_tag_val'] ) : ?>
											<code class="qp-tag-inline"><?php echo esc_html( (string) $row['link_tag_key'] . '=' . (string) $row['link_tag_val'] ); ?></code>
										<?php endif; ?>
										<?php if ( '' !== (string) $row['referrer_domain'] ) : ?>
											<span class="qp-ref-inline"><?php echo esc_html( (string) $row['referrer_domain'] ); ?></span>
										<?php endif; ?>
									</div>
								</td>
								<td class="is-num"><strong><?php echo (int) $row['hits']; ?></strong></td>
								<td class="is-num"><?php echo esc_html( Analytics::format_duration( (int) $row['total_dwell'] ) ); ?></td>
								<td><?php echo esc_html( '' !== $loc ? $loc : ' – ' ); ?></td>
								<td>
									<span><?php echo esc_html( ucfirst( (string) $row['device_type'] ) ); ?></span>
									<span class="qp-sub-line"><?php echo esc_html( trim( (string) $row['browser'] . ' · ' . (string) $row['os'], ' ·' ) ); ?></span>
								</td>
								<td class="qp-path-cell">
									<span><?php echo esc_html( (string) $row['entry_path'] ); ?></span>
									<?php if ( (string) $row['exit_path'] !== (string) $row['entry_path'] ) : ?>
										<span class="qp-sub-line">→ <?php echo esc_html( (string) $row['exit_path'] ); ?></span>
									<?php endif; ?>
								</td>
								<td class="qp-nowrap">
									<span><?php echo esc_html( gmdate( 'Y-m-d', strtotime( (string) $row['last_seen'] ) ) ); ?></span>
									<span class="qp-sub-line"><?php echo esc_html( gmdate( 'H:i', strtotime( (string) $row['last_seen'] ) ) ); ?></span>
								</td>
							</tr>
							<tr class="qp-journey-row" hidden>
								<td colspan="9"><div class="qp-journey-slot">Loading journey...</div></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<?php
				$pages = (int) ceil( $res['total'] / $res['per_page'] );
				if ( $pages > 1 ) :
					?>
					<div class="qp-pagination">
						<?php for ( $p = 1; $p <= min( $pages, 12 ); $p++ ) : ?>
							<a class="qp-page-num <?php echo $p === $paged ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array_merge( $keep, array( 'filter' => $filter, 'paged' => $p ) ), $base_url ) ); ?>"><?php echo (int) $p; ?></a>
						<?php endfor; ?>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</section>
		<?php
		self::render_shell_end();
	}

	/**
	 * Page 3: Sources (Sub-views: Channels | Categories | Link Tags & Referrers).
	 */
	public static function render_sources(): void {
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-analytics.php';
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-classifier.php';

		$req  = self::read_date_window( 'all' );
		$view = isset( $_GET['view'] ) ? sanitize_key( (string) wp_unslash( $_GET['view'] ) ) : 'channels'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $view, array( 'channels', 'categories', 'details' ), true ) ) {
			$view = 'channels';
		}
		$rep     = Analytics::get_sources_report( $req['range'], $req['from'], $req['to'] );
		$win_arg = self::window_query_args( $rep['window'] );

		self::render_shell_start( 'quietpulse-sources', 'Sources – Channels & Categories', $rep['window']['range'], true, $rep['window'] );
		$sub_base = add_query_arg( array_merge( array( 'page' => 'quietpulse-sources' ), $win_arg ), admin_url( 'admin.php' ) );
		?>
		<div class="qp-subnav-row">
			<div class="qp-subtabs" role="tablist" aria-label="Sources view">
				<a class="qp-subtab <?php echo 'channels' === $view ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'view', 'channels', $sub_base ) ); ?>">Channels <span><?php echo count( $rep['channels'] ); ?></span></a>
				<a class="qp-subtab <?php echo 'categories' === $view ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'view', 'categories', $sub_base ) ); ?>">Categories <span><?php echo count( $rep['categories'] ); ?></span></a>
				<a class="qp-subtab <?php echo 'details' === $view ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'view', 'details', $sub_base ) ); ?>">Link Tags &amp; Referrers <span><?php echo count( $rep['link_tags'] ) + count( $rep['raw_referrers'] ); ?></span></a>
			</div>
			<form method="post">
				<?php wp_nonce_field( 'quietpulse_action_recategorize_all' ); ?>
				<input type="hidden" name="quietpulse_action" value="recategorize_all">
				<button type="submit" class="qp-btn qp-btn-ghost">Re-categorize All Visitors</button>
			</form>
		</div>

		<?php if ( 'channels' === $view ) : ?>
			<?php
			$total_real_ch = 0;
			foreach ( $rep['channels'] as $ch ) {
				$total_real_ch += (int) $ch['real_visitors'];
			}
			?>
			<section class="qp-card">
				<div class="qp-card-head">
					<h2>Visitors by Channel</h2>
					<span class="qp-muted"><?php echo esc_html( sprintf( '%d real visitors across %d channels', $total_real_ch, count( $rep['channels'] ) ) ); ?></span>
				</div>

				<?php if ( $total_real_ch > 0 ) : ?>
					<div class="qp-channel-bar-wrap" data-qp-channel-bar>
						<div class="qp-channel-bar" role="img" aria-label="Real visitor share by channel">
							<?php foreach ( $rep['channels'] as $ch ) :
								$rv = (int) $ch['real_visitors'];
								if ( $rv <= 0 ) {
									continue;
								}
								$pct = ( $rv / $total_real_ch ) * 100;
								?>
								<a href="<?php echo esc_url( add_query_arg( array_merge( array( 'page' => 'quietpulse-visitors', 'filter' => 'real', 'channel' => (string) $ch['channel'] ), $win_arg ), admin_url( 'admin.php' ) ) ); ?>"
									style="width:<?php echo esc_attr( sprintf( '%.2f', $pct ) ); ?>%;background:<?php echo esc_attr( (string) $ch['color'] ); ?>"
									aria-label="<?php echo esc_attr( sprintf( '%s: %.1f%% (%d real visitors)', (string) $ch['label'], $pct, $rv ) ); ?>"
									data-label="<?php echo esc_attr( (string) $ch['label'] ); ?>"
									data-color="<?php echo esc_attr( (string) $ch['color'] ); ?>"
									data-pct="<?php echo esc_attr( sprintf( '%.1f', $pct ) ); ?>"
									data-real="<?php echo (int) $rv; ?>"
									data-all="<?php echo (int) $ch['all_visitors']; ?>"></a>
							<?php endforeach; ?>
						</div>
						<div class="qp-channel-tip" hidden></div>
					</div>
				<?php endif; ?>

				<div class="qp-table-scroll">
					<table class="qp-table">
						<thead>
							<tr>
								<th>Channel</th>
								<th class="is-num">Categories</th>
								<th class="is-num">Real Visitors</th>
								<th class="is-num">All Visitors</th>
								<th class="is-num">Real Rate</th>
								<th class="is-num">Real Views</th>
								<th class="is-num">Avg Dwell</th>
								<th class="is-num">Visitors</th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $rep['channels'] as $ch ) :
							$rv       = (int) $ch['real_visitors'];
							$av       = (int) $ch['all_visitors'];
							$rate     = $av > 0 ? round( ( $rv / $av ) * 100, 1 ) : 0.0;
							$vis_link = add_query_arg( array_merge( array( 'page' => 'quietpulse-visitors', 'filter' => $rv > 0 ? 'real' : 'all', 'channel' => (string) $ch['channel'] ), $win_arg ), admin_url( 'admin.php' ) );
							?>
							<tr>
								<td>
									<a class="qp-cat-badge" style="--qp-cat:<?php echo esc_attr( (string) $ch['color'] ); ?>;text-decoration:none;" href="<?php echo esc_url( $vis_link ); ?>"><?php echo esc_html( (string) $ch['label'] ); ?></a>
								</td>
								<td class="is-num qp-muted"><?php echo (int) $ch['cat_count']; ?></td>
								<td class="is-num"><strong class="qp-teal"><?php echo (int) $rv; ?></strong></td>
								<td class="is-num qp-muted"><?php echo (int) $av; ?></td>
								<td class="is-num"><?php echo $av > 0 ? esc_html( sprintf( '%.1f%%', $rate ) ) : ' – '; ?></td>
								<td class="is-num"><?php echo (int) $ch['real_views']; ?></td>
								<td class="is-num"><?php echo (int) $ch['avg_dwell'] > 0 ? esc_html( Analytics::format_duration( (int) round( (float) $ch['avg_dwell'] ) ) ) : ' – '; ?></td>
								<td class="is-num qp-nowrap"><a class="qp-link-sm" href="<?php echo esc_url( $vis_link ); ?>">View Visitors →</a></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</section>

		<?php elseif ( 'categories' === $view ) : ?>
			<div class="qp-grid-2-wide">
				<section class="qp-card">
					<div class="qp-card-head">
						<h2>All Traffic Categories</h2>
					</div>
					<div class="qp-table-scroll">
						<table class="qp-table">
							<thead>
								<tr><th>Category</th><th>Channel</th><th>Rules (Tags / Referrers)</th><th class="is-num">Real</th><th class="is-num">All</th><th class="is-num">Prio</th><th>Actions</th></tr>
							</thead>
							<tbody>
							<?php foreach ( $rep['categories'] as $c ) :
								$rules    = json_decode( (string) $c['rules_json'], true ) ?: array( 'tags' => array(), 'referrers' => array() );
								$tags     = implode( ', ', (array) ( $rules['tags'] ?? array() ) );
								$refs     = implode( ', ', (array) ( $rules['referrers'] ?? array() ) );
								$rv       = (int) $c['real_visitors'];
								$cm       = Analytics::channel_meta( (string) $c['channel'] );
								$vis_link = add_query_arg( array_merge( array( 'page' => 'quietpulse-visitors', 'filter' => $rv > 0 ? 'real' : 'all', 'category_id' => (int) $c['id'] ), $win_arg ), admin_url( 'admin.php' ) );
								?>
								<tr>
									<td>
										<a class="qp-cat-badge" style="--qp-cat:<?php echo esc_attr( (string) $c['color'] ); ?>;text-decoration:none;" href="<?php echo esc_url( $vis_link ); ?>"><?php echo esc_html( (string) $c['name'] ); ?></a>
										<?php if ( ! empty( $c['is_auto'] ) ) : ?>
											<span class="qp-type-chip">auto</span>
										<?php endif; ?>
									</td>
									<td class="qp-muted"><a class="qp-link-subtle" href="<?php echo esc_url( add_query_arg( array_merge( array( 'page' => 'quietpulse-visitors', 'filter' => 'real', 'channel' => (string) $c['channel'] ), $win_arg ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( $cm['label'] ); ?></a></td>
									<td class="qp-rules-cell">
										<?php if ( '' !== $tags ) : ?><div><small>Tags:</small> <code><?php echo esc_html( $tags ); ?></code></div><?php endif; ?>
										<?php if ( '' !== $refs ) : ?><div><small>Refs:</small> <code><?php echo esc_html( $refs ); ?></code></div><?php endif; ?>
										<?php if ( '' === $tags && '' === $refs ) : ?><span class="qp-muted">Fallback</span><?php endif; ?>
									</td>
									<td class="is-num"><strong class="qp-teal"><?php echo (int) $rv; ?></strong></td>
									<td class="is-num qp-muted"><?php echo (int) $c['all_visitors']; ?></td>
									<td class="is-num qp-muted"><?php echo (int) $c['priority']; ?></td>
									<td>
										<div class="qp-cat-actions">
											<a class="qp-btn-link" href="<?php echo esc_url( $vis_link ); ?>">Visitors →</a>
											<button type="button" class="qp-btn-link qp-edit-cat"
												data-id="<?php echo (int) $c['id']; ?>"
												data-name="<?php echo esc_attr( (string) $c['name'] ); ?>"
												data-channel="<?php echo esc_attr( (string) $c['channel'] ); ?>"
												data-color="<?php echo esc_attr( (string) $c['color'] ); ?>"
												data-priority="<?php echo (int) $c['priority']; ?>"
												data-tags="<?php echo esc_attr( $tags ); ?>"
												data-refs="<?php echo esc_attr( $refs ); ?>">Edit</button>
											<?php if ( ! in_array( $c['slug'], array( 'direct', 'referral' ), true ) ) : ?>
												<form method="post" style="display:inline" onsubmit="return confirm('Delete this category?');">
													<?php wp_nonce_field( 'quietpulse_action_delete_category' ); ?>
													<input type="hidden" name="quietpulse_action" value="delete_category">
													<input type="hidden" name="cat_id" value="<?php echo (int) $c['id']; ?>">
													<button type="submit" class="qp-btn-link qp-danger">Delete</button>
												</form>
											<?php endif; ?>
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</section>

				<section class="qp-card">
					<div class="qp-card-head"><h2 id="qp-cat-form-title">Create Category Rule</h2></div>
					<form method="post" class="qp-form" id="qp-cat-form">
						<?php wp_nonce_field( 'quietpulse_action_save_category' ); ?>
						<input type="hidden" name="quietpulse_action" value="save_category">
						<input type="hidden" name="cat_id" id="qp-cat-id" value="0">

						<label>Name<input type="text" name="cat_name" id="qp-cat-name" required placeholder="e.g. Recruiter Mail"></label>
						<div class="qp-form-row">
							<label>Channel
								<select name="cat_channel" id="qp-cat-channel">
									<option value="link_tag">Link Tag</option>
									<option value="social">Social</option>
									<option value="search">Search</option>
									<option value="ai">AI Assistant</option>
									<option value="referral">Referral</option>
									<option value="custom">Custom</option>
								</select>
							</label>
							<label>Color<input type="color" name="cat_color" id="qp-cat-color" value="#0f766e"></label>
							<label>Priority<input type="number" name="cat_priority" id="qp-cat-priority" min="1" max="999" value="40"></label>
						</div>
						<label><span>Link Tag Values <small class="qp-muted">(comma-separated, e.g. <code>cv, resume, mail*</code>)</small></span>
							<textarea name="cat_tags" id="qp-cat-tags" rows="2" placeholder="cv, resume, linkedin"></textarea>
						</label>
						<label><span>Referrer Domains / App Packages <small class="qp-muted">(comma-separated, e.g. <code>linkedin.com, com.linkedin.android</code>)</small></span>
							<textarea name="cat_referrers" id="qp-cat-refs" rows="2" placeholder="github.com, reddit.com"></textarea>
						</label>
						<div class="qp-form-actions">
							<button type="submit" class="qp-btn qp-btn-primary">Save &amp; Re-categorize</button>
							<button type="button" class="qp-btn qp-btn-ghost" id="qp-cat-reset">Reset</button>
						</div>
					</form>
				</section>
			</div>

		<?php else : ?>
			<?php
			$lb_cats = array();
			$lb_chips = array();
			foreach ( $rep['categories'] as $cat_row ) {
				if ( in_array( (string) $cat_row['slug'], array( 'direct', 'referral' ), true ) ) {
					continue;
				}
				$rules_arr = json_decode( (string) $cat_row['rules_json'], true ) ?: array();
				$t_list    = array_values( array_filter( array_map( 'strtolower', (array) ( $rules_arr['tags'] ?? array() ) ) ) );
				$lb_cats[] = array(
					'name'  => (string) $cat_row['name'],
					'color' => (string) $cat_row['color'],
					'tags'  => $t_list,
				);
				if ( ! empty( $t_list ) && count( $lb_chips ) < 8 ) {
					$sample = rtrim( $t_list[0], '*' );
					if ( '' !== $sample ) {
						$lb_chips[] = array(
							'name'  => (string) $cat_row['name'],
							'tag'   => $sample,
							'color' => (string) $cat_row['color'],
						);
					}
				}
			}
			$lb_urls = array( home_url( '/' ) );
			$pub_pts = array_keys( Analytics::get_public_post_types( true ) );
			if ( ! empty( $pub_pts ) ) {
				$recent_posts = get_posts(
					array(
						'post_type'      => $pub_pts,
						'post_status'    => 'publish',
						'posts_per_page' => 25,
						'orderby'        => 'modified',
						'order'          => 'DESC',
					)
				);
				foreach ( $recent_posts as $rp ) {
					$pl = get_permalink( $rp );
					if ( $pl && ! in_array( $pl, $lb_urls, true ) ) {
						$lb_urls[] = $pl;
					}
				}
			}
			?>
			<section class="qp-card" data-qp-link-builder data-home="<?php echo esc_attr( home_url( '/' ) ); ?>" data-cats="<?php echo esc_attr( (string) wp_json_encode( $lb_cats ) ); ?>">
				<div class="qp-card-head">
					<h2><?php esc_html_e( 'Link Tag & UTM Builder', 'quietpulse-analytics' ); ?></h2>
					<span class="qp-muted"><?php esc_html_e( 'Create tagged links – QuietPulse automatically categorizes incoming clicks.', 'quietpulse-analytics' ); ?></span>
				</div>
				<div class="qp-link-builder-grid">
					<label><?php esc_html_e( 'Target URL', 'quietpulse-analytics' ); ?>
						<input type="url" id="qp-lb-url" list="qp-site-urls" value="<?php echo esc_attr( home_url( '/' ) ); ?>" placeholder="https://example.com/">
						<datalist id="qp-site-urls">
							<?php foreach ( $lb_urls as $u ) : ?>
								<option value="<?php echo esc_attr( $u ); ?>"></option>
							<?php endforeach; ?>
						</datalist>
					</label>
					<label><?php esc_html_e( 'Tag Parameter', 'quietpulse-analytics' ); ?>
						<select id="qp-lb-param">
							<option value="ref">ref</option>
							<option value="utm_source">utm_source</option>
							<option value="source">source</option>
						</select>
					</label>
					<label><?php esc_html_e( 'Tag Value', 'quietpulse-analytics' ); ?>
						<input type="text" id="qp-lb-value" value="" placeholder="e.g. linkedin, cv, newsletter">
					</label>
					<label><?php esc_html_e( 'Medium (optional)', 'quietpulse-analytics' ); ?>
						<input type="text" id="qp-lb-medium" value="" placeholder="e.g. social, email">
					</label>
					<label><?php esc_html_e( 'Campaign (optional)', 'quietpulse-analytics' ); ?>
						<input type="text" id="qp-lb-campaign" value="" placeholder="e.g. portfolio_2027">
					</label>
				</div>
				<?php if ( ! empty( $lb_chips ) ) : ?>
					<div class="qp-lb-chips">
						<span class="qp-muted"><?php esc_html_e( 'Quick tags:', 'quietpulse-analytics' ); ?></span>
						<?php foreach ( $lb_chips as $chp ) : ?>
							<button type="button" class="qp-lb-chip" data-lb-tag="<?php echo esc_attr( $chp['tag'] ); ?>" style="--qp-cat:<?php echo esc_attr( $chp['color'] ); ?>"><?php echo esc_html( $chp['name'] ); ?> (<code><?php echo esc_html( $chp['tag'] ); ?></code>)</button>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
				<div class="qp-lb-output">
					<code id="qp-lb-out"><?php echo esc_html( home_url( '/' ) ); ?></code>
					<div class="qp-lb-actions">
						<span class="qp-lb-match" id="qp-lb-match"><?php esc_html_e( 'Enter a tag value to preview category match.', 'quietpulse-analytics' ); ?></span>
						<button type="button" class="qp-btn qp-btn-primary" id="qp-lb-copy"><?php esc_html_e( 'Copy Link', 'quietpulse-analytics' ); ?></button>
					</div>
				</div>
			</section>

			<div class="qp-grid-2">
				<section class="qp-card">
					<div class="qp-card-head"><h2><?php esc_html_e( 'Detected Link Tags', 'quietpulse-analytics' ); ?></h2></div>
					<?php if ( empty( $rep['link_tags'] ) ) : ?>
						<p class="qp-empty"><?php esc_html_e( 'No link tags (utm_source, ref, source) recorded yet.', 'quietpulse-analytics' ); ?></p>
					<?php else : ?>
						<div class="qp-table-scroll"><table class="qp-table">
							<thead><tr><th><?php esc_html_e( 'Link Tag', 'quietpulse-analytics' ); ?></th><th><?php esc_html_e( 'Assigned Category', 'quietpulse-analytics' ); ?></th><th class="is-num"><?php esc_html_e( 'Real', 'quietpulse-analytics' ); ?></th><th class="is-num"><?php esc_html_e( 'All', 'quietpulse-analytics' ); ?></th></tr></thead>
							<tbody>
							<?php foreach ( $rep['link_tags'] as $lt ) :
								$tlink = add_query_arg( array_merge( array( 'page' => 'quietpulse-visitors', 'filter' => (int) $lt['real_visitors'] > 0 ? 'real' : 'all', 's' => (string) $lt['link_tag_val'] ), $win_arg ), admin_url( 'admin.php' ) );
								?>
								<tr>
									<td><a href="<?php echo esc_url( $tlink ); ?>" style="text-decoration:none;"><code class="qp-tag-inline"><?php echo esc_html( (string) $lt['link_tag_key'] . '=' . (string) $lt['link_tag_val'] ); ?></code></a></td>
									<td><span class="qp-cat-badge" style="--qp-cat:<?php echo esc_attr( (string) $lt['cat_color'] ); ?>"><?php echo esc_html( (string) $lt['cat_name'] ); ?></span></td>
									<td class="is-num"><strong class="qp-teal"><?php echo (int) $lt['real_visitors']; ?></strong></td>
									<td class="is-num qp-muted"><?php echo (int) $lt['all_visitors']; ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table></div>
					<?php endif; ?>
				</section>

				<section class="qp-card">
					<div class="qp-card-head"><h2><?php esc_html_e( 'Raw Referrer Domains & Apps', 'quietpulse-analytics' ); ?></h2></div>
					<?php if ( empty( $rep['raw_referrers'] ) ) : ?>
						<p class="qp-empty"><?php esc_html_e( 'No external referrers recorded yet.', 'quietpulse-analytics' ); ?></p>
					<?php else : ?>
						<div class="qp-table-scroll"><table class="qp-table">
							<thead><tr><th><?php esc_html_e( 'Referrer', 'quietpulse-analytics' ); ?></th><th><?php esc_html_e( 'Assigned Category', 'quietpulse-analytics' ); ?></th><th class="is-num"><?php esc_html_e( 'Real', 'quietpulse-analytics' ); ?></th><th class="is-num"><?php esc_html_e( 'All', 'quietpulse-analytics' ); ?></th></tr></thead>
							<tbody>
							<?php foreach ( $rep['raw_referrers'] as $rf ) :
								$rlink = add_query_arg( array_merge( array( 'page' => 'quietpulse-visitors', 'filter' => (int) $rf['real_visitors'] > 0 ? 'real' : 'all', 's' => (string) $rf['referrer_domain'] ), $win_arg ), admin_url( 'admin.php' ) );
								?>
								<tr>
									<td>
										<a class="qp-link-subtle" href="<?php echo esc_url( $rlink ); ?>"><strong><?php echo esc_html( (string) $rf['referrer_domain'] ); ?></strong></a>
										<?php if ( (string) $rf['referrer_raw'] !== (string) $rf['referrer_domain'] ) : ?>
											<span class="qp-sub-line"><?php echo esc_html( (string) $rf['referrer_raw'] ); ?></span>
										<?php endif; ?>
									</td>
									<td><span class="qp-cat-badge" style="--qp-cat:<?php echo esc_attr( (string) $rf['cat_color'] ); ?>"><?php echo esc_html( (string) $rf['cat_name'] ); ?></span></td>
									<td class="is-num"><strong class="qp-teal"><?php echo (int) $rf['real_visitors']; ?></strong></td>
									<td class="is-num qp-muted"><?php echo (int) $rf['all_visitors']; ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table></div>
					<?php endif; ?>
				</section>
			</div>
		<?php endif; ?>
		<?php
		self::render_shell_end();
	}

	/**
	 * Map internal WordPress object_type slugs to dynamic human-readable UI labels.
	 */
	private static function format_object_type( string $type, bool $plural = false ): string {
		$static = array(
			'home'    => 'Home',
			'blog'    => 'Blog',
			'404'     => '404',
			'search'  => 'Search',
			'archive' => 'Archive',
			'other'   => 'Other',
		);
		if ( isset( $static[ $type ] ) ) {
			return $static[ $type ];
		}
		if ( function_exists( 'get_post_type_object' ) ) {
			$pto = get_post_type_object( $type );
			if ( is_object( $pto ) && isset( $pto->labels ) ) {
				$lbl = $plural ? (string) ( $pto->labels->name ?? '' ) : (string) ( $pto->labels->singular_name ?? '' );
				if ( '' !== $lbl ) {
					return $lbl;
				}
			}
		}
		return ucwords( str_replace( '_', ' ', $type ) );
	}

	/**
	 * Page 4: Generic Pages view (dynamically discovers all published public post types).
	 */
	public static function render_pages(): void {
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-analytics.php';
		$req     = self::read_date_window( 'all' );
		$ptype   = isset( $_GET['quietpulse_type'] ) ? sanitize_key( (string) wp_unslash( $_GET['quietpulse_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$rep     = Analytics::get_pages_report( $req['range'], $ptype, $req['from'], $req['to'] );
		$win_arg = self::window_query_args( $rep['window'] );

		self::render_shell_start( 'quietpulse-pages', 'Pages', $rep['window']['range'], true, $rep['window'] );
		?>
		<section class="qp-card">
			<div class="qp-filter-bar">
				<div class="qp-pills">
					<a class="qp-pill <?php echo '' === $ptype ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array_merge( array( 'page' => 'quietpulse-pages' ), $win_arg ), admin_url( 'admin.php' ) ) ); ?>">All Types</a>
					<?php foreach ( $rep['types'] as $tp ) : ?>
						<a class="qp-pill <?php echo $ptype === $tp ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array_merge( array( 'page' => 'quietpulse-pages', 'quietpulse_type' => (string) $tp ), $win_arg ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( self::format_object_type( (string) $tp, true ) ); ?></a>
					<?php endforeach; ?>
				</div>
			</div>
			<?php if ( '404' === $ptype ) : ?>
				<div class="qp-callout" style="margin-top:0;margin-bottom:12px;">
					<?php esc_html_e( 'Broken-link insight: external referrers listed beneath 404 URLs show which sites link to missing pages.', 'quietpulse-analytics' ); ?>
				</div>
			<?php endif; ?>
			<div class="qp-table-scroll">
				<table class="qp-table">
					<thead><tr><th><?php esc_html_e( 'Path', 'quietpulse-analytics' ); ?></th><th><?php esc_html_e( 'Type', 'quietpulse-analytics' ); ?></th><th class="is-num"><?php esc_html_e( 'Real Views', 'quietpulse-analytics' ); ?></th><th class="is-num"><?php esc_html_e( 'All Views', 'quietpulse-analytics' ); ?></th><th class="is-num"><?php esc_html_e( 'Real Visitors', 'quietpulse-analytics' ); ?></th><th class="is-num"><?php esc_html_e( 'Avg Dwell', 'quietpulse-analytics' ); ?></th><th class="is-num"><?php esc_html_e( 'Avg Scroll', 'quietpulse-analytics' ); ?></th><th><?php esc_html_e( 'Top Source', 'quietpulse-analytics' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $rep['rows'] as $r ) :
						$ts     = $rep['top_sources'][ $r['path'] ] ?? null;
						$is_404 = '404' === (string) $r['object_type'];
						$eref   = $is_404 ? ( $rep['error_referrers'][ $r['path'] ] ?? null ) : null;
						?>
						<tr>
							<td class="qp-path-cell">
								<span><?php echo esc_html( (string) $r['path'] ); ?></span>
								<?php if ( $is_404 ) : ?>
									<?php if ( $eref ) :
										$elink = add_query_arg( array_merge( array( 'page' => 'quietpulse-visitors', 'filter' => 'all', 's' => (string) $eref['domain'] ), $win_arg ), admin_url( 'admin.php' ) );
										?>
										<span class="qp-404-ref"><?php esc_html_e( 'From:', 'quietpulse-analytics' ); ?> <a href="<?php echo esc_url( $elink ); ?>"><?php echo esc_html( (string) $eref['domain'] ); ?></a> (<?php echo (int) $eref['count']; ?>)</span>
									<?php else : ?>
										<span class="qp-sub-line"><?php esc_html_e( 'Direct / no external referrer', 'quietpulse-analytics' ); ?></span>
									<?php endif; ?>
								<?php endif; ?>
							</td>
							<td><span class="qp-type-chip"><?php echo esc_html( self::format_object_type( (string) $r['object_type'], false ) ); ?></span></td>
							<td class="is-num"><strong class="qp-teal"><?php echo (int) $r['real_views']; ?></strong></td>
							<td class="is-num qp-muted"><?php echo (int) $r['all_views']; ?></td>
							<td class="is-num"><?php echo (int) $r['real_visitors']; ?></td>
							<td class="is-num"><?php echo esc_html( (int) $r['avg_dwell'] > 0 ? Analytics::format_duration( (int) round( (float) $r['avg_dwell'] ) ) : ' – ' ); ?></td>
							<td class="is-num"><?php echo (int) $r['avg_scroll'] > 0 ? (int) round( (float) $r['avg_scroll'] ) . '%' : ' – '; ?></td>
							<td>
								<?php if ( $ts ) : ?>
									<span class="qp-cat-badge" style="--qp-cat:<?php echo esc_attr( $ts['color'] ); ?>"><?php echo esc_html( $ts['name'] ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>
		<?php
		self::render_shell_end();
	}

	/**
	 * Page 5: Events & Conversions (outbound, downloads, CF7).
	 */
	public static function render_events(): void {
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-analytics.php';
		$req = self::read_date_window( '30d' );
		$rep = Analytics::get_events_report( $req['range'], $req['from'], $req['to'] );

		$counts = array( 'outbound' => 0, 'download' => 0, 'cf7_submit' => 0, 'form_submit' => 0 );
		foreach ( $rep['summary'] as $s ) {
			$counts[ $s['event_type'] ] = (int) $s['cnt'];
		}
		$form_total = $counts['cf7_submit'] + $counts['form_submit'];

		self::render_shell_start( 'quietpulse-events', __( 'Events & Conversions', 'quietpulse-analytics' ), $rep['window']['range'], true, $rep['window'] );
		?>
		<section class="qp-kpi-grid qp-kpi-3">
			<article class="qp-kpi"><span class="qp-kpi-label"><?php esc_html_e( 'Outbound Link Clicks', 'quietpulse-analytics' ); ?></span><strong class="qp-kpi-value"><?php echo (int) $counts['outbound']; ?></strong><span class="qp-kpi-sub"><?php esc_html_e( 'GitHub, LinkedIn, external URLs', 'quietpulse-analytics' ); ?></span></article>
			<article class="qp-kpi"><span class="qp-kpi-label"><?php esc_html_e( 'File Downloads', 'quietpulse-analytics' ); ?></span><strong class="qp-kpi-value"><?php echo (int) $counts['download']; ?></strong><span class="qp-kpi-sub"><?php esc_html_e( 'PDF, ZIP, Office documents', 'quietpulse-analytics' ); ?></span></article>
			<article class="qp-kpi qp-kpi-accent"><span class="qp-kpi-label"><?php esc_html_e( 'Form Submissions', 'quietpulse-analytics' ); ?></span><strong class="qp-kpi-value"><?php echo (int) $form_total; ?></strong><span class="qp-kpi-sub"><?php esc_html_e( 'CF7, WPForms, Fluent, Gravity, Ninja, Divi & standard forms', 'quietpulse-analytics' ); ?></span></article>
		</section>

		<section class="qp-card">
			<div class="qp-card-head"><h2><?php esc_html_e( 'Recent Events', 'quietpulse-analytics' ); ?></h2></div>
			<?php if ( empty( $rep['recent'] ) ) : ?>
				<p class="qp-empty"><?php esc_html_e( 'No events captured yet. Outbound clicks, downloads, and form submissions will appear here automatically once live visitors interact with the site.', 'quietpulse-analytics' ); ?></p>
			<?php else : ?>
				<div class="qp-table-scroll"><table class="qp-table">
					<thead><tr><th>Type</th><th>Label / Target</th><th>Source Page</th><th>Visitor Source</th><th>Time</th></tr></thead>
					<tbody>
					<?php foreach ( $rep['recent'] as $ev ) : ?>
						<tr>
							<td><span class="qp-badge qp-badge-event"><?php echo esc_html( strtoupper( (string) $ev['event_type'] ) ); ?></span></td>
							<td><strong><?php echo esc_html( (string) $ev['label'] ); ?></strong><span class="qp-sub-line"><?php echo esc_html( (string) $ev['target_url'] ); ?></span></td>
							<td><?php echo esc_html( (string) $ev['source_path'] ); ?></td>
							<td><span class="qp-cat-badge" style="--qp-cat:<?php echo esc_attr( (string) $ev['cat_color'] ); ?>"><?php echo esc_html( (string) $ev['cat_name'] ); ?></span></td>
							<td class="qp-nowrap"><?php echo esc_html( (string) $ev['created_at'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table></div>
			<?php endif; ?>
		</section>
		<?php
		self::render_shell_end();
	}

	/**
	 * Page 6: Settings (all WP Statistics essentials + Real Visitor & Link Tag options).
	 */
	public static function render_settings(): void {
		global $wpdb;
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';
		$s             = Settings::all();
		$presets       = Settings::real_rule_presets();
		$active_preset = Settings::active_real_preset();
		$t_vis         = Schema::table( 'visitors' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$all_vis_cnt   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_vis}" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$real_vis_cnt  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_vis} WHERE is_real = 1" );
		$real_rate_pct = $all_vis_cnt > 0 ? round( ( $real_vis_cnt / $all_vis_cnt ) * 100, 1 ) : 0.0;

		self::render_shell_start( 'quietpulse-settings', 'Settings' );
		?>
		<form method="post" class="qp-settings-form">
			<?php wp_nonce_field( 'quietpulse_action_save_settings' ); ?>
			<input type="hidden" name="quietpulse_action" value="save_settings">

			<section class="qp-card qp-rule-builder" id="real-visitor-rule" data-qp-rule-builder>
				<div class="qp-rule-summary-bar">
					<div class="qp-rule-summary-main">
						<div class="qp-rule-title-row">
							<h2>Who Counts as a Real Visitor?</h2>
							<span class="qp-rule-pill" id="qp-preset-status"><?php echo 'custom' === $active_preset ? 'Custom Rule' : esc_html( $presets[ $active_preset ]['label'] . ' Preset' ); ?></span>
						</div>
						<div class="qp-rule-summary-line" aria-live="polite">
							<span class="qp-rule-summary-text" id="qp-rule-preview"><?php echo esc_html( Settings::describe_real_rule() ); ?></span>
							<span class="qp-rule-summary-dot" aria-hidden="true">·</span>
							<span class="qp-rule-summary-stat"><?php echo esc_html( sprintf( '%d Real (%.1f%%) of %d total', $real_vis_cnt, $real_rate_pct, $all_vis_cnt ) ); ?></span>
						</div>
					</div>
					<button type="button" class="qp-btn qp-btn-ghost qp-rule-toggle-btn" id="qp-rule-toggle" aria-expanded="false" aria-controls="qp-rule-editor">
						<span>Edit Rule</span><svg class="qp-rule-caret" width="16" height="16" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5.25 7.5L10 12.25L14.75 7.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
					</button>
				</div>

				<div class="qp-rule-editor" id="qp-rule-editor" hidden>
					<div class="qp-rule-step">1. Choose a preset or customize below</div>
					<div class="qp-preset-grid" role="group" aria-label="Real visitor presets">
						<?php foreach ( $presets as $pk => $preset ) : ?>
							<button type="button"
								class="qp-preset-card <?php echo $active_preset === $pk ? 'is-active' : ''; ?>"
								data-preset-key="<?php echo esc_attr( $pk ); ?>"
								data-preset-mode="<?php echo esc_attr( (string) $preset['real_visitor_mode'] ); ?>"
								data-preset-use-views="<?php echo ! empty( $preset['real_use_views'] ) ? '1' : '0'; ?>"
								data-preset-views="<?php echo (int) $preset['real_min_views']; ?>"
								data-preset-use-dwell="<?php echo ! empty( $preset['real_use_dwell'] ) ? '1' : '0'; ?>"
								data-preset-dwell="<?php echo (int) $preset['real_min_dwell']; ?>"
								data-preset-use-scroll="<?php echo ! empty( $preset['real_use_scroll'] ) ? '1' : '0'; ?>"
								data-preset-scroll="<?php echo (int) $preset['real_min_scroll']; ?>"
								data-preset-events="<?php echo ! empty( $preset['real_count_events'] ) ? '1' : '0'; ?>">
								<div class="qp-preset-top">
									<strong><?php echo esc_html( (string) $preset['label'] ); ?></strong>
									<?php if ( ! empty( $preset['badge'] ) ) : ?>
										<span class="qp-badge qp-badge-real"><?php echo esc_html( (string) $preset['badge'] ); ?></span>
									<?php endif; ?>
								</div>
								<span><?php echo esc_html( (string) $preset['desc'] ); ?></span>
							</button>
						<?php endforeach; ?>
					</div>

					<div class="qp-rule-step">2. Combine active conditions</div>
					<div class="qp-mode-grid" role="radiogroup" aria-label="Rule matching logic">
						<label class="qp-mode-card <?php echo 'and' === $s['real_visitor_mode'] ? 'is-active' : ''; ?>">
							<input type="radio" name="qp[real_visitor_mode]" value="and" <?php checked( $s['real_visitor_mode'], 'and' ); ?>>
							<div>
								<strong>Match ALL checked rules (Recommended)</strong>
								<span>Every checked condition below must be met (prevents 0s bots from bypassing reading time).</span>
							</div>
						</label>
						<label class="qp-mode-card <?php echo 'or' === $s['real_visitor_mode'] ? 'is-active' : ''; ?>">
							<input type="radio" name="qp[real_visitor_mode]" value="or" <?php checked( $s['real_visitor_mode'], 'or' ); ?>>
							<div>
								<strong>Match ANY checked rule (More relaxed)</strong>
								<span>Counts a visitor if at least one checked condition is met.</span>
							</div>
						</label>
					</div>

					<div class="qp-rule-step">3. Fine-tune thresholds</div>
					<div class="qp-rule-list">
						<div class="qp-rule-row <?php echo empty( $s['real_use_views'] ) ? 'is-disabled' : ''; ?>" data-rule-row="views">
							<label class="qp-rule-toggle">
								<input type="checkbox" name="qp[real_use_views]" value="1" <?php checked( $s['real_use_views'] ); ?> data-rule-check="views">
								<div>
									<strong>Minimum Pages Viewed</strong>
									<span>Counts visitors who click around and open multiple pages.</span>
								</div>
							</label>
							<div class="qp-rule-control">
								<input type="range" min="1" max="10" step="1" value="<?php echo (int) min( 10, max( 1, (int) $s['real_min_views'] ) ); ?>" data-sync-target="qp-min-views">
								<input type="number" id="qp-min-views" name="qp[real_min_views]" min="1" max="20" value="<?php echo (int) $s['real_min_views']; ?>" data-sync-range="views">
								<span class="qp-unit">pages</span>
							</div>
						</div>

						<div class="qp-rule-row <?php echo empty( $s['real_use_dwell'] ) ? 'is-disabled' : ''; ?>" data-rule-row="dwell">
							<label class="qp-rule-toggle">
								<input type="checkbox" name="qp[real_use_dwell]" value="1" <?php checked( $s['real_use_dwell'] ); ?> data-rule-check="dwell">
								<div>
									<strong>Minimum Reading Time</strong>
									<span>Active time spent with the tab visible (catches real single-page readers).</span>
								</div>
							</label>
							<div class="qp-rule-control">
								<input type="range" min="1" max="120" step="1" value="<?php echo (int) min( 120, max( 1, (int) $s['real_min_dwell'] ) ); ?>" data-sync-target="qp-min-dwell">
								<input type="number" id="qp-min-dwell" name="qp[real_min_dwell]" min="1" max="600" value="<?php echo (int) $s['real_min_dwell']; ?>" data-sync-range="dwell">
								<span class="qp-unit">sec</span>
							</div>
						</div>

						<div class="qp-rule-row <?php echo empty( $s['real_use_scroll'] ) ? 'is-disabled' : ''; ?>" data-rule-row="scroll">
							<label class="qp-rule-toggle">
								<input type="checkbox" name="qp[real_use_scroll]" value="1" <?php checked( $s['real_use_scroll'] ); ?> data-rule-check="scroll">
								<div>
									<strong>Minimum Scroll Depth</strong>
									<span>Note: Scroll depth is tracked for new visits going forward.</span>
								</div>
							</label>
							<div class="qp-rule-control">
								<input type="range" min="5" max="100" step="5" value="<?php echo (int) min( 100, max( 5, (int) $s['real_min_scroll'] ?: 25 ) ); ?>" data-sync-target="qp-min-scroll">
								<input type="number" id="qp-min-scroll" name="qp[real_min_scroll]" min="5" max="100" value="<?php echo (int) min( 100, max( 5, (int) $s['real_min_scroll'] ?: 25 ) ); ?>" data-sync-range="scroll">
								<span class="qp-unit">%</span>
							</div>
						</div>

						<div class="qp-rule-row qp-rule-row-simple">
							<label class="qp-rule-toggle">
								<input type="checkbox" name="qp[real_count_events]" value="1" <?php checked( $s['real_count_events'] ); ?> data-rule-check="events">
								<div>
									<strong>Always count visitors who take an action</strong>
									<span>Automatically counts anyone who clicks an external link, downloads a file, or submits Contact Form 7.</span>
								</div>
							</label>
						</div>

						<div class="qp-rule-row <?php echo empty( $s['real_filter_bursts'] ) ? 'is-disabled' : ''; ?>" data-rule-row="bursts">
							<label class="qp-rule-toggle">
								<input type="checkbox" name="qp[real_filter_bursts]" value="1" <?php checked( $s['real_filter_bursts'] ); ?> data-rule-check="bursts">
								<div>
									<strong>Ignore automated scraper bursts</strong>
									<span>Marks visitors as filtered if they hit too many pages in one day with almost zero reading time.</span>
								</div>
							</label>
							<div class="qp-rule-control">
								<input type="range" min="10" max="100" step="5" value="<?php echo (int) min( 100, max( 10, (int) $s['bot_burst_threshold'] ) ); ?>" data-sync-target="qp-burst-limit">
								<input type="number" id="qp-burst-limit" name="qp[bot_burst_threshold]" min="5" max="500" value="<?php echo (int) $s['bot_burst_threshold']; ?>" data-sync-range="bursts">
								<span class="qp-unit">hits/d</span>
							</div>
						</div>

						<div class="qp-rule-row qp-rule-row-simple">
							<label class="qp-rule-toggle">
								<input type="checkbox" name="qp[latest_default_real_only]" value="1" <?php checked( $s['latest_default_real_only'] ); ?>>
								<div>
									<strong>Default Latest Visitors to Real Only</strong>
									<span>Hides filtered bounces by default when you open the Latest Visitors tab (you can always switch to All).</span>
								</div>
							</label>
						</div>
					</div>
					<p class="qp-rule-note">Saving changes below automatically recalculates all historical Real vs. Filtered counts.</p>
				</div>
			</section>

			<div class="qp-grid-2">
				<section class="qp-card">
					<h2>Privacy &amp; Hashing (Always Cookieless)</h2>
					<div class="qp-form">
						<label class="qp-check"><input type="checkbox" name="qp[anonymize_ip]" value="1" <?php checked( $s['anonymize_ip'] ); ?>> Anonymize IP addresses before daily HMAC hashing</label>
						<label class="qp-check"><input type="checkbox" name="qp[respect_dnt]" value="1" <?php checked( $s['respect_dnt'] ); ?>> Respect browser Do-Not-Track (DNT) header</label>
						<label class="qp-check"><input type="checkbox" name="qp[store_raw_ua]" value="1" <?php checked( $s['store_raw_ua'] ); ?>> Store raw User-Agent strings (off recommended)</label>
						<label class="qp-check"><input type="checkbox" name="qp[geoip_enabled]" value="1" <?php checked( $s['geoip_enabled'] ); ?>> <?php esc_html_e( 'Enable local GeoIP City/Country lookup', 'quietpulse-analytics' ); ?></label>
						<label>IP Header Detection
							<select name="qp[ip_header]">
								<?php foreach ( array( 'auto', 'HTTP_X_CLIENT_IP', 'REMOTE_ADDR', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR' ) as $hdr ) : ?>
									<option value="<?php echo esc_attr( $hdr ); ?>" <?php selected( $s['ip_header'], $hdr ); ?>><?php echo esc_html( $hdr ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<label>Data Retention (days)<input type="number" name="qp[retention_days]" min="7" max="3650" value="<?php echo (int) $s['retention_days']; ?>"></label>
						<label class="qp-check"><input type="checkbox" name="qp[delete_data_on_uninstall]" value="1" <?php checked( $s['delete_data_on_uninstall'] ); ?>> Delete all QuietPulse data when uninstalling plugin</label>
						<p class="qp-privacy-note"><?php esc_html_e( 'Privacy note: QuietPulse is designed to be GDPR-ready by default, but does not provide legal advice – site owners remain solely responsible for their privacy policy and legal compliance.', 'quietpulse-analytics' ); ?></p>
					</div>
				</section>

				<section class="qp-card">
					<h2>Link Tags, Tracking &amp; Attribution</h2>
					<div class="qp-form">
						<label>Allowed Link Tag Query Params (one per line)
							<textarea name="qp[query_params_allow_list]" rows="4"><?php echo esc_textarea( implode( "\n", (array) $s['query_params_allow_list'] ) ); ?></textarea>
						</label>
						<label class="qp-check"><input type="checkbox" name="qp[auto_create_link_tag_cats]" value="1" <?php checked( $s['auto_create_link_tag_cats'] ); ?>> Auto-create categories for new link tag values</label>
						<label>Attribution Model
							<select name="qp[attribution_model]">
								<option value="first-touch" <?php selected( $s['attribution_model'], 'first-touch' ); ?>>First-touch (entry source)</option>
								<option value="last-touch" <?php selected( $s['attribution_model'], 'last-touch' ); ?>>Last-touch</option>
							</select>
						</label>
						<label class="qp-check"><input type="checkbox" name="qp[track_outbound]" value="1" <?php checked( $s['track_outbound'] ); ?>> Track outbound link clicks</label>
						<label class="qp-check"><input type="checkbox" name="qp[track_downloads]" value="1" <?php checked( $s['track_downloads'] ); ?>> Track file downloads (PDF, ZIP, DOCX, etc.)</label>
						<label class="qp-check"><input type="checkbox" name="qp[track_cf7]" value="1" <?php checked( $s['track_cf7'] ); ?>> <?php esc_html_e( 'Track form submissions (CF7, WPForms, Fluent, Gravity, Ninja, Divi & standard forms)', 'quietpulse-analytics' ); ?></label>
					</div>
				</section>

				<section class="qp-card">
					<h2>Exclusions &amp; Bot Filtering</h2>
					<div class="qp-form">
						<label class="qp-check">
							<input type="checkbox" name="qp[skip_zero_dwell_storage]" value="1" <?php checked( $s['skip_zero_dwell_storage'] ); ?>>
							<span>
								<strong>Do not store 0-second visits in the database</strong>
								<span class="qp-sub-line">When enabled, visits are only recorded after at least 1s of active visible time (or an interaction), so 0s bots and instant bounces never create database rows. Off by default.</span>
							</span>
						</label>
						<label>Excluded IPs / CIDRs (one per line)
							<textarea name="qp[exclude_ips]" rows="3"><?php echo esc_textarea( implode( "\n", (array) $s['exclude_ips'] ) ); ?></textarea>
						</label>
						<label>Custom Bot User-Agent Patterns (one per line)
							<textarea name="qp[bot_ua_list]" rows="3"><?php echo esc_textarea( implode( "\n", (array) $s['bot_ua_list'] ) ); ?></textarea>
						</label>
						<label>Excluded Query Parameters (one per line)
							<textarea name="qp[exclude_query_params]" rows="2"><?php echo esc_textarea( implode( "\n", (array) $s['exclude_query_params'] ) ); ?></textarea>
						</label>
						<label>Excluded Roles (comma-separated)
							<input type="text" name="qp[exclude_roles]" value="<?php echo esc_attr( implode( ', ', (array) $s['exclude_roles'] ) ); ?>">
						</label>
						<label class="qp-check"><input type="checkbox" name="qp[exclude_feeds]" value="1" <?php checked( $s['exclude_feeds'] ); ?>> Exclude RSS feeds</label>
						<label class="qp-check"><input type="checkbox" name="qp[exclude_404s]" value="1" <?php checked( $s['exclude_404s'] ); ?>> Exclude 404 pages</label>
					</div>
				</section>

				<section class="qp-card">
					<h2>Display, Access &amp; Digest</h2>
					<div class="qp-form">
						<label class="qp-check"><input type="checkbox" name="qp[admin_bar_enabled]" value="1" <?php checked( $s['admin_bar_enabled'] ); ?>> Show Real Visitors counter in WordPress Admin Bar</label>
						<label class="qp-check"><input type="checkbox" name="qp[dashboard_widget_enabled]" value="1" <?php checked( $s['dashboard_widget_enabled'] ); ?>> Show summary widget on WP Dashboard</label>
						<label class="qp-check"><input type="checkbox" name="qp[post_column_enabled]" value="1" <?php checked( $s['post_column_enabled'] ); ?>> Show Real / All Views column on Posts, Pages &amp; Projects</label>
						<div class="qp-form-row">
							<label>Read Capability<input type="text" name="qp[read_capability]" value="<?php echo esc_attr( (string) $s['read_capability'] ); ?>"></label>
							<label>Manage Capability<input type="text" name="qp[manage_capability]" value="<?php echo esc_attr( (string) $s['manage_capability'] ); ?>"></label>
						</div>
						<label class="qp-check"><input type="checkbox" name="qp[weekly_digest_enabled]" value="1" <?php checked( $s['weekly_digest_enabled'] ); ?>> <?php esc_html_e( 'Send weekly email digest on Mondays', 'quietpulse-analytics' ); ?></label>
						<label><?php esc_html_e( 'Digest Email', 'quietpulse-analytics' ); ?>
							<div class="qp-digest-row">
								<input type="email" name="qp[weekly_digest_email]" value="<?php echo esc_attr( (string) $s['weekly_digest_email'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>">
								<button type="submit" form="qp-test-digest-form" class="qp-btn qp-btn-ghost qp-nowrap"><?php esc_html_e( 'Send Test Digest Email', 'quietpulse-analytics' ); ?></button>
							</div>
						</label>
					</div>
				</section>
			</div>

			<div class="qp-save-bar">
				<button type="submit" class="qp-btn qp-btn-primary"><?php esc_html_e( 'Save Settings', 'quietpulse-analytics' ); ?></button>
			</div>
		</form>
		<form id="qp-test-digest-form" method="post" hidden>
			<?php wp_nonce_field( 'quietpulse_action_send_test_digest' ); ?>
			<input type="hidden" name="quietpulse_action" value="send_test_digest">
		</form>
		<?php
		self::render_shell_end();
	}

	/**
	 * Page 7: Import, GeoIP, Export & Resource Footprint.
	 */
	public static function render_tools(): void {
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-importer.php';
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-geoip.php';

		$det     = Importer::detect_wp_statistics();
		$geo     = GeoIP::status();
		$last_im = get_option( 'quietpulse_import_log', null );

		global $wpdb;
		$js_path = QUIETPULSE_PLUGIN_DIR . 'assets/js/pulse.min.js';
		$js_sz   = is_file( $js_path ) ? filesize( $js_path ) : 0;
		$opt_sz  = (int) $wpdb->get_var( "SELECT COALESCE(SUM(LENGTH(option_value)),0) FROM {$wpdb->options} WHERE option_name LIKE 'quietpulse_%'" ); // phpcs:ignore

		self::render_shell_start( 'quietpulse-tools', 'Import, GeoIP & Tools' );
		?>
		<div class="qp-grid-2">
			<section class="qp-card">
				<h2>WP Statistics Migration</h2>
				<?php if ( ! $det['found'] ) : ?>
					<p class="qp-muted">No WP Statistics tables detected in this database.</p>
				<?php else : ?>
					<p>Detected <strong><?php echo (int) $det['visitors']; ?></strong> visitors, <strong><?php echo (int) $det['views']; ?></strong> view relationships, <strong><?php echo (int) $det['pages']; ?></strong> pages, and <strong><?php echo (int) $det['summaries']; ?></strong> daily summary rows. Import is read-only on source tables and idempotent.</p>
					<form method="post">
						<?php wp_nonce_field( 'quietpulse_action_import_wpstat' ); ?>
						<input type="hidden" name="quietpulse_action" value="import_wpstat">
						<button type="submit" class="qp-btn qp-btn-primary">Run WP Statistics Import</button>
					</form>
				<?php endif; ?>
				<?php if ( is_array( $last_im ) ) : ?>
					<div class="qp-callout">
						<strong>Last import (<?php echo esc_html( (string) ( $last_im['ran_at'] ?? '' ) ); ?>):</strong>
						<?php echo esc_html( (string) ( $last_im['message'] ?? '' ) ); ?>
					</div>
				<?php endif; ?>
			</section>

			<section class="qp-card">
				<h2><?php esc_html_e( 'Local GeoIP Database (Pure-PHP MMDB)', 'quietpulse-analytics' ); ?></h2>
				<?php if ( $geo['exists'] ) : ?>
					<p>
						<span class="qp-badge qp-badge-real"><?php esc_html_e( 'Ready', 'quietpulse-analytics' ); ?></span>
						<?php if ( ! empty( $geo['db_description'] ) ) : ?>
							<strong><?php echo esc_html( (string) $geo['db_description'] ); ?></strong> ·
						<?php endif; ?>
						<?php echo esc_html( size_format( $geo['size_bytes'] ) ); ?> – <?php echo esc_html( sprintf( /* translators: %s: UTC timestamp */ __( 'updated %s UTC', 'quietpulse-analytics' ), $geo['updated_at'] ) ); ?>
					</p>
				<?php else : ?>
					<p><span class="qp-badge qp-badge-filtered"><?php esc_html_e( 'Missing', 'quietpulse-analytics' ); ?></span> <?php esc_html_e( 'Country/city detection is inactive until an MMDB database is downloaded.', 'quietpulse-analytics' ); ?></p>
				<?php endif; ?>

				<?php
				$geo_provider = (string) Settings::get( 'geoip_provider', 'dbip' );
				$mm_key       = (string) Settings::get( 'maxmind_license_key', '' );
				?>
				<form method="post" class="qp-form qp-geoip-form" data-qp-geoip-form>
					<?php wp_nonce_field( 'quietpulse_action_geoip_download' ); ?>
					<input type="hidden" name="quietpulse_action" value="geoip_download">
					<label><?php esc_html_e( 'Database Provider', 'quietpulse-analytics' ); ?>
						<select name="quietpulse_geoip_provider" id="qp-geoip-provider">
							<option value="dbip" <?php selected( $geo_provider, 'dbip' ); ?>><?php esc_html_e( 'DB-IP City Lite (Free, CC BY 4.0, no account required)', 'quietpulse-analytics' ); ?></option>
							<option value="maxmind" <?php selected( $geo_provider, 'maxmind' ); ?>><?php esc_html_e( 'MaxMind GeoLite2-City (Free account / License Key)', 'quietpulse-analytics' ); ?></option>
						</select>
					</label>
					<label id="qp-maxmind-key-row" <?php echo 'maxmind' !== $geo_provider ? 'hidden' : ''; ?>><?php esc_html_e( 'MaxMind License Key', 'quietpulse-analytics' ); ?>
						<input type="password" name="quietpulse_maxmind_key" value="<?php echo esc_attr( $mm_key ); ?>" placeholder="<?php esc_attr_e( 'Paste your MaxMind license key', 'quietpulse-analytics' ); ?>" autocomplete="off">
					</label>
					<div class="qp-form-actions">
						<button type="submit" class="qp-btn qp-btn-primary"><?php esc_html_e( 'Save & Download / Update GeoIP', 'quietpulse-analytics' ); ?></button>
					</div>
				</form>
				<?php if ( $geo['wp_stat_source_exists'] ) : ?>
					<form method="post" style="margin-top:8px;">
						<?php wp_nonce_field( 'quietpulse_action_geoip_copy' ); ?>
						<input type="hidden" name="quietpulse_action" value="geoip_copy">
						<button type="submit" class="qp-btn qp-btn-ghost"><?php esc_html_e( 'Copy from WP Statistics', 'quietpulse-analytics' ); ?></button>
					</form>
				<?php endif; ?>
				<p class="qp-sub-line" style="margin-top:10px;"><?php esc_html_e( 'IP Geolocation by DB-IP (CC BY 4.0) or GeoLite2 by MaxMind – processed 100% locally on your server.', 'quietpulse-analytics' ); ?></p>
			</section>

			<section class="qp-card">
				<h2>Export &amp; Maintenance</h2>
				<div class="qp-form-actions">
					<a class="qp-btn qp-btn-ghost" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?quietpulse_export=csv' ), 'quietpulse_export_nonce' ) ); ?>">Export Visitors CSV</a>
					<a class="qp-btn qp-btn-ghost" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?quietpulse_export=json' ), 'quietpulse_export_nonce' ) ); ?>">Export Visitors JSON</a>
					<form method="post">
						<?php wp_nonce_field( 'quietpulse_action_prune_old' ); ?>
						<input type="hidden" name="quietpulse_action" value="prune_old">
						<button type="submit" class="qp-btn qp-btn-ghost">Prune Old Granular Data</button>
					</form>
				</div>
			</section>

			<section class="qp-card">
				<h2>Resource Footprint</h2>
				<ul class="qp-stat-list">
					<li><span>Frontend tracker JS</span><strong><?php echo esc_html( size_format( $js_sz ) ); ?> (<?php echo (int) $js_sz; ?> bytes)</strong></li>
					<li><span>Plugin options in wp_options</span><strong><?php echo esc_html( size_format( $opt_sz ) ); ?></strong></li>
					<li><span>WP-Cron hooks</span><strong>1 daily hook</strong></li>
					<li><span>Tracking cookies set</span><strong>0 cookies</strong></li>
					<li><span>External JS/CSS libraries</span><strong>0 dependencies</strong></li>
				</ul>
			</section>
		</div>
		<?php
		self::render_shell_end();
	}
}
