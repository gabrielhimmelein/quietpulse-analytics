<?php
/**
 * WordPress Admin Bar quick summary showing Real Visitors prominently.
 *
 * @package QuietPulseAnalytics
 */

namespace QuietPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin_Bar {

	/**
	 * Register admin bar hooks.
	 */
	public static function init(): void {
		add_action( 'admin_bar_menu', array( __CLASS__, 'add_node' ), 85 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_styles' ), 99 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_styles' ), 99 );
	}

	/**
	 * Enqueue minimal inline CSS for the admin bar counter pill via WordPress APIs.
	 */
	public static function enqueue_styles(): void {
		if ( ! is_admin_bar_showing() ) {
			return;
		}
		$css = '
#wpadminbar #wp-admin-bar-quietpulse > .ab-item { display:flex; align-items:center; gap:6px; }
#wpadminbar .quietpulse-ab-dot { width:8px; height:8px; border-radius:999px; background:#64748b; display:inline-block; flex-shrink:0; }
#wpadminbar .quietpulse-ab-dot.is-live { background:#10b981; box-shadow:0 0 0 3px rgba(16,185,129,0.28); }
#wpadminbar .quietpulse-ab-sub { color:#94a3b8; font-size:11px; margin-left:2px; }
#wpadminbar #wp-admin-bar-quietpulse .ab-submenu .ab-item { min-width:215px; display:flex; justify-content:space-between; gap:12px; }
#wpadminbar #wp-admin-bar-quietpulse .quietpulse-ab-val { color:#f8fafc; font-weight:600; font-variant-numeric:tabular-nums; }
#wpadminbar #wp-admin-bar-quietpulse .quietpulse-ab-dim { color:#94a3b8; font-weight:400; }
';
		wp_register_style( 'quietpulse-admin-bar', false, array( 'admin-bar' ), QUIETPULSE_VERSION );
		wp_enqueue_style( 'quietpulse-admin-bar' );
		wp_add_inline_style( 'quietpulse-admin-bar', $css );
	}

	/**
	 * Add QuietPulse node + breakdown submenu to the admin bar.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 */
	public static function add_node( \WP_Admin_Bar $wp_admin_bar ): void {
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-analytics.php';
		$stats = Analytics::get_admin_bar_stats();
		$t     = $stats['today'];
		$y     = $stats['yesterday'];
		$w     = $stats['last_7d'];
		$m     = $stats['last_30d'];

		$online = (int) ( $stats['online_now'] ?? 0 );
		$title  = sprintf(
			'<span class="quietpulse-ab-dot%s" aria-hidden="true"></span><span>%d</span><span class="quietpulse-ab-sub">%s</span>',
			$online > 0 ? ' is-live' : '',
			(int) $t['rv'],
			esc_html__( 'real today', 'quietpulse-analytics' )
		);

		$wp_admin_bar->add_node(
			array(
				'id'    => 'quietpulse',
				'title' => $title,
				'href'  => admin_url( 'admin.php?page=quietpulse' ),
				'meta'  => array(
					'title' => sprintf(
						/* translators: 1: real visitors today, 2: all visitors today */
						__( 'QuietPulse – %1$d real visitors today (%2$d all)', 'quietpulse-analytics' ),
						(int) $t['rv'],
						(int) $t['av']
					),
				),
			)
		);

		$rows = array(
			'quietpulse-ab-online' => array(
				'label' => __( 'Online now (5m)', 'quietpulse-analytics' ),
				'val'   => sprintf( '%d', $online ),
				'href'  => admin_url( 'admin.php?page=quietpulse-visitors&range=today&filter=all' ),
			),
			'quietpulse-ab-today' => array(
				'label' => __( 'Today', 'quietpulse-analytics' ),
				'val'   => sprintf( '%d real <span class="quietpulse-ab-dim">/ %d all</span>', (int) $t['rv'], (int) $t['av'] ),
				'href'  => admin_url( 'admin.php?page=quietpulse&range=today' ),
			),
			'quietpulse-ab-yesterday' => array(
				'label' => __( 'Yesterday', 'quietpulse-analytics' ),
				'val'   => sprintf( '%d real <span class="quietpulse-ab-dim">/ %d all</span>', (int) $y['rv'], (int) $y['av'] ),
				'href'  => admin_url( 'admin.php?page=quietpulse-visitors&filter=real' ),
			),
			'quietpulse-ab-7d' => array(
				'label' => __( 'Last 7 days', 'quietpulse-analytics' ),
				'val'   => sprintf( '%d real <span class="quietpulse-ab-dim">/ %d all</span>', (int) $w['rv'], (int) $w['av'] ),
				'href'  => admin_url( 'admin.php?page=quietpulse&range=7d' ),
			),
			'quietpulse-ab-30d' => array(
				'label' => __( 'Last 30 days', 'quietpulse-analytics' ),
				'val'   => sprintf( '%d real <span class="quietpulse-ab-dim">/ %d all</span>', (int) $m['rv'], (int) $m['av'] ),
				'href'  => admin_url( 'admin.php?page=quietpulse&range=30d' ),
			),
			'quietpulse-ab-source' => array(
				'label' => __( 'Top source (30d)', 'quietpulse-analytics' ),
				'val'   => esc_html( (string) $stats['top_source'] ),
				'href'  => admin_url( 'admin.php?page=quietpulse-sources&range=30d' ),
			),
			'quietpulse-ab-visitors' => array(
				'label' => __( 'Open Latest Real Visitors →', 'quietpulse-analytics' ),
				'val'   => '',
				'href'  => admin_url( 'admin.php?page=quietpulse-visitors&filter=real' ),
			),
		);

		foreach ( $rows as $id => $row ) {
			$item_html = '' !== $row['val']
				? '<span>' . esc_html( $row['label'] ) . '</span><span class="quietpulse-ab-val">' . wp_kses( $row['val'], array( 'span' => array( 'class' => array() ) ) ) . '</span>'
				: '<span>' . esc_html( $row['label'] ) . '</span>';

			$wp_admin_bar->add_node(
				array(
					'parent' => 'quietpulse',
					'id'     => $id,
					'title'  => $item_html,
					'href'   => $row['href'],
				)
			);
		}
	}
}
