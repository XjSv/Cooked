<?php
/**
 * Plugin Updates and Data Migrations
 *
 * @package     Cooked_Updates
 * @subpackage  Cooked_Updates / Core
 * @since       1.11.2
 */

namespace Cooked\Admin;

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
     * Option holding the lock of a running update, so one request runs the updates at a time.
     */
    const LOCK_OPTION = 'cooked_update_lock';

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

        $lock = self::acquire_lock();
        if ( null === $lock ) {
            self::record_lock_failure();
            return;
        }
        if ( '' === $lock ) {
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
            self::release_lock( $lock );
        }
    }

    /**
     * Count an attempt that failed because the database refused the lock, so it is retried
     * hourly and the admin notice is shown.
     *
     * @return void
     */
    private static function record_lock_failure() {
        self::forget_cached_options();
        self::load_versions();

        // Nothing is due when another request has just started or finished the updates.
        $due = self::needs_update() ? self::due_updates() : null;
        if ( null === $due ) {
            return;
        }

        $attempts = $due['attempts'];
        ++$attempts['count'];
        $attempts['last'] = time();
        update_option( self::ATTEMPTS_OPTION, $attempts, false );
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
     * Take the update lock. A lock older than LOCK_EXPIRY was left by a request that stopped.
     *
     * Uses the database directly, because add_option() overwrites a row that another request
     * added at the same time, and reports success to both.
     *
     * @return string|null The stored lock value, for release_lock(). Empty when another request holds the lock, null on a database error.
     */
    private static function acquire_lock() {
        global $wpdb;

        $lock = time() . '|' . wp_generate_uuid4();

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The lock must not be cached.
        $acquired = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::LOCK_OPTION, $lock ) );

        if ( 0 === $acquired ) {
            $stored = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );
            if ( '' !== $wpdb->last_error ) {
                return null;
            }
            if ( time() - (int) $stored < self::LOCK_EXPIRY ) {
                return '';
            }

            // Only one request can replace the expired value.
            $acquired = $wpdb->update(
                $wpdb->options,
                [ 'option_value' => $lock ],
                [
                    'option_name'  => self::LOCK_OPTION,
                    'option_value' => $stored,
                ]
            );
        }
        // phpcs:enable

        if ( false === $acquired ) {
            return null;
        }

        if ( ! $acquired ) {
            return '';
        }

        self::forget_cached_options();

        return $lock;
    }

    /**
     * Forget the cached options that another request may have changed since this one loaded them.
     *
     * @return void
     */
    private static function forget_cached_options() {
        wp_cache_delete( 'alloptions', 'options' );
        wp_cache_delete( 'notoptions', 'options' );
        wp_cache_delete( self::ATTEMPTS_OPTION, 'options' );
    }

    /**
     * Release the update lock, unless another request took it over.
     *
     * @param string $lock Value returned by acquire_lock().
     * @return void
     */
    private static function release_lock( $lock ) {
        global $wpdb;

        $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The lock is not cached.
            $wpdb->options,
            [
                'option_name'  => self::LOCK_OPTION,
                'option_value' => $lock,
            ]
        );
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
     * Get the update methods added since the stored version.
     *
     * @return string[]
     */
    private static function get_pending_methods() {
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
        ];

        $updates      = self::get_version_updates();
        $method_names = [];
        foreach ( $updates as $methods ) {
            foreach ( $methods as $method ) {
                $method_names[ $method ] = true;
            }
        }
        $method_names = array_keys( $method_names );

        $tools = [];
        foreach ( $method_names as $method ) {
            $tools[] = [
                'id'          => $method,
                'name'        => isset( $labels[ $method ]['name'] ) ? $labels[ $method ]['name'] : $method,
                'description' => isset( $labels[ $method ]['description'] ) ? $labels[ $method ]['description'] : '',
            ];
        }
        return $tools;
    }

    /**
     * Run a single migration/tool by name (on demand). Used by Tools page and WP-CLI.
     *
     * @param string $tool_name Method name (must exist in get_version_updates).
     * @return true|\WP_Error True on success, WP_Error on failure.
     */
    public static function run_tool( $tool_name ) {
        $tool_name = is_string( $tool_name ) ? trim( $tool_name ) : '';
        if ( '' === $tool_name ) {
            return new \WP_Error( 'cooked_tool_empty', __( 'Tool name is required.', 'cooked' ) );
        }

        $updates = self::get_version_updates();
        $allowed = [];
        foreach ( $updates as $methods ) {
            foreach ( $methods as $method ) {
                $allowed[ $method ] = true;
            }
        }
        if ( ! isset( $allowed[ $tool_name ] ) ) {
            /* translators: %s: site health tool name */
            return new \WP_Error( 'cooked_tool_invalid', sprintf( __( 'Unknown tool: %s.', 'cooked' ), $tool_name ) );
        }
        $callback = [ __CLASS__, $tool_name ];
        if ( ! is_callable( $callback ) ) {
            /* translators: %s: PHP method name */
            return new \WP_Error( 'cooked_tool_missing', sprintf( __( 'Tool method %s does not exist.', 'cooked' ), $tool_name ) );
        }

        $lock = self::acquire_lock();
        if ( null === $lock ) {
            return new \WP_Error( 'cooked_tool_lock_failed', __( 'The tool did not run because of a database error. Check the PHP error log, or contact Cooked support.', 'cooked' ) );
        }
        if ( '' === $lock ) {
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
            self::release_lock( $lock );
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
     * @throws \RuntimeException When the cache could not be deleted.
     * @return void
     */
    private static function purge_legacy_related_recipes_cache() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup.
        $deleted = false !== $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_cooked_related_%' OR option_name LIKE '_transient_timeout_cooked_related_%'" );
        $deleted = self::delete_stored_option( 'cooked_related_version' ) && $deleted;
        $deleted = self::delete_stored_option( 'cooked_related_calculation_last' ) && $deleted;

        if ( ! $deleted ) {
            throw new \RuntimeException( 'Could not delete the legacy related recipes cache.' );
        }

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( 'Cooked: Purged legacy related-recipes cache and options.' );
        }
    }

    /**
     * Delete an option and check that its row is gone.
     *
     * Always reads the database: delete_option() caches the option as missing when its query
     * fails, and can return true while the row is still there.
     *
     * @param string $option Option name.
     * @return bool Whether the option is gone.
     */
    private static function delete_stored_option( $option ) {
        global $wpdb;

        delete_option( $option );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The cached value can be wrong here.
        $stored = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) );

        return null === $stored && '' === $wpdb->last_error;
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
            $meta = get_user_meta( $user_id, 'cooked_user_meta', true );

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
            $meta = get_user_meta( $user_id, 'cooked_user_meta', true );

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
