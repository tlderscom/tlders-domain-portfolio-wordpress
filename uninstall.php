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
foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'tlders_domain' ) ) as $tlders_id ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	wp_delete_post( (int) $tlders_id, true );
}
delete_option( 'tlders_portfolio' );
// The taxonomy isn't registered while a plugin is being deleted, and WordPress won't list or delete its terms until it is.
register_taxonomy( 'tlders_domain_group', array() );
$tlders_terms = get_terms( array( 'taxonomy' => 'tlders_domain_group', 'hide_empty' => false, 'fields' => 'ids' ) );
foreach ( is_array( $tlders_terms ) ? $tlders_terms : array() as $tlders_t ) {
	wp_delete_term( (int) $tlders_t, 'tlders_domain_group' );
}
delete_option( 'tlders_domain_group' . '_children' );
