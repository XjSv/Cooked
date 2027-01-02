<?php
/**
 * Plugin Updates and Data Migrations
 *
 * @package     Cooked_Updates
 * @subpackage  Cooked_Updates / Core
 * @since       1.11.2
 */

namespace Cooked\Admin;

use Cooked\Recipe\Templates;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Updates Class
 *
 * This class handles all version updates and data migrations for the Cooked plugin.
 * It follows WordPress best practices for plugin updates and ensures data integrity.
 *
 * @since 1.11.2
 */
class Updates {

    /**
     * Current plugin version.
     *
     * @var string
     */
    private static $current_version;

    /**
     * Previous plugin version.
     *
     * @var mixed
     */
    private static $previous_version;

    /**
     * Current pro plugin version.
     *
     * @var mixed
     */
    private static $current_pro_version;

    /**
     * Previous pro plugin version.
     *
     * @var mixed
     */
    private static $previous_pro_version;

    /**
     * Whether rewrite rules were already flushed this request.
     *
     * @var bool
     */
    private static $rewrite_rules_flushed = false;

    /**
     * Option holding the attempts at an update that has not completed yet.
     */
    const ATTEMPTS_OPTION = 'cooked_update_attempts';

    /**
     * Failed attempts before the admin notice is shown.
     */
    const ATTEMPTS_BEFORE_NOTICE = 3;

    /**
     * Times an update method is tried before it is left for the next version or a manual retry.
     */
    const MAX_TRIES = 5;

    /**
     * Name of the lock that lets one request run the updates at a time. Stored in the option "cooked_update.lock".
     */
    const LOCK_NAME = 'cooked_update';

    /**
     * Seconds after which a lock left by a request that stopped is ignored.
     */
    const LOCK_EXPIRY = 600;

    /**
     * Initialize the updates system
     */
    public function __construct() {
        // Hooks use the pre-2.0 class name so remove_action() calls keep matching.
        add_action( 'shutdown', [ 'Cooked_Updates', 'init' ] );
        add_action( 'admin_init', [ 'Cooked_Updates', 'maybe_backfill_settings' ] );
        add_action( 'init', [ 'Cooked_Updates', 'maybe_heal_rewrite_rules' ], 99 );
        add_action( 'admin_notices', [ 'Cooked_Updates', 'failed_updates_notice' ] );
        add_action( 'import_end', [ 'Cooked_Updates', 'move_imported_layouts' ] );
    }

    /**
     * Initialize the updates
     *
     * @return void
     */
    public static function init() {
        self::load_versions();

        // Only run updates if version has changed.
        if ( self::needs_update() ) {
            self::run_updates();
        }

        self::maybe_flush_queued_rewrite_rules();
    }

    /**
     * Let imported recipes from before 2.0 follow a template, as the update to 2.0.0 does.
     *
     * @since 2.0.0
     * @return void
     */
    public static function move_imported_layouts() {
        self::run_tool( 'move_recipe_layouts_to_templates' );
    }

    /**
     * Save default settings once, from the admin, without the cooked_get_settings filter.
     *
     * @return void
     */
    public static function maybe_backfill_settings() {
        if ( get_option( 'cooked_settings_saved', false ) ) {
            return;
        }

        $stored_settings = get_option( 'cooked_settings', false );

        if ( ! is_array( $stored_settings ) ) {
            update_option( 'cooked_settings', \Cooked_Settings::build_settings() );
        }

        update_option( 'cooked_settings_saved', true );
    }

    /**
     * Check if an update is needed
     *
     * @return bool True if update is needed
     */
    public static function needs_update() {
        // Check both versions.
        $cooked_version_compare     = version_compare( self::$previous_version, self::$current_version );
        $cooked_pro_version_compare = ( defined( 'COOKED_PRO_VERSION' ) && null !== self::$current_pro_version ) ? version_compare( self::$previous_pro_version, self::$current_pro_version ) : 0;

        // Update if either version has changed.
        if ( $cooked_version_compare < 0 || $cooked_pro_version_compare < 0 ) {
            return true;
        }

        return false;
    }

    /**
     * Run all necessary updates
     *
     * The stored versions only change once every update method succeeds. Until then the
     * methods that failed run again, at most hourly and up to MAX_TRIES times each, so they
     * must be safe to repeat.
     *
     * @return void
     */
    private static function run_updates() {
        if ( null === self::due_updates() ) {
            return;
        }

        if ( ! self::acquire_lock() ) {
            return;
        }

        try {
            // Checked again under the lock, because another request may have finished the updates meanwhile.
            self::load_versions();
            $due = self::needs_update() ? self::due_updates() : null;
            if ( null !== $due ) {
                self::run_due_updates( $due );
            }
        } finally {
            self::release_lock();
        }
    }

    /**
     * Get the attempts at the current update and the methods to run now.
     *
     * @return array{attempts: array{target: string, count: int, last: int, done: string[], tries: array<string, int>}, pending: string[], runnable: string[]}|null Null when nothing should run yet.
     */
    private static function due_updates() {
        $target   = self::$current_version . '|' . self::$current_pro_version;
        $attempts = self::get_attempts();
        if ( $target !== $attempts['target'] ) {
            // Methods that already succeeded stay done for the new release.
            $attempts = [
                'target' => $target,
                'count'  => 0,
                'last'   => 0,
                'done'   => $attempts['done'],
                'tries'  => [],
            ];
        }

        $pending  = array_diff( self::get_pending_methods(), $attempts['done'] );
        $runnable = self::methods_with_tries_left( $pending, $attempts );

        if ( ( $pending && ! $runnable ) || time() - $attempts['last'] < HOUR_IN_SECONDS ) {
            return null;
        }

        return [
            'attempts' => $attempts,
            'pending'  => $pending,
            'runnable' => $runnable,
        ];
    }

    /**
     * Filter out the update methods that were tried MAX_TRIES times.
     *
     * @param string[]                                                                                $methods  Update methods.
     * @param array{target: string, count: int, last: int, done: string[], tries: array<string, int>} $attempts Recorded attempts.
     * @return string[]
     */
    private static function methods_with_tries_left( $methods, $attempts ) {
        return array_filter(
            $methods,
            function ( $method ) use ( $attempts ) {
                return ( $attempts['tries'][ $method ] ?? 0 ) < self::MAX_TRIES;
            }
        );
    }

    /**
     * Run the methods that are due, and store the versions once every pending method has succeeded.
     *
     * @param array{attempts: array{target: string, count: int, last: int, done: string[], tries: array<string, int>}, pending: string[], runnable: string[]} $due Result of due_updates().
     * @return void
     */
    private static function run_due_updates( $due ) {
        // Store the previous version for logging.
        $old_version = self::$previous_version;

        $attempts = $due['attempts'];

        // Saved before running, so an attempt that ends in a fatal error or timeout also counts.
        ++$attempts['count'];
        $attempts['last'] = time();
        if ( ! update_option( self::ATTEMPTS_OPTION, $attempts, false ) ) {
            // Without a saved attempt, the updates would run again on every request.
            return;
        }

        // A network activation runs the activation hook on one site only.
        \Cooked_Post_Types::init_roles();

        // Run version-specific updates.
        $attempts = self::run_version_updates( $due['runnable'], $attempts );

        self::update_rewrite_rules();

        if ( array_diff( $due['pending'], $attempts['done'] ) ) {
            return;
        }

        // Update both version numbers.
        update_option( 'cooked_settings_version', self::$current_version );
        if ( defined( 'COOKED_PRO_VERSION' ) ) {
            update_option( 'cooked_pro_settings_version', self::$current_pro_version );
        }

        // The attempts stay until the versions are stored, so a failed write is retried hourly.
        self::load_versions();
        if ( self::needs_update() ) {
            return;
        }

        delete_option( self::ATTEMPTS_OPTION );

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( sprintf( 'Cooked: Updated from version %s to %s', $old_version, self::$current_version ) );
        }
    }

    /**
     * Take the update lock, and forget the cached options that another request may have changed.
     *
     * @return bool False when another request holds the lock.
     */
    private static function acquire_lock() {
        if ( ! class_exists( 'WP_Upgrader' ) ) {
            require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        }

        if ( ! \WP_Upgrader::create_lock( self::LOCK_NAME, self::LOCK_EXPIRY ) ) {
            return false;
        }

        wp_cache_delete( 'alloptions', 'options' );
        wp_cache_delete( 'notoptions', 'options' );
        wp_cache_delete( self::ATTEMPTS_OPTION, 'options' );

        return true;
    }

    /**
     * Release the update lock.
     *
     * @return void
     */
    private static function release_lock() {
        \WP_Upgrader::release_lock( self::LOCK_NAME );
    }

    /**
     * Read the plugin versions and the stored versions that the update compares.
     *
     * @return void
     */
    private static function load_versions() {
        self::$current_version      = COOKED_VERSION;
        self::$current_pro_version  = defined( 'COOKED_PRO_VERSION' ) ? COOKED_PRO_VERSION : null;
        self::$previous_version     = get_option( 'cooked_settings_version', '1.0.0' );
        self::$previous_pro_version = get_option( 'cooked_pro_settings_version', '1.0.0' );
    }

    /**
     * Shows an admin notice when an update keeps failing.
     *
     * @since 2.0.0
     * @return void
     */
    public static function failed_updates_notice() {
        if ( ! current_user_can( 'edit_cooked_settings' ) ) {
            return;
        }

        $attempts = self::get_attempts();
        if ( $attempts['count'] < self::ATTEMPTS_BEFORE_NOTICE ) {
            return;
        }

        self::load_versions();
        if ( ! self::needs_update() ) {
            return;
        }

        // A method that was not reached yet has no entry in the tries.
        $pending = array_diff( self::get_pending_methods(), $attempts['done'] );

        if ( ! $pending || self::methods_with_tries_left( $pending, $attempts ) ) {
            /* translators: %d: number of times each update method is tried. */
            $message = __( 'It tries again once an hour, up to %d times. If this message does not go away, check the PHP error log, then deactivate and activate Cooked to try again, or contact Cooked support.', 'cooked' );
        } else {
            /* translators: %d: number of times each update method is tried. */
            $message = __( 'It stopped after %d tries. Check the PHP error log, then deactivate and activate Cooked to try again, or contact Cooked support.', 'cooked' );
        }

        echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Cooked could not finish updating its data.', 'cooked' ) . '</strong> ';
        echo esc_html( sprintf( $message, self::MAX_TRIES ) ) . '</p></div>';
    }

    /**
     * Get the recorded attempts at the current update. Values of the wrong type are reset.
     *
     * @return array{target: string, count: int, last: int, done: string[], tries: array<string, int>}
     */
    private static function get_attempts() {
        $stored = get_option( self::ATTEMPTS_OPTION );
        $stored = is_array( $stored ) ? $stored : [];

        $done  = [];
        $tries = [];
        if ( isset( $stored['done'] ) && is_array( $stored['done'] ) ) {
            $done = array_values( array_filter( $stored['done'], 'is_string' ) );
        }
        if ( isset( $stored['tries'] ) && is_array( $stored['tries'] ) ) {
            foreach ( $stored['tries'] as $method => $count ) {
                if ( is_string( $method ) && is_numeric( $count ) ) {
                    $tries[ $method ] = (int) $count;
                }
            }
        }

        return [
            'target' => isset( $stored['target'] ) && is_string( $stored['target'] ) ? $stored['target'] : '',
            'count'  => isset( $stored['count'] ) && is_numeric( $stored['count'] ) ? (int) $stored['count'] : 0,
            'last'   => isset( $stored['last'] ) && is_numeric( $stored['last'] ) ? (int) $stored['last'] : 0,
            'done'   => $done,
            'tries'  => $tries,
        ];
    }

    /**
     * Whether Cooked never ran on this site: no stored version and no recipes in any status.
     *
     * @return bool
     */
    private static function is_new_site() {
        global $wpdb;

        if ( false !== get_option( 'cooked_settings_version' ) ) {
            return false;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only runs until the version is stored.
        $recipe_id = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s LIMIT 1", 'cp_recipe' ) );

        // A failed query also returns null, and must not skip the updates.
        return null === $recipe_id && ! $wpdb->last_error;
    }

    /**
     * Get the update methods added since the stored version. A new site has no old data to update.
     *
     * @return string[]
     */
    private static function get_pending_methods() {
        if ( self::is_new_site() ) {
            return [];
        }

        $methods = [];

        foreach ( self::get_version_updates() as $version => $update_methods ) {
            if ( version_compare( self::$previous_version, $version, '<' ) ) {
                foreach ( $update_methods as $method ) {
                    if ( is_callable( [ __CLASS__, $method ] ) ) {
                        $methods[ $method ] = $method;
                    }
                }
            }
        }

        return array_values( $methods );
    }

    /**
     * Run version-specific updates
     *
     * @param string[]                                                                                $methods  Update methods to run.
     * @param array{target: string, count: int, last: int, done: string[], tries: array<string, int>} $attempts Recorded attempts.
     * @return array{target: string, count: int, last: int, done: string[], tries: array<string, int>} The attempts, with the result of each method.
     */
    private static function run_version_updates( $methods, $attempts ) {
        foreach ( $methods as $method ) {
            $callback = [ __CLASS__, $method ];
            if ( ! is_callable( $callback ) ) {
                continue;
            }

            // Saved before running: a fatal error must not block the methods after this one forever.
            $attempts['tries'][ $method ] = ( $attempts['tries'][ $method ] ?? 0 ) + 1;
            update_option( self::ATTEMPTS_OPTION, $attempts, false );

            try {
                call_user_func( $callback );
                $attempts['done'][] = $method;
                update_option( self::ATTEMPTS_OPTION, $attempts, false );
            } catch ( \Throwable $e ) {
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                    error_log( sprintf( 'Cooked: Error running update method %s: %s', $method, $e->getMessage() ) );
                }
            }
        }

        return $attempts;
    }

    /**
     * Get list of tools that can be run on demand (for Tools page and WP-CLI).
     *
     * @return array<int, array{id: string, name: string, description: string}>
     */
    public static function get_runnable_tools() {
        $labels = [
            'update_rewrite_rules'                      => [
                'name'        => __( 'Flush rewrite rules', 'cooked' ),
                'description' => __( 'Refreshes permalink rules for recipe and profile URLs.', 'cooked' ),
            ],
            'fix_recipe_line_endings'                   => [
                'name'        => __( 'Fix recipe line endings', 'cooked' ),
                'description' => __( 'Normalizes line endings in recipe content for exporter/importer compatibility.', 'cooked' ),
            ],
            'purge_legacy_related_recipes_cache'        => [
                'name'        => __( 'Purge legacy related recipes cache', 'cooked' ),
                'description' => __( 'Removes old transients and options from the previous related-recipes cache.', 'cooked' ),
            ],
            'remove_recipes_from_cooked_user_meta'      => [
                'name'        => __( 'Remove recipes from user meta', 'cooked' ),
                'description' => __( 'Removes the legacy "recipes" key from all users\' cooked_user_meta.', 'cooked' ),
            ],
            'remove_session_keys_from_cooked_user_meta' => [
                'name'        => __( 'Remove session data from user meta', 'cooked' ),
                'description' => __( 'Removes fields copied from the user session into cooked_user_meta.', 'cooked' ),
            ],
            'move_recipe_layouts_to_templates'          => [
                'name'        => __( 'Move recipe layouts to templates', 'cooked' ),
                'description' => __( 'Lets recipes from before Cooked 2.0 follow a template. A layout that is not a template yet becomes one.', 'cooked' ),
            ],
            'restore_recipe_editor_caps'                => [
                'name'        => __( 'Repair the Recipe Editor role', 'cooked' ),
                'description' => __( 'Lets the Recipe Editor role edit recipes and posts again if it cannot.', 'cooked' ),
            ],
        ];

        $tools = [];
        foreach ( self::get_tool_methods() as $method ) {
            $tools[] = [
                'id'          => $method,
                'name'        => isset( $labels[ $method ]['name'] ) ? $labels[ $method ]['name'] : $method,
                'description' => isset( $labels[ $method ]['description'] ) ? $labels[ $method ]['description'] : '',
            ];
        }
        return $tools;
    }

    /**
     * Get the update methods that can also be run on demand.
     *
     * @return string[]
     */
    private static function get_tool_methods() {
        $tool_methods = [];
        foreach ( self::get_version_updates() as $methods ) {
            foreach ( $methods as $method ) {
                $tool_methods[ $method ] = $method;
            }
        }

        // Running this again later could bring back favorites that were removed since.
        unset( $tool_methods['copy_shared_user_meta_to_site'] );
        // This one could bring back a dropdown that was removed since.
        unset( $tool_methods['add_units_dropdown_to_layouts'] );
        // This one could bring back a rest time that was hidden since.
        unset( $tool_methods['show_rest_time'] );

        return array_values( $tool_methods );
    }

    /**
     * Run a single migration/tool by name (on demand). Used by Tools page and WP-CLI.
     *
     * @param string $tool_name Method name (must exist in get_tool_methods).
     * @return true|\WP_Error True on success, WP_Error on failure.
     */
    public static function run_tool( $tool_name ) {
        $tool_name = is_string( $tool_name ) ? trim( $tool_name ) : '';
        if ( '' === $tool_name ) {
            return new \WP_Error( 'cooked_tool_empty', __( 'Tool name is required.', 'cooked' ) );
        }

        if ( ! in_array( $tool_name, self::get_tool_methods(), true ) ) {
            /* translators: %s: site health tool name */
            return new \WP_Error( 'cooked_tool_invalid', sprintf( __( 'Unknown tool: %s.', 'cooked' ), $tool_name ) );
        }
        $callback = [ __CLASS__, $tool_name ];
        if ( ! is_callable( $callback ) ) {
            /* translators: %s: PHP method name */
            return new \WP_Error( 'cooked_tool_missing', sprintf( __( 'Tool method %s does not exist.', 'cooked' ), $tool_name ) );
        }

        if ( ! self::acquire_lock() ) {
            return new \WP_Error( 'cooked_tool_locked', __( 'Cooked is updating its data or running another tool. Try again in a few minutes.', 'cooked' ) );
        }

        try {
            call_user_func( $callback );

            // An unfinished update does not need to run this method again.
            if ( get_option( self::ATTEMPTS_OPTION ) ) {
                self::load_versions();
                $attempts = self::get_attempts();
                $pending  = array_diff( self::get_pending_methods(), $attempts['done'] );
                if ( in_array( $tool_name, $pending, true ) ) {
                    $attempts['done'][] = $tool_name;
                    if ( 1 === count( $pending ) ) {
                        // Nothing is left to run, so the next request can store the versions.
                        $attempts['last'] = 0;
                    }
                    update_option( self::ATTEMPTS_OPTION, $attempts, false );
                }
            }
        } catch ( \Throwable $e ) {
            return new \WP_Error( 'cooked_tool_error', $e->getMessage() );
        } finally {
            self::release_lock();
        }

        return true;
    }

    /**
     * Define version-specific updates
     *
     * @return array<string, string[]> Update method names, keyed by the version that added them.
     */
    private static function get_version_updates() {
        return apply_filters(
            'cooked_version_updates',
            [
				'1.9.0'  => [
					'update_rewrite_rules',
				],
				'1.9.1'  => [
					'update_rewrite_rules',
				],
				'1.9.2'  => [
					'update_rewrite_rules',
				],
				'1.9.4'  => [
					'update_rewrite_rules',
				],
				'1.9.5'  => [
					'update_rewrite_rules',
				],
				'1.11.2' => [
					'fix_recipe_line_endings',
					'update_rewrite_rules',
				],
				'1.13.0' => [
					'purge_legacy_related_recipes_cache',
					'remove_recipes_from_cooked_user_meta',
				],
				'1.17.0' => [
					'remove_session_keys_from_cooked_user_meta',
				],
				'2.0.0'  => [
					'copy_shared_user_meta_to_site',
					'move_recipe_layouts_to_templates',
					'add_units_dropdown_to_layouts',
					'show_rest_time',
					'restore_recipe_editor_caps',
				],
			]
        );
    }

    /**
     * Fix line endings in existing recipes to prevent WordPress exporter/importer issues
     *
     * @since 1.11.2
     * @throws \RuntimeException When a recipe could not be saved.
     * @return void
     */
    private static function fix_recipe_line_endings() {
        // Get all recipe posts.
        $recipes = get_posts(
            [
				'post_type'      => 'cp_recipe',
				'posts_per_page' => -1,
				'post_status'    => 'any',
				'fields'         => 'ids',
			]
        );

        if ( empty( $recipes ) ) {
            return;
        }

        $updated_count   = 0;
        $failed_count    = 0;
        $cache_suspended = wp_suspend_cache_addition();
        wp_suspend_cache_addition( true );

        try {
            foreach ( $recipes as $recipe_id ) {
                $recipe_settings = get_post_meta( $recipe_id, '_recipe_settings', true );

                if ( empty( $recipe_settings ) ) {
                    continue;
                }

                $needs_update = false;

                // Fix content field.
                if ( isset( $recipe_settings['content'] ) ) {
                    $original_content           = $recipe_settings['content'];
                    $recipe_settings['content'] = str_replace( [ "\r\n", "\r" ], "\n", $recipe_settings['content'] );
                    if ( $original_content !== $recipe_settings['content'] ) {
                        $needs_update = true;
                    }
                }

                // Fix excerpt field.
                if ( isset( $recipe_settings['excerpt'] ) ) {
                    $original_excerpt           = $recipe_settings['excerpt'];
                    $recipe_settings['excerpt'] = str_replace( [ "\r\n", "\r" ], "\n", $recipe_settings['excerpt'] );
                    if ( $original_excerpt !== $recipe_settings['excerpt'] ) {
                        $needs_update = true;
                    }
                }

                // Fix notes field.
                if ( isset( $recipe_settings['notes'] ) ) {
                    $original_notes           = $recipe_settings['notes'];
                    $recipe_settings['notes'] = str_replace( [ "\r\n", "\r" ], "\n", $recipe_settings['notes'] );
                    if ( $original_notes !== $recipe_settings['notes'] ) {
                        $needs_update = true;
                    }
                }

                // Fix directions content.
                if ( isset( $recipe_settings['directions'] ) && is_array( $recipe_settings['directions'] ) ) {
                    foreach ( $recipe_settings['directions'] as $key => $direction ) {
                        if ( isset( $direction['content'] ) ) {
                            $original_direction_content                       = $direction['content'];
                            $recipe_settings['directions'][ $key ]['content'] = str_replace( [ "\r\n", "\r" ], "\n", $direction['content'] );
                            if ( $original_direction_content !== $recipe_settings['directions'][ $key ]['content'] ) {
                                $needs_update = true;
                            }
                        }
                    }
                }

                // Update the recipe if changes were made.
                if ( $needs_update ) {
                    if ( update_post_meta( $recipe_id, '_recipe_settings', wp_slash( $recipe_settings ) ) ) {
                        ++$updated_count;
                    } else {
                        ++$failed_count;
                    }
                }
            }
        } finally {
            wp_suspend_cache_addition( $cache_suspended );
        }

        // Log the update if any recipes were modified.
        if ( $updated_count > 0 && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( sprintf( 'Cooked: Fixed line endings in %d recipes for WordPress exporter/importer compatibility.', $updated_count ) );
        }

        if ( $failed_count > 0 ) {
            throw new \RuntimeException( sprintf( 'Could not save %d recipe(s).', (int) $failed_count ) );
        }
    }

    /**
     * Purge legacy related-recipes transients and options (cache and pre-calculation data).
     * One-time cleanup when moving to on-demand related recipes with no cache.
     *
     * @since 1.13.0
     * @return void
     */
    private static function purge_legacy_related_recipes_cache() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup.
        $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_cooked_related_%' OR option_name LIKE '_transient_timeout_cooked_related_%'" );
        delete_option( 'cooked_related_version' );
        delete_option( 'cooked_related_calculation_last' );

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( 'Cooked: Purged legacy related-recipes cache and options.' );
        }
    }

    /**
     * Remove legacy 'recipes' key from cooked_user_meta for all users.
     * Recipes must not be stored in user meta.
     *
     * @since 1.13.0
     * @throws \RuntimeException When a user could not be saved.
     * @return void
     */
    private static function remove_recipes_from_cooked_user_meta() {
        $user_ids = get_users(
            [
				'meta_key' => 'cooked_user_meta', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-off upgrade routine.
				'fields'   => 'ID',
			]
        );

        if ( empty( $user_ids ) ) {
            return;
        }

        $updated_count = 0;
        $failed_count  = 0;

        foreach ( $user_ids as $user_id ) {
            $user_id = (int) $user_id;
            $meta    = get_user_meta( $user_id, 'cooked_user_meta', true );

            if ( ! is_array( $meta ) || ! isset( $meta['recipes'] ) ) {
                continue;
            }

            unset( $meta['recipes'] );
            if ( update_user_meta( $user_id, 'cooked_user_meta', $meta ) ) {
                ++$updated_count;
            } else {
                ++$failed_count;
            }
        }

        if ( $updated_count > 0 && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( sprintf( 'Cooked: Removed legacy recipes key from %d user(s) cooked_user_meta.', $updated_count ) );
        }

        if ( $failed_count > 0 ) {
            throw new \RuntimeException( sprintf( 'Could not save %d user(s).', (int) $failed_count ) );
        }
    }

    /**
     * Remove session fields previously written into cooked_user_meta.
     *
     * @since 1.17.0
     * @throws \RuntimeException When a user could not be saved.
     * @return void
     */
    private static function remove_session_keys_from_cooked_user_meta() {
        $user_ids = get_users(
            [
				'meta_key' => 'cooked_user_meta', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-off upgrade routine.
				'fields'   => 'ID',
			]
        );

        if ( empty( $user_ids ) ) {
            return;
        }

        $session_keys  = \Cooked_Users::session_meta_keys();
        $updated_count = 0;
        $failed_count  = 0;

        foreach ( $user_ids as $user_id ) {
            $user_id = (int) $user_id;
            $meta    = get_user_meta( $user_id, 'cooked_user_meta', true );

            if ( ! is_array( $meta ) || ! array_intersect( $session_keys, array_keys( $meta ) ) ) {
                continue;
            }

            if ( update_user_meta( $user_id, 'cooked_user_meta', array_diff_key( $meta, array_flip( $session_keys ) ) ) ) {
                ++$updated_count;
            } else {
                ++$failed_count;
            }
        }

        if ( $updated_count > 0 && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( sprintf( 'Cooked: Removed session fields from %d user(s) cooked_user_meta.', $updated_count ) );
        }

        if ( $failed_count > 0 ) {
            throw new \RuntimeException( sprintf( 'Could not save %d user(s).', (int) $failed_count ) );
        }
    }

    /**
     * Copy each user's favorites and profile photo from the row that all sites of a network shared.
     *
     * Only data that belongs to the current site is copied. The shared row stays, because the first site uses it.
     *
     * @since 2.0.0
     * @throws \RuntimeException When a user could not be saved.
     * @return void
     */
    private static function copy_shared_user_meta_to_site() {
        global $wpdb;

        $meta_key = \Cooked_Users::meta_key();
        if ( 'cooked_user_meta' === $meta_key ) {
            return;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off upgrade routine.
        $recipes = array_flip( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'cp_recipe' ) ) );
        self::throw_on_database_error();

        $batch_size   = 500;
        $last_id      = 0;
        $failed_count = 0;

        do {
            // Read directly, because get_users() leaves out people who are not members of this site.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off upgrade routine.
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT umeta_id, user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s AND umeta_id > %d ORDER BY umeta_id LIMIT %d", 'cooked_user_meta', $last_id, $batch_size ) );
            self::throw_on_database_error();

            foreach ( $rows as $row ) {
                $last_id = (int) $row->umeta_id;

                if ( ! self::copy_shared_user_meta( (int) $row->user_id, maybe_unserialize( $row->meta_value ), $meta_key, $recipes ) ) {
                    ++$failed_count;
                }
            }

            $row_count = count( $rows );
        } while ( $row_count === $batch_size );

        if ( $failed_count > 0 ) {
            throw new \RuntimeException( sprintf( 'Could not save %d user(s).', (int) $failed_count ) );
        }
    }

    /**
     * Stop an update method when its last query failed, so that it is tried again.
     *
     * @since 2.0.0
     * @throws \RuntimeException When the last query failed.
     * @return void
     */
    private static function throw_on_database_error() {
        global $wpdb;

        if ( $wpdb->last_error ) {
            throw new \RuntimeException( 'Could not read from the database.' );
        }
    }

    /**
     * Add one user's shared data to what is already saved for the current site.
     *
     * @since 2.0.0
     * @param int             $user_id  User ID.
     * @param mixed           $shared   The shared user meta.
     * @param string          $meta_key The current site's user meta key.
     * @param array<int, int> $recipes  The current site's recipes, keyed by ID.
     * @return bool False when the data could not be saved.
     */
    private static function copy_shared_user_meta( $user_id, $shared, $meta_key, $recipes ) {
        if ( ! is_array( $shared ) ) {
            return true;
        }

        $favorites = isset( $shared['favorites'] ) && is_array( $shared['favorites'] ) ? array_map( 'absint', $shared['favorites'] ) : [];
        $favorites = array_filter(
            $favorites,
            function ( $recipe_id ) use ( $recipes ) {
                return isset( $recipes[ $recipe_id ] );
            }
        );

        $photo_id = isset( $shared['profile_photo_id'] ) && is_numeric( $shared['profile_photo_id'] ) ? (int) $shared['profile_photo_id'] : 0;
        if ( $photo_id && ! \Cooked_Users::is_profile_photo_of( $photo_id, $user_id ) ) {
            $photo_id = 0;
        }

        if ( ! $favorites && ! $photo_id ) {
            return true;
        }

        $stored = get_user_meta( $user_id, $meta_key, true );
        $stored = is_array( $stored ) ? $stored : [];
        $meta   = $stored;

        $site_favorites = isset( $stored['favorites'] ) && is_array( $stored['favorites'] ) ? array_map( 'absint', $stored['favorites'] ) : [];
        if ( array_diff( $favorites, $site_favorites ) ) {
            $meta['favorites'] = array_values( array_unique( array_merge( $favorites, $site_favorites ) ) );
        }

        // A photo removed on this site is stored as false and stays removed.
        if ( $photo_id && ! isset( $stored['profile_photo_id'] ) ) {
            $meta['profile_photo_id'] = $photo_id;
        }

        return $meta === $stored || (bool) update_user_meta( $user_id, $meta_key, $meta );
    }

    /**
     * Let the Recipe Editor role edit recipes again.
     *
     * @since 2.0.0
     * @return void
     */
    private static function restore_recipe_editor_caps() {
        \Cooked_Roles::restore_post_caps();
    }

    /**
     * Let every recipe that has only its own layout follow a template with that layout.
     *
     * The layout stays stored with the recipe. A new template also shows the rest time, and the units
     * dropdown on a site that keeps it. Recipes that already have a template, or were customized, are
     * left alone.
     *
     * @since 2.0.0
     * @throws \RuntimeException When a template or a recipe could not be saved.
     * @return void
     */
    private static function move_recipe_layouts_to_templates() {
        $templates = self::templates_by_layout();
        self::set_site_template( $templates );

        list( $layouts, $without_layout ) = self::recipes_by_layout();
        $failed_count                     = self::set_recipe_template( $without_layout, Templates::site_template()['key'] );

        // The built-in templates are left out: recipes from before 2.0 get templates of their own.
        $saved  = self::templates_by_layout( true );
        $names  = Templates::names();
        $number = 0;
        foreach ( $layouts as $comparable => $layout ) {
            $content = Templates::with_rest_time( $layout['content'] );
            if ( get_option( Templates::UNITS_OPTION ) ) {
                $content = Templates::with_units_dropdown( $content );
            }
            $updated = self::comparable_layout( $content );

            if ( '' === (string) $comparable ) {
                // An empty layout shows nothing, and following a template would change that.
                $key = Templates::CUSTOM;
            } elseif ( isset( $templates[ $comparable ] ) ) {
                $key = $templates[ $comparable ];
            } elseif ( isset( $saved[ $updated ] ) ) {
                $key = $saved[ $updated ];
            } else {
                if ( 1 === count( $layout['recipes'] ) ) {
                    $name = TemplatesScreen::clean_name( get_post_field( 'post_title', $layout['recipes'][0], 'raw' ) );
                } else {
                    do {
                        /* translators: %d: number that tells apart the templates made from existing recipe layouts. */
                        $name = sprintf( __( 'Layout %d', 'cooked' ), ++$number );
                    } while ( in_array( $name, $names, true ) );
                }
                $key = self::add_template( $name, $content );
            }

            $failed_count += self::set_recipe_template( $layout['recipes'], $key );
        }

        if ( $failed_count > 0 ) {
            throw new \RuntimeException( sprintf( 'Could not save %d recipe(s).', (int) $failed_count ) );
        }
    }

    /**
     * Keep the units dropdown on sites that had the "Measurement System Switcher" setting on. The
     * servings item of [cooked-info] printed it before 2.0, unless servings were hidden on the whole
     * site; now it is an item of its own.
     *
     * @since 2.0.0
     * @throws \RuntimeException When a template or a recipe could not be saved.
     * @return void
     */
    private static function add_units_dropdown_to_layouts() {
        $settings = get_option( 'cooked_settings' );
        if ( ! is_array( $settings ) || ! in_array( 'enable_measurement_switcher', (array) ( $settings['advanced'] ?? [] ), true ) ) {
            return;
        }

        $shown = $settings['recipe_info_display_options'] ?? null;
        if ( is_array( $shown ) && ! in_array( 'servings', $shown, true ) ) {
            return;
        }

        self::change_layouts( [ Templates::class, 'with_units_dropdown' ] );

        if ( ! get_option( Templates::UNITS_OPTION ) && ! update_option( Templates::UNITS_OPTION, '1' ) ) {
            throw new \RuntimeException( 'Could not save the units dropdown option.' );
        }
    }

    /**
     * Show the rest time, which is new in 2.0, next to the prep and cook time. Layouts from before 2.0
     * list their times one by one, and saved settings have no toggle for it yet.
     *
     * @since 2.0.0
     * @throws \RuntimeException When a template, a recipe or the settings could not be saved.
     * @return void
     */
    private static function show_rest_time() {
        self::change_layouts( [ Templates::class, 'with_rest_time' ] );

        $settings = get_option( 'cooked_settings' );
        $shown    = is_array( $settings ) ? $settings['recipe_info_display_options'] ?? null : null;
        // Without a saved list, the defaults apply. A site that hides both other times hides this one too.
        if ( ! is_array( $shown ) || in_array( 'timing_rest', $shown, true ) || ! array_intersect( [ 'timing_prep', 'timing_cook' ], $shown ) ) {
            return;
        }

        $settings['recipe_info_display_options'][] = 'timing_rest';
        if ( ! update_option( 'cooked_settings', $settings ) ) {
            throw new \RuntimeException( 'Could not save the rest time toggle.' );
        }
    }

    /**
     * Change the layout of every saved template and of every recipe with its own layout.
     *
     * @since 2.0.0
     * @param callable(string): string $change Returns the new layout.
     * @throws \RuntimeException When a template or a recipe could not be saved.
     * @return void
     */
    private static function change_layouts( $change ) {
        // Every layout has to be a template first. Does nothing when that update is done.
        self::move_recipe_layouts_to_templates();

        $failed_count = 0;
        foreach ( Templates::names() as $key => $name ) {
            $key      = (string) $key;
            $template = Templates::is_saved( $key ) ? Templates::get( $key ) : null;
            $layout   = $template ? $change( $template['content'] ) : '';
            if ( $template && $layout !== $template['content'] && false === Templates::save( $name, $layout, $key ) ) {
                ++$failed_count;
            }
        }

        foreach ( Templates::recipe_ids( Templates::CUSTOM ) as $recipe_id ) {
            $recipe_settings = get_post_meta( (int) $recipe_id, '_recipe_settings', true );
            if ( ! is_array( $recipe_settings ) || ! isset( $recipe_settings['content'] ) || ! is_string( $recipe_settings['content'] ) ) {
                continue;
            }

            $layout = $change( $recipe_settings['content'] );
            if ( $layout !== $recipe_settings['content'] ) {
                $recipe_settings['content'] = $layout;
                if ( ! update_post_meta( (int) $recipe_id, '_recipe_settings', wp_slash( $recipe_settings ) ) ) {
                    ++$failed_count;
                }
            }
        }
        self::throw_on_database_error();

        if ( $failed_count > 0 ) {
            throw new \RuntimeException( sprintf( 'Could not save %d layout(s).', (int) $failed_count ) );
        }
    }

    /**
     * Choose the site template of a site from before 2.0 that has none: its saved default layout, or Classic.
     *
     * @since 2.0.0
     * @param array<string|int, string> $templates Template keys by comparable layout. A new template is added.
     * @throws \RuntimeException When the template or the option could not be saved.
     * @return void
     */
    private static function set_site_template( &$templates ) {
        // A site that started with 2.0 keeps Templates::FALLBACK.
        if ( false !== get_option( Templates::SITE_OPTION ) || version_compare( get_option( 'cooked_settings_version', '1.0.0' ), '2.0.0', '>=' ) ) {
            return;
        }

        $key      = 'classic';
        $settings = get_option( 'cooked_settings' );
        if ( is_array( $settings ) && isset( $settings['default_content'] ) && is_string( $settings['default_content'] ) ) {
            $layout     = wp_kses_post( wp_unslash( $settings['default_content'] ) );
            $comparable = self::comparable_layout( $layout );
            if ( '' !== $comparable ) {
                $key                      = $templates[ $comparable ] ?? self::add_template( __( 'My default', 'cooked' ), $layout );
                $templates[ $comparable ] = $key;
            }
        }

        if ( ! update_option( Templates::SITE_OPTION, $key ) ) {
            throw new \RuntimeException( 'Could not save the site template.' );
        }
    }

    /**
     * Get the existing templates by layout. The first of several with the same layout wins, so the built-in ones come first.
     *
     * @since 2.0.0
     * @param bool $saved_only Leave out the built-in templates.
     * @return array<string|int, string> Template keys by comparable layout.
     */
    private static function templates_by_layout( $saved_only = false ) {
        $templates = [];
        foreach ( array_keys( Templates::names() ) as $key ) {
            if ( $saved_only && ! Templates::is_saved( (string) $key ) ) {
                continue;
            }

            $template = Templates::get( (string) $key );
            if ( $template ) {
                $templates += [ self::comparable_layout( $template['content'] ) => $template['key'] ];
            }
        }

        return $templates;
    }

    /**
     * Get the recipes that have no template yet, grouped by layout, the most used layout first.
     *
     * Recipes without any settings are left out: Cooked Classic recipes that were never converted
     * would lose their description and notes.
     *
     * @since 2.0.0
     * @throws \RuntimeException When the recipes could not be read.
     * @return array{0: array<string|int, array{content: string, recipes: int[]}>, 1: int[]} Layouts by comparable layout, and the recipes without one.
     */
    private static function recipes_by_layout() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off upgrade routine. Includes every status and language.
        $recipe_ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = %s AND m.meta_id IS NULL ORDER BY p.ID", Templates::META_KEY, 'cp_recipe' ) );
        self::throw_on_database_error();

        $stored          = [];
        $without_layout  = [];
        $cache_suspended = wp_suspend_cache_addition();
        wp_suspend_cache_addition( true );

        try {
            foreach ( $recipe_ids as $recipe_id ) {
                $settings = get_post_meta( (int) $recipe_id, '_recipe_settings', true );

                if ( ! is_array( $settings ) || ! $settings ) {
                    continue;
                }

                if ( isset( $settings['content'] ) && is_string( $settings['content'] ) ) {
                    $stored[ $settings['content'] ][] = (int) $recipe_id;
                } else {
                    $without_layout[] = (int) $recipe_id;
                }
            }
        } finally {
            wp_suspend_cache_addition( $cache_suspended );
        }

        // Before merging too, so the most used variant of a layout becomes the template.
        uasort( $stored, [ __CLASS__, 'compare_usage' ] );

        $recipes  = [];
        $contents = [];
        foreach ( $stored as $content => $ids ) {
            // Recipe pages and saved templates are filtered the same way.
            $content                = wp_kses_post( (string) $content );
            $comparable             = self::comparable_layout( $content );
            $contents              += [ $comparable => $content ];
            $recipes[ $comparable ] = array_merge( $recipes[ $comparable ] ?? [], $ids );
        }
        uasort( $recipes, [ __CLASS__, 'compare_usage' ] );

        $layouts = [];
        foreach ( $recipes as $comparable => $ids ) {
            $layouts[ $comparable ] = [
                'content' => $contents[ $comparable ],
                'recipes' => $ids,
            ];
        }

        return [ $layouts, $without_layout ];
    }

    /**
     * Sort lists of recipes: the longest first, then the one with the oldest recipe.
     *
     * @since 2.0.0
     * @param int[] $a Recipe IDs.
     * @param int[] $b Recipe IDs.
     * @return int
     */
    private static function compare_usage( $a, $b ) {
        return [ count( $b ), $a[0] ] <=> [ count( $a ), $b[0] ];
    }

    /**
     * Reduce a layout to what makes it different from others. The editor changes line endings,
     * whitespace between tags and paragraph tags by itself.
     *
     * @since 2.0.0
     * @param string $layout Layout.
     * @return string
     */
    private static function comparable_layout( $layout ) {
        $replacements = [
            '/\r\n?/'                  => "\n",
            '#\s*</?p>\s*#'            => "\n\n",
            '/(?<=[>\]])\s+(?=[<\[])/' => '',
            '/\s*\n\s*\n\s*/'          => "\n\n",
            '/[ \t]+/'                 => ' ',
        ];

        return trim( (string) preg_replace( array_keys( $replacements ), $replacements, $layout ) );
    }

    /**
     * Add a template, or stop the update method so that it is tried again.
     *
     * @since 2.0.0
     * @param string $name   Template name.
     * @param string $layout Layout.
     * @throws \RuntimeException When the template could not be saved.
     * @return string The template's key.
     */
    private static function add_template( $name, $layout ) {
        $key = Templates::save( $name, $layout );
        if ( false === $key ) {
            throw new \RuntimeException( 'Could not save a template.' );
        }

        return $key;
    }

    /**
     * Set the template of recipes that have none.
     *
     * @since 2.0.0
     * @param int[]  $recipe_ids Recipe IDs.
     * @param string $key        Template key, or Templates::CUSTOM.
     * @return int Number of recipes that could not be saved.
     */
    private static function set_recipe_template( $recipe_ids, $key ) {
        $failed_count = 0;
        foreach ( $recipe_ids as $recipe_id ) {
            if ( ! add_post_meta( $recipe_id, Templates::META_KEY, $key, true ) ) {
                ++$failed_count;
            }
        }

        return $failed_count;
    }

    /**
     * Soft-flush rewrite rules when any rule registered this request is missing
     * from the stored rewrite_rules option.
     *
     * @since 1.16.0
     * @return void
     */
    public static function maybe_heal_rewrite_rules() {
        if ( self::registered_rewrite_rules_missing() ) {
            self::update_rewrite_rules();
        }
    }

    /**
     * Queue a one-shot rewrite flush when registered rewrite rules are missing
     * from the stored rewrite_rules option.
     *
     * @since 1.16.0
     * @return void
     */
    public static function maybe_queue_rewrite_flush() {
        if ( self::registered_rewrite_rules_missing() ) {
            update_option( 'cooked_flush_rewrite_rules', '1' );
        }
    }

    /**
     * Whether the stored rewrite_rules option is missing any rewrite rule
     * registered this request via add_rewrite_rule().
     *
     * @since 1.16.0
     * @return bool
     */
    public static function registered_rewrite_rules_missing() {
        if ( function_exists( 'wp_installing' ) && wp_installing() ) {
            return false;
        }

        if ( ! get_option( 'permalink_structure' ) ) {
            return false;
        }

        $registered = self::registered_extra_rewrite_rules();
        if ( empty( $registered ) ) {
            return false;
        }

        $stored = get_option( 'rewrite_rules' );
        if ( ! is_array( $stored ) || empty( $stored ) ) {
            return true;
        }

        foreach ( $registered as $regex => $query ) {
            if ( array_key_exists( $regex, $stored ) ) {
                continue;
            }

            if ( is_string( $query ) && in_array( $query, $stored, true ) ) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * Rewrite rules added this request with add_rewrite_rule().
     *
     * @since 1.16.0
     * @return array<string, string> Rewrite regexes and their queries.
     */
    private static function registered_extra_rewrite_rules() {
        global $wp_rewrite;

        if ( ! is_object( $wp_rewrite ) ) {
            return [];
        }

        $rules = [];

        if ( ! empty( $wp_rewrite->extra_rules_top ) && is_array( $wp_rewrite->extra_rules_top ) ) {
            $rules = $wp_rewrite->extra_rules_top;
        }

        if ( ! empty( $wp_rewrite->extra_rules ) && is_array( $wp_rewrite->extra_rules ) ) {
            $rules = array_merge( $rules, $wp_rewrite->extra_rules );
        }

        return $rules;
    }

    /**
     * Soft-flush rewrite rules when a previous request queued it.
     *
     * @since 1.16.0
     * @return void
     */
    public static function maybe_flush_queued_rewrite_rules() {
        if ( ! get_option( 'cooked_flush_rewrite_rules' ) ) {
            return;
        }

        self::update_rewrite_rules();
        delete_option( 'cooked_flush_rewrite_rules' );
    }

    /**
     * Reset per-request flush state. Used by tests.
     *
     * @since 1.16.0
     * @return void
     */
    public static function reset_rewrite_flush_state() {
        self::$rewrite_rules_flushed = false;
    }

    /**
     * Update rewrite rules if needed
     *
     * @since 1.11.2
     * @return void
     */
    private static function update_rewrite_rules() {
        if ( self::$rewrite_rules_flushed ) {
            return;
        }

        flush_rewrite_rules( false );
        self::$rewrite_rules_flushed = true;
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( 'Cooked: Flushed rewrite rules due to version update.' );
        }
    }
}
