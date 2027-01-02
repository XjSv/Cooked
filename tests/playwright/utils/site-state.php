<?php
/**
 * Puts the site back as it was before an end-to-end run. Loaded with WP-CLI by site-state.ts.
 *
 * Cooked and Cooked Pro each have a copy of this file, and both use the same option.
 */

if ( ! defined( 'WP_CLI' ) ) {
	exit;
}

const E2E_STATE_OPTION = 'e2e_site_state';

/** The IDs of the accounts that belong to the tests: both the login and the email match. */
function e2e_test_account_ids( array $accounts ): array {
	$ids = [];
	foreach ( $accounts as $account ) {
		$user = get_user_by( 'login', $account['user'] );
		if ( $user && $user->user_email === $account['email'] ) {
			$ids[] = (int) $user->ID;
		}
	}
	return $ids;
}

function e2e_authored_posts( array $accounts ): array {
	global $wpdb;
	$ids = implode( ',', e2e_test_account_ids( $accounts ) );
	return $ids ? array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_author IN ($ids)" ) ) : [];
}

/** The stored values a run can change, by key: options, accounts and the pages the seed writes. */
function e2e_capture( array $user_ids, array $page_ids ): array {
	global $wpdb;
	$values = [];

	$options = $wpdb->get_results(
		"SELECT option_name, option_value, autoload FROM {$wpdb->options}
		WHERE ( option_name LIKE 'cooked\\_%' AND option_name NOT IN ( 'cooked_version', 'cooked_pro_version' ) )
		OR option_name IN ( 'show_on_front', 'page_on_front', 'permalink_structure', 'users_can_register' )",
		ARRAY_A
	);
	foreach ( $options as $option ) {
		$values[ 'option|' . $option['option_name'] ] = [ $option['option_value'], $option['autoload'] ];
	}

	foreach ( $user_ids as $id ) {
		$values[ "user|$id" ] = $wpdb->get_row( $wpdb->prepare( "SELECT user_pass, display_name FROM {$wpdb->users} WHERE ID = %d", $id ), ARRAY_A );
		$meta = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key <> 'session_tokens' ORDER BY umeta_id", $id ), ARRAY_A );
		foreach ( $meta as $row ) {
			$values[ "usermeta|$id|" . $row['meta_key'] ][] = $row['meta_value'];
		}
	}

	foreach ( $page_ids as $id ) {
		$values[ "page|$id" ] = $wpdb->get_row( $wpdb->prepare( "SELECT post_title, post_content, post_status, post_modified, post_modified_gmt FROM {$wpdb->posts} WHERE ID = %d", $id ), ARRAY_A );
	}

	return $values;
}

/** Writes one captured value without hooks or sanitizing. Null removes it. */
function e2e_put( string $key, $value ): void {
	global $wpdb;
	list( $type, $id, $name ) = array_pad( explode( '|', $key, 3 ), 3, '' );

	if ( 'option' === $type ) {
		$wpdb->delete( $wpdb->options, [ 'option_name' => $id ] );
		if ( null !== $value ) {
			$wpdb->insert( $wpdb->options, [ 'option_name' => $id, 'option_value' => $value[0], 'autoload' => $value[1] ] );
		}
		wp_cache_delete( $id, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	} elseif ( 'user' === $type && $value ) {
		$wpdb->update( $wpdb->users, $value, [ 'ID' => $id ] );
		clean_user_cache( (int) $id );
	} elseif ( 'usermeta' === $type ) {
		$wpdb->delete( $wpdb->usermeta, [ 'user_id' => $id, 'meta_key' => $name ] );
		foreach ( (array) $value as $meta_value ) {
			$wpdb->insert( $wpdb->usermeta, [ 'user_id' => $id, 'meta_key' => $name, 'meta_value' => $meta_value ] );
		}
		wp_cache_delete( (int) $id, 'user_meta' );
	} elseif ( 'page' === $type && $value ) {
		$wpdb->update( $wpdb->posts, $value, [ 'ID' => $id ] );
		clean_post_cache( (int) $id );
	}
}

/** Only the settings or page fields that still have the seed's value go back; later edits stay. */
function e2e_merge( array $before, array $seeded, array $current ): array {
	foreach ( array_keys( $before + $seeded ) as $key ) {
		$is_seeded = array_key_exists( $key, $seeded ) === array_key_exists( $key, $current ) && ( $seeded[ $key ] ?? null ) === ( $current[ $key ] ?? null );
		if ( ! $is_seeded ) {
			continue;
		}
		if ( array_key_exists( $key, $before ) ) {
			$current[ $key ] = $before[ $key ];
		} else {
			unset( $current[ $key ] );
		}
	}
	return $current;
}

function e2e_delete_created( array $state ): void {
	require_once ABSPATH . 'wp-admin/includes/admin.php';

	$authored = array_diff( e2e_authored_posts( $state['accounts'] ), $state['authored'] );
	foreach ( array_unique( array_merge( $state['created']['posts'], $authored ) ) as $id ) {
		wp_delete_post( $id, true );
	}

	foreach ( $state['created']['terms'] as list( $id, $taxonomy ) ) {
		// Cooked Pro registers only the taxonomies that are turned on.
		if ( ! taxonomy_exists( $taxonomy ) ) {
			register_taxonomy( $taxonomy, 'cp_recipe' );
		}
		if ( ! get_objects_in_term( $id, $taxonomy ) ) {
			wp_delete_term( $id, $taxonomy );
		}
	}

	foreach ( $state['created']['attributes'] as $id ) {
		if ( function_exists( 'wc_delete_attribute' ) ) {
			wc_delete_attribute( $id );
		}
	}

	foreach ( $state['created']['users'] as $id ) {
		is_multisite() ? wpmu_delete_user( $id ) : wp_delete_user( $id );
	}

	if ( $state['created']['plugins'] ) {
		deactivate_plugins( $state['created']['plugins'] );
	}
}

/** Saves what exists now. A record from a run that was killed is cleaned up first. */
function e2e_remember( array $accounts, array $page_slugs ): void {
	if ( get_option( E2E_STATE_OPTION ) ) {
		e2e_restore( true );
	}

	$user_ids = [];
	foreach ( $accounts as $account ) {
		$user = get_user_by( 'login', $account['user'] );
		if ( $user ) {
			$user_ids[] = (int) $user->ID;
		}
	}
	$page_ids = get_posts( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_name__in' => $page_slugs, 'fields' => 'ids', 'numberposts' => -1 ] );

	$state = [
		'accounts' => $accounts,
		'user_ids' => $user_ids,
		'page_ids' => $page_ids,
		'authored' => e2e_authored_posts( $accounts ),
		'before'   => e2e_capture( $user_ids, $page_ids ),
		'seeded'   => [],
		// The WP-CLI hooks in wp-cli.ts add to these lists.
		'created'  => [ 'posts' => [], 'terms' => [], 'attributes' => [], 'users' => [], 'plugins' => [] ],
	];
	if ( ! add_option( E2E_STATE_OPTION, $state, '', false ) ) {
		WP_CLI::error( 'Could not save the state of the site, so the tests must not change it.' );
	}
}

/** Saves the values the seed wrote, to tell them from later edits after a killed run. */
function e2e_seeded(): void {
	$state           = get_option( E2E_STATE_OPTION );
	$state['seeded'] = e2e_capture( $state['user_ids'], $state['page_ids'] );
	update_option( E2E_STATE_OPTION, $state, false );
}

/**
 * Removes what the run created and puts the saved values back.
 *
 * @param bool $killed The run was killed, so the site may have been edited since.
 */
function e2e_restore( bool $killed = false ): void {
	$state = get_option( E2E_STATE_OPTION );
	if ( ! $state ) {
		return;
	}

	$current = e2e_capture( $state['user_ids'], $state['page_ids'] );
	e2e_delete_created( $state );
	if ( ! $killed ) {
		// Deleting content can change options too.
		$current = e2e_capture( $state['user_ids'], $state['page_ids'] );
	}

	$kept = [];
	foreach ( array_keys( $state['before'] + $current ) as $key ) {
		$before = $state['before'][ $key ] ?? null;
		$now    = $current[ $key ] ?? null;
		$seeded = $state['seeded'][ $key ] ?? null;
		if ( $before === $now ) {
			continue;
		}
		if ( ! $killed || $now === $seeded ) {
			e2e_put( $key, $before );
		} elseif ( 'option|cooked_settings' === $key && $before && $now && $seeded ) {
			$merged = e2e_merge( ...array_map( 'maybe_unserialize', [ $before[0], $seeded[0], $now[0] ] ) );
			e2e_put( $key, [ serialize( $merged ), $now[1] ] );
			$kept[] = $key;
		} elseif ( 0 === strpos( $key, 'page|' ) && $before && $now && $seeded ) {
			e2e_put( $key, e2e_merge( $before, $seeded, $now ) );
			$kept[] = $key;
		} elseif ( 0 !== strpos( $key, 'usermeta|' ) ) {
			$kept[] = $key;
		}
	}

	delete_option( 'rewrite_rules' );
	delete_option( E2E_STATE_OPTION );

	if ( $kept ) {
		WP_CLI::log( 'An earlier run was killed. Changed since its setup, so not fully restored: ' . implode( ', ', $kept ) );
	}
}
