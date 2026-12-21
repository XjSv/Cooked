<?php
/**
 * Uninstall Cooked
 *
 * @package Cooked
 * @since 1.14.0
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

flush_rewrite_rules();

$cooked_settings = get_option( 'cooked_settings' );
$cooked_advanced = ( is_array( $cooked_settings ) && isset( $cooked_settings['advanced'] ) && is_array( $cooked_settings['advanced'] ) ) ? $cooked_settings['advanced'] : [];

if ( ! in_array( 'delete_cooked_data_on_uninstall', $cooked_advanced, true ) ) {
	return;
}

// Delete all plugin options, except the settings (see the end of this file).
$cooked_options = [
	'cooked_settings_saved',
	'cooked_version',
	'cooked_settings_version',
	'cooked_pro_settings_version',
	'cooked_delicious_recipes_imported',
	'cooked_wp_recipe_maker_imported',
	'cooked_related_version',
	'cooked_related_calculation_last',
	'cooked_pro_license_status',
	'cooked_pro_license_data',
	'cooked_pro_version',
	'cooked_use_php_sessions',
	'cooked_flush_rewrite_rules',
	'cooked_update_attempts',
	'cooked_update.lock',
];

foreach ( $cooked_options as $cooked_option ) {
	delete_option( $cooked_option );
}

// Delete transients.
delete_transient( 'cooked_classic_recipes' );
delete_transient( 'cooked_widget_recipes_list' );

// Clean up legacy related-recipes transients.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_cooked_%' OR option_name LIKE '_transient_timeout_cooked_%'" );

// Remove custom role and capabilities.
if ( class_exists( 'WP_Roles' ) ) {
	$wp_roles = new WP_Roles();

	$cooked_roles = [ 'subscriber', 'contributor', 'author', 'editor', 'cooked_recipe_editor', 'administrator' ];
	$cooked_caps  = [
		'edit_cooked_recipes',
		'edit_cooked_settings',
		'approve_cooked_recipes',
		'delete_cooked_recipes',
		'edit_cooked_default_template',
	];

	foreach ( $cooked_roles as $role ) {
		foreach ( $cooked_caps as $cooked_cap ) {
			$wp_roles->remove_cap( $role, $cooked_cap );
		}
	}

	remove_role( 'cooked_recipe_editor' );
}

$cooked_recipe_ids = get_posts(
	[
		'post_type'      => 'cp_recipe',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'nopaging'       => true,
	]
);
if ( is_array( $cooked_recipe_ids ) ) {
	foreach ( $cooked_recipe_ids as $cooked_recipe_id ) {
		wp_delete_post( (int) $cooked_recipe_id, true );
	}
}

// Taxonomies are not registered while the plugin is uninstalled.
$cooked_taxonomies    = [ 'cp_recipe_category', 'cp_recipe_cuisine', 'cp_recipe_cooking_method', 'cp_recipe_diet', 'cp_recipe_tags' ];
$cooked_placeholders  = implode( ', ', array_fill( 0, count( $cooked_taxonomies ), '%s' ) );
$cooked_taxonomy_sql  = [
	"DELETE tr FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tt.taxonomy IN ($cooked_placeholders)",
	"DELETE tm FROM {$wpdb->termmeta} tm INNER JOIN {$wpdb->term_taxonomy} tt ON tm.term_id = tt.term_id WHERE tt.taxonomy IN ($cooked_placeholders)",
	"DELETE t FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id WHERE tt.taxonomy IN ($cooked_placeholders)",
	"DELETE FROM {$wpdb->term_taxonomy} WHERE taxonomy IN ($cooked_placeholders)",
];
foreach ( $cooked_taxonomy_sql as $cooked_sql ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- $cooked_sql holds only table names and %s placeholders.
	$wpdb->query( $wpdb->prepare( $cooked_sql, ...$cooked_taxonomies ) );
}

delete_metadata( 'user', 0, 'cooked_user_meta', '', true );
delete_metadata( 'user', 0, 'cooked_admin_dark_mode', '', true );
delete_metadata( 'user', 0, 'cooked_editor_dark_mode', '', true );

$cooked_upload_dir = wp_upload_dir();
$cooked_dirs       = ( is_array( $cooked_upload_dir ) && ! empty( $cooked_upload_dir['basedir'] ) ) ? [ $cooked_upload_dir['basedir'] . '/cooked', $cooked_upload_dir['basedir'] . '/cooked-imports' ] : [];

foreach ( $cooked_dirs as $cooked_dir ) {
	if ( ! is_dir( $cooked_dir ) || ! is_readable( $cooked_dir ) ) {
		continue;
	}
	$cooked_it    = new RecursiveDirectoryIterator( $cooked_dir, RecursiveDirectoryIterator::SKIP_DOTS );
	$cooked_files = new RecursiveIteratorIterator( $cooked_it, RecursiveIteratorIterator::CHILD_FIRST, RecursiveIteratorIterator::CATCH_GET_CHILD );
	foreach ( $cooked_files as $cooked_file ) {
		if ( $cooked_file->isDir() ) {
			rmdir( $cooked_file->getRealPath() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		} else {
			wp_delete_file( $cooked_file->getRealPath() );
		}
	}
	rmdir( $cooked_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}

// Deleted last: they hold the choice to delete the data, so an interrupted uninstall can run again.
delete_option( 'cooked_settings' );
