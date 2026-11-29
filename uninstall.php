<?php
/**
 * TLDers Domain Portfolio Manager uninstall.
 *
 * The daily job always stops. Domains, groups and settings are kept unless "Delete a TLDers plugin's data when the plugin is deleted" is ticked on the TLDers dashboard.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'tlders_pf_daily' );

if ( ! get_option( 'tlders_delete_data' ) ) {
	return;
}

global $wpdb;
foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'tlders_domain' ) ) as $id ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	wp_delete_post( (int) $id, true );
}
delete_option( 'tlders_portfolio' );
foreach ( get_terms( array( 'taxonomy' => 'tlders_domain_group', 'hide_empty' => false, 'fields' => 'ids' ) ) ?: array() as $t ) {
	wp_delete_term( (int) $t, 'tlders_domain_group' );
}
