<?php
/**
 * Removes what the plugin stored when it is deleted: the staging table, the
 * import in progress and its own records on posts and pictures. Imported
 * posts and pictures stay, because they are the user's content now.
 *
 * @package Ecreate_Blog_Importer
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the plugin's data from the current site.
 */
function ecbimp_uninstall_site() {
	global $wpdb;

	// Dropping the plugin's own staging table on uninstall. A table name cannot
	// be a placeholder, so the prefix is written straight into the query.
	$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}ecbimp_items`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery

	foreach ( array( '_ecbimp_batch', '_ecbimp_image_source', '_ecbimp_source', '_ecbimp_link' ) as $ecbimp_key ) {
		delete_metadata( 'post', 0, $ecbimp_key, '', true );
	}

	delete_option( 'ecbimp_batch' );
	delete_option( 'ecbimp_version' );
	delete_transient( 'ecbimp_more_plugins' );
}

if ( is_multisite() ) {
	$ecbimp_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $ecbimp_site_ids as $ecbimp_site_id ) {
		switch_to_blog( $ecbimp_site_id );
		ecbimp_uninstall_site();
		restore_current_blog();
	}
} else {
	ecbimp_uninstall_site();
}
