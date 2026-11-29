<?php
/**
 * Plugin Name:       TLDers Domain Portfolio Manager
 * Plugin URI:        https://tlders.com/
 * Description:       Manage your domains: expiry dates from RDAP, renewal reminders, costs and value, CSV import/export and a dashboard widget.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Requires Plugins:  tlders-core
 * Author:            TLDers
 * License:           GPL-2.0-or-later
 * Text Domain:       tlders-domain-portfolio
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'tlders_core_loaded',
	static function (): void {
		if ( version_compare( TLDERS_CORE_VERSION, '0.2.0', '<' ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'TLDers Domain Portfolio Manager needs TLDers Core 0.2.0 or newer. Please update TLDers Core.', 'tlders-domain-portfolio' ) . '</p></div>';
				}
			);
			return;
		}
		require_once __DIR__ . '/src/Rdap.php';
		require_once __DIR__ . '/src/Portfolio.php';
		require_once __DIR__ . '/src/Module.php';
		( new TLDers\Portfolio\Module( __FILE__ ) )->boot();
	}
);

register_deactivation_hook(
	__FILE__,
	static function (): void {
		wp_clear_scheduled_hook( 'tlders_pf_daily' );
	}
);

add_action(
	'admin_notices',
	static function (): void {
		if ( ! did_action( 'tlders_core_loaded' ) && current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'TLDers Domain Portfolio Manager requires the TLDers Core plugin.', 'tlders-domain-portfolio' ) . '</p></div>';
		}
	}
);
