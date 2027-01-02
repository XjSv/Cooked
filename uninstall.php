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

// Whether a site that keeps its data still has to copy its part of the user meta that all sites shared before 2.0.
$cooked_shared_user_meta_needed = false;

// Removes the data of the current site if its settings ask for it. Returns 'deleted', 'kept' or 'unused' (Cooked was never set up).
$cooked_uninstall_site = static function () use ( &$cooked_shared_user_meta_needed ) {
	global $wpdb;

	$cooked_settings = get_option( 'cooked_settings' );
	$cooked_advanced = ( is_array( $cooked_settings ) && isset( $cooked_settings['advanced'] ) && is_array( $cooked_settings['advanced'] ) ) ? $cooked_settings['advanced'] : [];

	// Usage data: the ID and the consent never outlive the plugin.
	wp_clear_scheduled_hook( 'cooked_send_telemetry' );
	delete_option( 'cooked_telemetry' );
	delete_option( 'cooked_telemetry_prompt' );
	if ( is_array( $cooked_settings ) && ! empty( $cooked_settings['usage_data'] ) ) {
		$cooked_settings['usage_data'] = [];
		update_option( 'cooked_settings', $cooked_settings );
	}

	if ( ! in_array( 'delete_cooked_data_on_uninstall', $cooked_advanced, true ) ) {
		$cooked_stored_version = get_option( 'cooked_settings_version' );
		if ( false === $cooked_settings && false === $cooked_stored_version ) {
			return 'unused';
		}

		// The version is stored once the copy is done.
		if ( version_compare( (string) $cooked_stored_version, '2.0.0', '<' ) ) {
			$cooked_shared_user_meta_needed = true;
		}

		return 'kept';
	}

	// Delete all plugin options, except the settings (see the end of this file).
	$cooked_options = [
		'cooked_settings_saved',
		'cooked_version',
		'cooked_settings_version',
		'cooked_site_template',
		'cooked_units_dropdown',
		'cooked_template_switch',
		'cooked_modern_notice',
		'cooked_setup_wizard',
		'cooked_pro_settings_version',
		'cooked_delicious_recipes_imported',
		'cooked_wp_recipe_maker_imported',
		'cooked_related_version',
		'cooked_related_calculation_last',
		'cooked_pro_license_status',
		'cooked_pro_license_data',
		'cooked_pro_version',
		'cooked_pro_diet_terms_version',
		'cooked_pro_user_meta_cleanup',
		'cooked_pro_status_migration_tries',
		'cooked_pro_status_migration_unmoved',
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

		$wp_roles->remove_role( 'cooked_recipe_editor' );
	}

	$cooked_recipe_ids = get_posts(
		[
			'post_type'      => [ 'cp_recipe', 'cp_recipe_template' ],
			// 'any' skips the statuses that are excluded from searches, such as trash and auto-draft.
			'post_status'    => array_merge( [ 'any' ], array_values( get_post_stati( [ 'exclude_from_search' => true ] ) ) ),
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
	$cooked_taxonomies   = [ 'cp_recipe_category', 'cp_recipe_cuisine', 'cp_recipe_cooking_method', 'cp_recipe_diet', 'cp_recipe_tags' ];
	$cooked_placeholders = implode( ', ', array_fill( 0, count( $cooked_taxonomies ), '%s' ) );
	$cooked_taxonomy_sql = [
		"DELETE tr FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tt.taxonomy IN ($cooked_placeholders)",
		"DELETE tm FROM {$wpdb->termmeta} tm INNER JOIN {$wpdb->term_taxonomy} tt ON tm.term_id = tt.term_id WHERE tt.taxonomy IN ($cooked_placeholders)",
		"DELETE t FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id WHERE tt.taxonomy IN ($cooked_placeholders)",
		"DELETE FROM {$wpdb->term_taxonomy} WHERE taxonomy IN ($cooked_placeholders)",
	];
	foreach ( $cooked_taxonomy_sql as $cooked_sql ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- $cooked_sql holds only table names and %s placeholders.
		$wpdb->query( $wpdb->prepare( $cooked_sql, ...$cooked_taxonomies ) );
	}

	// Same key as Cooked_Users::meta_key(), which is not loaded here.
	$cooked_prefix = $wpdb->get_blog_prefix();
	if ( $cooked_prefix !== $wpdb->base_prefix ) {
		delete_metadata( 'user', 0, $cooked_prefix . 'cooked_user_meta', '', true );
	} elseif ( ! $cooked_shared_user_meta_needed ) {
		delete_metadata( 'user', 0, 'cooked_user_meta', '', true );
	}

	// Cooked Pro's own choice is deleted with the settings, so its uninstall could no longer follow it.
	if ( in_array( 'delete_data_on_uninstall', $cooked_advanced, true ) ) {
		foreach ( [ '_cooked_pro_shopping_list', '_cooked_pro_aisle_overrides', '_cooked_pro_meal_plan' ] as $cooked_pro_meta_key ) {
			delete_metadata( 'user', 0, $cooked_prefix . $cooked_pro_meta_key, '', true );
		}
	}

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

	return 'deleted';
};

if ( is_multisite() ) {
	$cooked_results = [];
	// The first site comes last: its user meta may still be needed by the others.
	$cooked_site_ids = get_sites(
		[
			'fields' => 'ids',
			'number' => 0,
			'order'  => 'DESC',
		]
	);
	foreach ( $cooked_site_ids as $cooked_site_id ) {
		if ( get_current_blog_id() !== (int) $cooked_site_id ) {
			delete_blog_option( $cooked_site_id, 'rewrite_rules' );
		}
		switch_to_blog( $cooked_site_id );
		$cooked_results[] = $cooked_uninstall_site();
		restore_current_blog();
	}
} else {
	$cooked_results = [ $cooked_uninstall_site() ];
}

// The dark mode preferences are shared by all sites.
if ( in_array( 'deleted', $cooked_results, true ) && ! in_array( 'kept', $cooked_results, true ) ) {
	delete_metadata( 'user', 0, 'cooked_admin_dark_mode', '', true );
	delete_metadata( 'user', 0, 'cooked_editor_dark_mode', '', true );
}
